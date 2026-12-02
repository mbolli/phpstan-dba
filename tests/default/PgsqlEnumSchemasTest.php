<?php

declare(strict_types=1);

namespace staabm\PHPStanDba\Tests;

use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\VerbosityLevel;
use staabm\PHPStanDba\QueryReflection\PdoPgSqlQueryReflector;
use staabm\PHPStanDba\QueryReflection\QueryReflection;
use staabm\PHPStanDba\QueryReflection\QueryReflector;
use function getenv;

class PgsqlEnumSchemasTest extends PHPStanTestCase
{
    protected function setUp(): void
    {
        if (PdoPgSqlQueryReflector::NAME !== getenv('DBA_REFLECTOR') || ReflectorFactory::MODE_RECORDING !== getenv('DBA_MODE')) {
            self::markTestSkipped('needs a PostgreSQL database');
        }

        parent::setUp();
        self::getContainer();
    }

    public function testSameNamedEnumsOfTwoSchemasShareTheirLabels(): void
    {
        $reflection = new QueryReflection();
        $public = $reflection->getResultType('SELECT c_enum FROM typemix', QueryReflector::FETCH_TYPE_ASSOC);
        $other = $reflection->getResultType('SELECT c_enum FROM other.sized', QueryReflector::FETCH_TYPE_ASSOC);

        self::assertNotNull($public);
        self::assertNotNull($other);
        self::assertSame("array{c_enum: 'large'|'medium'|'small'|'tiny'}", $other->describe(VerbosityLevel::precise()));
    }
}
