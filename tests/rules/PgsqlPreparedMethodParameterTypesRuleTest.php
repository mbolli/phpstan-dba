<?php

declare(strict_types=1);

namespace staabm\PHPStanDba\Tests;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use staabm\PHPStanDba\QueryReflection\PdoPgSqlQueryReflector;
use staabm\PHPStanDba\QueryReflection\QueryReflection;
use staabm\PHPStanDba\Rules\SyntaxErrorInPreparedStatementMethodRule;
use function getenv;

/**
 * @extends RuleTestCase<SyntaxErrorInPreparedStatementMethodRule>
 */
class PgsqlPreparedMethodParameterTypesRuleTest extends RuleTestCase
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
        $rule = self::getContainer()->getByType(SyntaxErrorInPreparedStatementMethodRule::class);
        $rule->classMethods[] = 'staabm\PHPStanDba\Tests\Fixture\Connection::preparedQuery';

        return $rule;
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

        $this->analyse([__DIR__ . '/data/pgsql-prepared-method-parameter-types.php'], [
            ['Query expects :id to be int|numeric-string|null, string given.', 15],
            ['Query expects :date to be string|Stringable|null, DateTimeImmutable given.', 17],
            ["Query expects :size to be 'large'|'medium'|'small'|null, 'huge'|'medium'|'small' given.", 19],
            ['Query expects :ids to be list<int|numeric-string|null>|string|Stringable|null, list<string> given.', 21],
        ]);
    }
}
