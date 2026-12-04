<?php

declare(strict_types=1);

namespace staabm\PHPStanDba\Tests;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use staabm\PHPStanDba\QueryReflection\PdoPgSqlQueryReflector;
use staabm\PHPStanDba\QueryReflection\QueryReflection;
use staabm\PHPStanDba\Rules\PdoStatementExecuteMethodRule;
use function getenv;

/**
 * @extends RuleTestCase<PdoStatementExecuteMethodRule>
 */
class PgsqlParameterTypesRuleTest extends RuleTestCase
{
    protected function setUp(): void
    {
        if (PdoPgSqlQueryReflector::NAME !== getenv('DBA_REFLECTOR') || ReflectorFactory::MODE_RECORDING !== getenv('DBA_MODE')) {
            self::markTestSkipped('parameter types need a PostgreSQL database');
        }
    }

    protected function tearDown(): void
    {
        if (PdoPgSqlQueryReflector::NAME === getenv('DBA_REFLECTOR') && ReflectorFactory::MODE_RECORDING === getenv('DBA_MODE')) {
            QueryReflection::getRuntimeConfiguration()->preparePlaceholders(false);
        }
    }

    protected function getRule(): Rule
    {
        return self::getContainer()->getByType(PdoStatementExecuteMethodRule::class);
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [
            __DIR__ . '/../../config/dba.neon',
        ];
    }

    public function testParameterTypes(): void
    {
        self::getContainer();
        QueryReflection::getRuntimeConfiguration()->preparePlaceholders(true);

        $this->analyse([__DIR__ . '/data/pdo-pgsql-parameter-types.php'], [
            ['Query expects :id to be int|numeric-string|null, string given.', 15],
            ['Query expects value #1 to be int|numeric-string|null, float given.', 18],
            ["Query expects :flag to be 0|1|'0'|'1'|'f'|'false'|'t'|'true'|bool|null, bool given. execute() sends false as an empty string.", 21],
            ['Query expects :date to be string|Stringable|null, DateTimeImmutable given.', 24],
            ["Query expects :size to be 'large'|'medium'|'small'|null, 'huge'|'medium'|'small' given.", 27],
            ["Query expects :ada to be int|numeric-string|null, 'none' given.", 30],
            ['Query expects :ids to be string|Stringable|null, array{1, 2} given.', 33],
        ]);
    }
}
