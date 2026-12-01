<?php

declare(strict_types=1);

namespace staabm\PHPStanDba\Tests;

use PHPStan\Testing\TypeInferenceTestCase;
use PHPStan\Type\VerbosityLevel;
use staabm\PHPStanDba\QueryReflection\PdoPgSqlQueryReflector;
use staabm\PHPStanDba\QueryReflection\QueryReflection;
use staabm\PHPStanDba\QueryReflection\QueryReflector;
use function getenv;

class PgsqlPreparePlaceholdersTest extends TypeInferenceTestCase
{
    protected function setUp(): void
    {
        if (PdoPgSqlQueryReflector::NAME !== getenv('DBA_REFLECTOR') || ReflectorFactory::MODE_RECORDING !== getenv('DBA_MODE')) {
            self::markTestSkipped('preparePlaceholders needs a PostgreSQL database');
        }
    }

    public function dataFileAsserts(): iterable
    {
        $config = QueryReflection::getRuntimeConfiguration();
        $config->preparePlaceholders(true);
        try {
            yield from $this->gatherAssertTypes(__DIR__ . '/data/pdo-pgsql-prepare-placeholders.php');
        } finally {
            $config->preparePlaceholders(false);
        }
    }

    /**
     * @dataProvider dataFileAsserts
     *
     * @param mixed ...$args
     */
    public function testFileAsserts(
        string $assertType,
        string $file,
        ...$args
    ): void {
        $this->assertFileAsserts($assertType, $file, ...$args);
    }

    public function testAnErrorQuotesTheQueryWithoutThePrepare(): void
    {
        $config = QueryReflection::getRuntimeConfiguration();
        $config->preparePlaceholders(true);
        try {
            $error = (new QueryReflection())->validateQueryString('SELECT emial FROM ada WHERE adaid = $1');
        } finally {
            $config->preparePlaceholders(false);
        }

        self::assertNotNull($error);
        self::assertSame(
            "Query error: SQLSTATE[42703]: Undefined column: 7 ERROR:  column \"emial\" does not exist\nLINE 1: SELECT emial FROM ada WHERE adai...\n               ^\nHINT:  Perhaps you meant to reference the column \"ada.email\". (42703).",
            $error->asRuleMessage(),
        );
    }

    public function testAnInsertIsOnlyPrepared(): void
    {
        $config = QueryReflection::getRuntimeConfiguration();
        $config->preparePlaceholders(true);
        try {
            $error = (new QueryReflection())->validateQueryString("INSERT INTO ada (adaid, email, freigabe1u1) VALUES (\$1, 'prepared@example.com', 1)");
        } finally {
            $config->preparePlaceholders(false);
        }

        self::assertNull($error);
    }

    public function testAFailedExecuteLeavesTheNextQueryReflectable(): void
    {
        $config = QueryReflection::getRuntimeConfiguration();
        $config->preparePlaceholders(true);
        try {
            $reflection = new QueryReflection();
            // prepares, but division by zero fails in EXECUTE
            $reflection->validateQueryString('SELECT 1/0 AS x FROM ada WHERE adaid = $1');
            $resultType = $reflection->getResultType('SELECT email FROM ada WHERE adaid = $1', QueryReflector::FETCH_TYPE_ASSOC);
        } finally {
            $config->preparePlaceholders(false);
        }

        self::assertNotNull($resultType);
        self::assertSame('array{email: string}', $resultType->describe(VerbosityLevel::precise()));
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [
            __DIR__ . '/../../config/extensions.neon',
        ];
    }
}
