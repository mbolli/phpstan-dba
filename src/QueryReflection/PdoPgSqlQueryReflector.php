<?php

declare(strict_types=1);

namespace staabm\PHPStanDba\QueryReflection;

use Iterator;
use PDO;
use PDOException;
use PHPStan\ShouldNotHappenException;
use PHPStan\Type\Type;
use staabm\PHPStanDba\TypeMapping\PgsqlTypeMapper;
use staabm\PHPStanDba\TypeMapping\TypeMapper;
use function array_shift;

/**
 * @phpstan-type PDOColumnMeta array{name: string, table?: string, native_type: string, 'pgsql:oid'?: int, len: int, flags: array<int, string>}
 */
final class PdoPgSqlQueryReflector extends BasePdoQueryReflector implements ParameterTypeReflector
{
    /**
     * @api
     */
    public const NAME = 'pdo-pgsql';

    private const STATEMENT = 'phpstan_dba_stmt';

    /**
     * @var array<int, true> the oid of each column type seen so far
     */
    private array $seenTypes = [];

    /**
     * @var array<string, non-empty-list<string>> the labels of each enum type by name, merged for same-named enums of different schemas
     */
    private array $enumTypes = [];

    private ?\PDOStatement $enumStmt = null;

    /**
     * @var array<string, list<Type>> the accepted type of each parameter, for each query prepared so far
     */
    private array $parameterTypes = [];

    public function __construct(PDO $pdo)
    {
        parent::__construct($pdo);
    }

    /**
     * @return PDOException|array<PDOColumnMeta>|null
     */
    protected function simulateQuery(string $queryString) // @phpstan-ignore method.childReturnType
    {
        if (\array_key_exists($queryString, $this->cache)) {
            return $this->cache[$queryString];
        }

        if (\count($this->cache) > parent::MAX_CACHE_SIZE) {
            // make room for the next element by randomly removing a existing one
            array_shift($this->cache);
        }

        $simulatedQuery = QuerySimulation::simulate($queryString);
        if (null === $simulatedQuery) {
            return $this->cache[$queryString] = null;
        }

        GlobalTransaction::ensureStarted($this->pdo);
        $this->pdo->exec('SAVEPOINT phpstan_dba_sp');
        try {
            $stmt = QueryReflection::getRuntimeConfiguration()->isPreparingPlaceholders()
                ? $this->prepareAndDescribe($simulatedQuery, $queryString)
                : $this->pdo->query($simulatedQuery);
            $this->pdo->exec('RELEASE SAVEPOINT phpstan_dba_sp');
        } catch (PDOException $e) {
            $this->pdo->exec('ROLLBACK TO SAVEPOINT phpstan_dba_sp');
            return $this->cache[$queryString] = $e;
        }

        if (null === $stmt) {
            return $this->cache[$queryString] = [];
        }

        $outerJoinedTables = self::outerJoinedTables($simulatedQuery);

        $this->cache[$queryString] = [];
        $columnCount = $stmt->columnCount();
        $columnIndex = 0;
        while ($columnIndex < $columnCount) {
            // see https://github.com/php/php-src/blob/master/ext/pdo_pgsql/pgsql_statement.c
            $columnMeta = $stmt->getColumnMeta($columnIndex);

            if (false === $columnMeta || ! \array_key_exists('native_type', $columnMeta)) {
                throw new ShouldNotHappenException('Failed to get column meta for column index ' . $columnIndex);
            }

            $table = $columnMeta['table'] ?? '';
            $columnMeta['flags'] = $this->emulateFlags(
                $columnMeta['native_type'],
                $table,
                $columnMeta['name']
            );

            $this->detectEnumType($columnMeta['native_type'], $columnMeta['pgsql:oid'] ?? 0);

            if ('' !== $table && (null === $outerJoinedTables || \in_array($table, $outerJoinedTables, true))) {
                $columnMeta['flags'] = array_values(array_diff($columnMeta['flags'], [TypeMapper::FLAG_NOT_NULL]));
            }

            if ($this->typeMapper->isNumericCol($columnMeta['native_type']) && 'count' === $columnMeta['name']) {
                $columnMeta['flags'][] = TypeMapper::FLAG_NOT_NULL;
            }

            // @phpstan-ignore-next-line
            $this->cache[$queryString][$columnIndex] = $columnMeta;
            ++$columnIndex;
        }

        return $this->cache[$queryString];
    }

    /**
     * Prepares the statement with its $1, $2, ... placeholders, which is where PostgreSQL resolves every table, column
     * and parameter type. A SELECT then runs with NULL for each parameter to read the columns of its result; it has
     * LIMIT 0 and returns no rows. Any other statement only gets prepared, so nothing is written.
     *
     * @return \PDOStatement|null null for a statement that is only prepared
     */
    private function prepareAndDescribe(string $query, string $queryString): ?\PDOStatement
    {
        try {
            $this->pdo->exec('PREPARE ' . self::STATEMENT . ' AS ' . $query);
        } catch (PDOException $e) {
            throw self::withoutPrepare($e);
        }

        try {
            /** @var list<array{oid: int, typname: string, typcategory: string, elemname: string|null, elemcategory: string|null}> $parameterTypes */
            $parameterTypes = $this->pdo->query(
                <<<'PSQL'
                SELECT t.oid, t.typname, t.typcategory, e.typname AS elemname, e.typcategory AS elemcategory
                FROM pg_prepared_statements p
                CROSS JOIN LATERAL unnest(p.parameter_types) WITH ORDINALITY AS u(type, position)
                JOIN pg_type t ON t.oid = u.type
                LEFT JOIN pg_type e ON e.oid = t.typelem AND t.typcategory = 'A'
                WHERE p.name = 'phpstan_dba_stmt'
                ORDER BY u.position
PSQL
            )->fetchAll(PDO::FETCH_ASSOC);

            $this->parameterTypes[$queryString] = [];
            foreach ($parameterTypes as $type) {
                $this->parameterTypes[$queryString][] = PgsqlTypeMapper::mapParameterType(
                    $type['typname'],
                    $type['typcategory'],
                    'E' === $type['typcategory'] ? $this->enumLabels($type['oid']) : [],
                    $type['elemname'],
                    $type['elemcategory']
                );
            }

            $result = null;
            if ('SELECT' === QueryReflection::getQueryType($query)) {
                $parameterCount = \count($parameterTypes);
                $arguments = 0 === $parameterCount ? '' : '(' . implode(', ', array_fill(0, $parameterCount, 'NULL')) . ')';

                $result = $this->pdo->query('EXECUTE ' . self::STATEMENT . $arguments);
            }
        } catch (PDOException $e) {
            // a failed EXECUTE aborts the transaction, and a prepared statement outlives the rollback, so it is
            // deallocated after the rollback; otherwise every later PREPARE fails with "already exists"
            $this->pdo->exec('ROLLBACK TO SAVEPOINT phpstan_dba_sp');
            $this->pdo->exec('DEALLOCATE ' . self::STATEMENT);
            throw $e;
        }

        $this->pdo->exec('DEALLOCATE ' . self::STATEMENT);

        return $result;
    }

    /**
     * PostgreSQL quotes the whole PREPARE in its error context. The message names the query alone, as without it.
     */
    private static function withoutPrepare(PDOException $e): PDOException
    {
        $prefix = 'PREPARE ' . self::STATEMENT . ' AS ';
        $lines = explode("\n", $e->getMessage());
        foreach ($lines as $i => $line) {
            if (preg_match('/^(LINE \d+: )(\.\.\.)?/', $line, $match) !== 1) {
                continue;
            }
            $excerpt = substr($line, \strlen($match[0]));
            // a shortened excerpt starts within the prefix, so strip whatever part of it is left
            for ($length = \strlen($prefix); $length >= 4; --$length) {
                if (str_starts_with($excerpt, substr($prefix, -$length))) {
                    $lines[$i] = $match[0] . substr($excerpt, $length);
                    if (isset($lines[$i + 1]) && '^' === trim($lines[$i + 1])) {
                        $lines[$i + 1] = (string) substr($lines[$i + 1], $length);
                    }
                    break;
                }
            }
        }

        $exception = new PDOException(implode("\n", $lines), 0, $e);
        $exception->errorInfo = $e->errorInfo;
        (new \ReflectionProperty(\Exception::class, 'code'))->setValue($exception, $e->getCode());

        return $exception;
    }

    /**
     * PostgreSQL does not report whether a result column can be NULL, and a NOT NULL column of the table on the outer
     * side of a join is NULL where no row matched. A joined subquery or CTE counts every word in its text as a table, and
     * a RIGHT or FULL JOIN every table, so an unclear case loses NOT NULL instead of keeping it wrongly.
     *
     * @return list<string>|null the tables whose columns can be NULL through an outer join, null for every table
     */
    private static function outerJoinedTables(string $query): ?array
    {
        if (1 === preg_match('/\b(?:RIGHT|FULL)\s+(?:OUTER\s+)?JOIN\b/i', $query)) {
            return null;
        }

        $identifier = '(?:"[^"]+"|\w+)';
        $ctes = [];
        preg_match_all('/(' . $identifier . ')\s+AS\s+(?:(?:NOT\s+)?MATERIALIZED\s+)?\(/i', $query, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE);
        foreach ($matches as $match) {
            $ctes[self::tableName($match[1][0])] = self::parenthesized($query, $match[0][1] + \strlen($match[0][0]) - 1);
        }

        $tables = [];
        preg_match_all('/\bLEFT\s+(?:OUTER\s+)?JOIN\s+(?:LATERAL\s+|ONLY\s+)?(\(|' . $identifier . '(?:\.' . $identifier . ')?)/i', $query, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE);
        foreach ($matches as $match) {
            if ('(' === $match[1][0]) {
                $tables = array_merge($tables, self::words(self::parenthesized($query, $match[1][1])));
                continue;
            }

            $parts = explode('.', $match[1][0]);
            $table = self::tableName(end($parts));
            $tables[] = $table;
            if (\array_key_exists($table, $ctes)) {
                $tables = array_merge($tables, self::words($ctes[$table]));
            }
        }

        return array_values(array_unique($tables));
    }

    /**
     * @return string the text between the parenthesis at $open and the one that closes it
     */
    private static function parenthesized(string $query, int $open): string
    {
        $depth = 0;
        for ($i = $open, $length = \strlen($query); $i < $length; ++$i) {
            if ('(' === $query[$i]) {
                ++$depth;
            } elseif (')' === $query[$i] && 0 === --$depth) {
                return substr($query, $open + 1, $i - $open - 1);
            }
        }

        return substr($query, $open + 1);
    }

    /**
     * @return list<string>
     */
    private static function words(string $text): array
    {
        preg_match_all('/"[^"]+"|\w+/', $text, $matches);

        return array_map([self::class, 'tableName'], $matches[0]);
    }

    private static function tableName(string $identifier): string
    {
        return '"' === $identifier[0] ? trim($identifier, '"') : strtolower($identifier);
    }

    public function setupDbaApi(?DbaApi $dbaApi): void
    {
        $this->typeMapper = new PgsqlTypeMapper($dbaApi, $this->enumTypes);
    }

    /**
     * pdo_pgsql reports a column of an enum type with the name and oid of that type, so the type mapper learns its labels
     * here. The type mapper only knows the name, so an enum of the same name in another schema adds its labels.
     */
    private function detectEnumType(string $type, int $oid): void
    {
        if (\array_key_exists($oid, $this->seenTypes)) {
            return;
        }
        $this->seenTypes[$oid] = true;

        $labels = $this->enumLabels($oid);
        if ([] === $labels) {
            return;
        }

        $this->enumTypes[$type] = array_values(array_unique(array_merge($this->enumTypes[$type] ?? [], $labels)));
        if ($this->typeMapper instanceof PgsqlTypeMapper) {
            $this->typeMapper->addEnumType($type, $this->enumTypes[$type]);
        }
    }

    /**
     * @return list<string> empty when the type is no enum
     */
    private function enumLabels(int $oid): array
    {
        if (null === $this->enumStmt) {
            $this->enumStmt = $this->pdo->prepare(
                'SELECT enumlabel FROM pg_enum WHERE enumtypid = ? ORDER BY enumsortorder'
            );
        }
        $this->enumStmt->execute([$oid]);

        /** @var list<string> */
        return $this->enumStmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function getParameterTypes(string $queryString): ?array
    {
        $this->simulateQuery($queryString);

        return $this->parameterTypes[$queryString] ?? null;
    }

    /**
     * @return Iterator<string, PgsqlTypeMapper::FLAG_*>
     */
    protected function checkInformationSchema(string $tableName): Iterator
    {
        if (null === $this->stmt) {
            $this->stmt = $this->pdo->prepare(
                <<<'PSQL'
                SELECT column_name, column_default, is_nullable
                FROM information_schema.columns
                WHERE table_name = ?
PSQL
            );
        }

        $this->stmt->execute([$tableName]);
        $result = $this->stmt->fetchAll(PDO::FETCH_ASSOC);

        // pgsql and mysql have a similar named but different information schema, with different cased key-words
        /** @var array{column_default?: string, column_name: string, is_nullable: string} $row */
        foreach ($result as $row) { // @phpstan-ignore varTag.type
            $default = $row['column_default'] ?? '';
            $columnName = $row['column_name'];
            $isNullable = 'YES' === $row['is_nullable'];

            if (! $isNullable) {
                yield $columnName => PgsqlTypeMapper::FLAG_NOT_NULL;
            }
            if (str_contains($default, 'nextval')) {
                yield $columnName => PgsqlTypeMapper::FLAG_AUTO_INCREMENT;
            }
        }
    }
}
