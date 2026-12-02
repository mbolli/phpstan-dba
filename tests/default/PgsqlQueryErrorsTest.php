<?php

declare(strict_types=1);

namespace staabm\PHPStanDba\Tests;

use PHPUnit\Framework\TestCase;
use staabm\PHPStanDba\QueryReflection\PdoPgSqlQueryReflector;
use staabm\PHPStanDba\QueryReflection\QueryReflection;
use function getenv;

class PgsqlQueryErrorsTest extends TestCase
{
    protected function setUp(): void
    {
        if (PdoPgSqlQueryReflector::NAME !== getenv('DBA_REFLECTOR') || ReflectorFactory::MODE_RECORDING !== getenv('DBA_MODE')) {
            self::markTestSkipped('needs a PostgreSQL database');
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public function provideQueryErrors(): iterable
    {
        yield 'operator for mismatched types' => ["SELECT adaid FROM ada WHERE adaid = CAST('x' AS text)", '42883'];
        yield 'unknown function' => ['SELECT no_such_function(email) FROM ada', '42883'];
        yield 'unknown type' => ['SELECT CAST(email AS no_such_type) FROM ada', '42704'];
        yield 'column missing from GROUP BY' => ['SELECT gesperrt, email FROM ada GROUP BY gesperrt', '42803'];
        yield 'non-boolean WHERE' => ['SELECT adaid FROM ada WHERE email', '42804'];
        yield 'ORDER BY outside DISTINCT' => ['SELECT DISTINCT email FROM ada ORDER BY adaid', '42P10'];
        yield 'ambiguous column' => ['SELECT adaid FROM ada a JOIN ada b ON b.adaid = a.adaid', '42702'];
    }

    /**
     * @dataProvider provideQueryErrors
     */
    public function testQueryErrorIsReported(string $query, string $code): void
    {
        $error = (new QueryReflection())->validateQueryString($query);

        self::assertNotNull($error);
        self::assertSame($code, $error->getCode());
    }
}
