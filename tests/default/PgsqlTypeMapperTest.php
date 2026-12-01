<?php

declare(strict_types=1);

namespace staabm\PHPStanDba\Tests;

use PHPStan\Type\VerbosityLevel;
use PHPUnit\Framework\TestCase;
use staabm\PHPStanDba\TypeMapping\PgsqlTypeMapper;
use staabm\PHPStanDba\TypeMapping\TypeMapper;

class PgsqlTypeMapperTest extends TestCase
{
    public function testCharIsAString(): void
    {
        $mapper = new PgsqlTypeMapper(null);

        self::assertSame('string', $mapper->mapToPHPStanType('bpchar', [TypeMapper::FLAG_NOT_NULL], 26)->describe(VerbosityLevel::precise()));
        self::assertSame('string|null', $mapper->mapToPHPStanType('bpchar', [], 26)->describe(VerbosityLevel::precise()));
    }
}
