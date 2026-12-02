<?php

declare(strict_types=1);

namespace staabm\PHPStanDba\Tests;

use PHPStan\Type\Constant\ConstantArrayTypeBuilder;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\NeverType;
use PHPStan\Type\StringType;
use PHPUnit\Framework\TestCase;
use staabm\PHPStanDba\QueryReflection\QueryReflection;
use staabm\PHPStanDba\QueryReflection\QuerySimulation;

class QuerySimulationTest extends TestCase
{
    public function testIntersectionTypeInt()
    {
        // non-empty-array<int, int>
        $builder = ConstantArrayTypeBuilder::createEmpty();
        $builder->setOffsetValueType(new IntegerType(), new IntegerType());

        $simulatedValue = QuerySimulation::simulateParamValueType($builder->getArray(), false);
        self::assertNotNull($simulatedValue);
    }

    public function testIntersectionTypeString()
    {
        // non-empty-array<string, int>
        $builder = ConstantArrayTypeBuilder::createEmpty();
        $builder->setOffsetValueType(new StringType(), new IntegerType());

        $simulatedValue = QuerySimulation::simulateParamValueType($builder->getArray(), false);
        self::assertNotNull($simulatedValue);
    }

    public function testIntersectionTypeMix()
    {
        // non-empty-array<string, int>
        $builder = ConstantArrayTypeBuilder::createEmpty();
        $builder->setOffsetValueType(new StringType(), new IntegerType());
        $builder->setOffsetValueType(new IntegerType(), new FloatType());

        $simulatedValue = QuerySimulation::simulateParamValueType($builder->getArray(), false);
        self::assertNotNull($simulatedValue);
    }

    public function testStringParameterIsADateByDefault()
    {
        self::assertSame(date('Y-m-d', 0), QuerySimulation::simulateParamValueType(new StringType(), true));
    }

    public function testStringParameterIsNullWhenConfigured()
    {
        $config = QueryReflection::getRuntimeConfiguration();
        $config->nullStringParameters(true);
        try {
            self::assertNull(QuerySimulation::simulateParamValueType(new StringType(), true));
            self::assertSame('1', QuerySimulation::simulateParamValueType(new IntegerType(), true));
        } finally {
            $config->nullStringParameters(false);
        }
    }

    /**
     * Prevent endless loop.
     *
     * see https://github.com/yakamara/ydeploy/pull/101
     */
    public function testNeverType()
    {
        self::assertNull(QuerySimulation::simulateParamValueType(new NeverType(), true));
        self::assertNull(QuerySimulation::simulateParamValueType(new NeverType(), false));
    }

    /**
     * @dataProvider provideLockingClauses
     */
    public function testStripsLockingClauses(string $query)
    {
        self::assertSame('SELECT * FROM ada a WHERE adaid = 1', QuerySimulation::stripTrailers($query));
    }

    /**
     * @return iterable<array{string}>
     */
    public function provideLockingClauses(): iterable
    {
        yield ['SELECT * FROM ada a WHERE adaid = 1 FOR UPDATE'];
        yield ['SELECT * FROM ada a WHERE adaid = 1 FOR SHARE NOWAIT'];
        yield ['SELECT * FROM ada a WHERE adaid = 1 FOR NO KEY UPDATE SKIP LOCKED'];
        yield ['SELECT * FROM ada a WHERE adaid = 1 FOR KEY SHARE'];
        yield ['SELECT * FROM ada a WHERE adaid = 1 FOR UPDATE OF a SKIP LOCKED'];
        yield ["SELECT * FROM ada a WHERE adaid = 1\n    FOR UPDATE OF a, b"];
        yield ['SELECT * FROM ada a WHERE adaid = 1 FOR UPDATE OF public.ada NOWAIT'];
        yield ['SELECT * FROM ada a WHERE adaid = 1 FOR SHARE OF "A", public."Other Table"'];
    }

    public function testCastIsNoNamedPlaceholder()
    {
        $reflection = new QueryReflection();

        self::assertSame([], $reflection->extractNamedPlaceholders('SELECT pg_try_advisory_lock(?, ?)::int'));
        self::assertSame(2, $reflection->countPlaceholders('SELECT pg_try_advisory_lock(?, ?)::int'));
        self::assertSame([':id'], array_values($reflection->extractNamedPlaceholders('SELECT adaid::text FROM ada WHERE adaid = :id::int')));
    }

    /**
     * @dataProvider provideQueriesWithComments
     */
    public function testStripComments(string $query, string $expectedQuery)
    {
        self::assertSame($expectedQuery, QuerySimulation::stripComments($query));
    }

    /**
     * @return iterable<array{string, string}>
     */
    public function provideQueriesWithComments(): iterable
    {
        yield 'Single line comment' => [
            'SELECT * FROM ada; -- ignore me',
            'SELECT * FROM ada;',
        ];
        yield 'Single line block comment' => [
            'SELECT * FROM ada; /* ignore me */',
            'SELECT * FROM ada;',
        ];
        yield 'Single line comment inside block comment' => [
            'SELECT * FROM ada; /* -- ignore me */',
            'SELECT * FROM ada;',
        ];
        yield 'Select comment-like value' => [
            'SELECT "hello -- darkness my old friend -- /* ive come to talk with you again */ bye" FROM ada --thanks',
            'SELECT "hello -- darkness my old friend -- /* ive come to talk with you again */ bye" FROM ada',
        ];
        yield 'Multi-line comment' => [
            '
                SELECT * FROM ada
                /*
                    nice
                    comment
                 */
            ',
            'SELECT * FROM ada',
        ];
    }
}
