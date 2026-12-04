<?php

declare(strict_types=1);

namespace staabm\PHPStanDba\TypeMapping;

use PHPStan\Php\PhpVersion;
use PHPStan\ShouldNotHappenException;
use PHPStan\Type\Accessory\AccessoryArrayListType;
use PHPStan\Type\Accessory\AccessoryNumericStringType;
use PHPStan\Type\ArrayType;
use PHPStan\Type\BooleanType;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\IntersectionType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;
use staabm\PHPStanDba\QueryReflection\DbaApi;
use staabm\PHPStanDba\QueryReflection\DIContainerBridge;
use staabm\PHPStanDba\Types\PgsqlIntegerRanges;
use function strtoupper;

final class PgsqlTypeMapper implements TypeMapper
{
    private ?DbaApi $dbaApi;

    /**
     * @var array<string, non-empty-list<string>> the labels of each enum type, by type name
     */
    private array $enumTypes;

    /**
     * @param array<string, non-empty-list<string>> $enumTypes
     */
    public function __construct(?DbaApi $dbaApi, array $enumTypes = [])
    {
        $this->dbaApi = $dbaApi;
        $this->enumTypes = $enumTypes;
    }

    /**
     * @param non-empty-list<string> $labels
     */
    public function addEnumType(string $type, array $labels): void
    {
        $this->enumTypes[$type] = $labels;
    }

    public function mapToPHPStanType(string $type, array $flags, int $length): Type
    {
        $numeric = false;
        $notNull = false;
        $autoIncrement = false;

        foreach ($flags as $flag) {
            switch (strtoupper($flag)) {
                case self::FLAG_NUMERIC:
                    $numeric = true;
                    break;

                case self::FLAG_NOT_NULL:
                    $notNull = true;
                    break;

                case self::FLAG_AUTO_INCREMENT:
                    $autoIncrement = true;
                    break;
            }
        }

        $phpstanType = null;
        $integerRanges = new PgsqlIntegerRanges();

        if ($numeric) {
            switch ($length) {
                case 2:
                    $phpstanType = $integerRanges->smallint();
                    break;
                case 4:
                    $phpstanType = $integerRanges->integer();
                    break;
                case 8:
                    $phpstanType = $integerRanges->bigint();
                    break;
                default:
                    $phpstanType = null;
                    break;
            }
        }

        if ($autoIncrement) {
            switch ($length) {
                case 4:
                    $phpstanType = $integerRanges->serial();
                    break;
                case 8:
                    $phpstanType = $integerRanges->bigserial();
                    break;
                default:
                    throw new ShouldNotHappenException();
            }
        }

        // pdo_pgsql returns numeric as a string, which keeps its precision
        if (\in_array(strtoupper($type), ['DECIMAL', 'NUMERIC'], true)) {
            $phpstanType = new IntersectionType([new StringType(), new AccessoryNumericStringType()]);
        }

        // pdo_pgsql returns float4 and float8 as float since PHP 8.4, as a string before
        if (\in_array(strtoupper($type), ['REAL', 'DOUBLE PRECISION', 'FLOAT4', 'FLOAT8'], true)) {
            $phpstanType = self::phpVersionId() >= 80400
                ? new FloatType()
                : new IntersectionType([new StringType(), new AccessoryNumericStringType()]);
        }

        // fallbacks
        if (null === $phpstanType) {
            switch (strtoupper($type)) {
                case 'BOOL':
                    $phpstanType = new BooleanType();
                    break;
                case 'BIT':
                case 'INT2':
                case 'INT4':
                case 'INT8':
                    $phpstanType = new IntegerType();
                    break;
                case 'JSON':
                case 'JSONB':
                case 'VARCHAR':
                case 'BPCHAR':
                case 'TEXT':
                    $phpstanType = new StringType();
                    break;
                case 'DATE':
                case 'TIME':
                case 'TIMESTAMP':
                    if (null !== $this->dbaApi && $this->dbaApi->returnsDateTimeImmutable()) {
                        $phpstanType = new ObjectType(\DateTimeImmutable::class);
                        break;
                    }

                    $phpstanType = new StringType();
                    break;
                default:
                    $phpstanType = \array_key_exists($type, $this->enumTypes)
                        ? TypeCombinator::union(...array_map(static fn (string $label) => new ConstantStringType($label), $this->enumTypes[$type]))
                        : new MixedType();
                    break;
            }
        }

        if (false === $notNull) {
            $phpstanType = TypeCombinator::addNull($phpstanType);
        }

        return $phpstanType;
    }

    /**
     * The PHP values a parameter of this type accepts. pdo_pgsql sends every value as text, so an integer type takes
     * integers and numeric strings, and a text type also takes numbers.
     *
     * @param string $category pg_type.typcategory
     * @param list<string> $enumLabels
     * @param string|null $elementType pg_type.typname of the elements of an array type
     * @param string|null $elementCategory pg_type.typcategory of the elements of an array type
     */
    public static function mapParameterType(string $type, string $category, array $enumLabels = [], ?string $elementType = null, ?string $elementCategory = null): Type
    {
        $numericString = new IntersectionType([new StringType(), new AccessoryNumericStringType()]);

        if (\in_array($type, ['int2', 'int4', 'int8', 'oid'], true)) {
            $accepted = new UnionType([new IntegerType(), $numericString]);
        } elseif ('N' === $category) {
            $accepted = new UnionType([new IntegerType(), new FloatType(), $numericString]);
        } elseif ('B' === $category) {
            $accepted = TypeCombinator::union(
                new BooleanType(),
                new ConstantIntegerType(0),
                new ConstantIntegerType(1),
                ...array_map(static fn (string $value) => new ConstantStringType($value), ['0', '1', 't', 'f', 'true', 'false'])
            );
        } elseif ('E' === $category && [] !== $enumLabels) {
            $accepted = TypeCombinator::union(...array_map(static fn (string $label) => new ConstantStringType($label), $enumLabels));
        } elseif ('S' === $category || \in_array($type, ['json', 'jsonb'], true)) {
            // pdo_pgsql sends true as '1' and false as '', and an object as its __toString()
            $accepted = new UnionType([new StringType(), new IntegerType(), new FloatType(), new BooleanType(), new ObjectType(\Stringable::class)]);
        } else {
            $accepted = new UnionType([new StringType(), new ObjectType(\Stringable::class)]);
        }

        if ('A' === $category && null !== $elementType && null !== $elementCategory) {
            // a method that binds its values itself may encode a PHP list as an array literal, PDOStatement::execute() cannot
            $accepted = TypeCombinator::union($accepted, TypeCombinator::intersect(
                new ArrayType(new IntegerType(), self::mapParameterType($elementType, $elementCategory)),
                new AccessoryArrayListType()
            ));
        }

        return TypeCombinator::addNull($accepted);
    }

    private static function phpVersionId(): int
    {
        if (! DIContainerBridge::isAvailable()) {
            return \PHP_VERSION_ID;
        }

        return DIContainerBridge::getByType(PhpVersion::class)->getVersionId();
    }

    public function isNumericCol(string $mysqlType): bool
    {
        switch (strtoupper($mysqlType)) {
            case 'DECIMAL':
            case 'NUMERIC':
            case 'REAL':
            case 'DOUBLE PRECISION':
            case 'INT2':
            case 'INT4':
            case 'INT8':
                return true;
            default:
                return false;
        }
    }
}
