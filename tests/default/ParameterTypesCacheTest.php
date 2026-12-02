<?php

declare(strict_types=1);

namespace staabm\PHPStanDba\Tests;

use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\Type;
use PHPStan\Type\VerbosityLevel;
use staabm\PHPStanDba\Error;
use staabm\PHPStanDba\QueryReflection\ReflectionCache;
use staabm\PHPStanDba\QueryReflection\ReplayQueryReflector;
use staabm\PHPStanDba\TypeMapping\PgsqlTypeMapper;

class ParameterTypesCacheTest extends PHPStanTestCase
{
    /**
     * @var non-empty-string
     */
    private string $cacheFile;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer();
        $this->cacheFile = sys_get_temp_dir() . '/dba-parameters-' . bin2hex(random_bytes(4)) . '.cache';
    }

    protected function tearDown(): void
    {
        unlink($this->cacheFile);
        parent::tearDown();
    }

    public function testReplayReturnsTheRecordedParameterTypesAndKeepsTheValidationError(): void
    {
        $query = 'SELECT pid FROM typemix WHERE c_int = $1 AND c_boolean = $2 AND c_enum = $3';
        $types = [
            PgsqlTypeMapper::mapParameterType('int4', 'N'),
            PgsqlTypeMapper::mapParameterType('bool', 'B'),
            PgsqlTypeMapper::mapParameterType('size', 'E', ['small', 'large']),
        ];

        $validation = ReflectionCache::create($this->cacheFile);
        $validation->putValidationError($query, new Error('relation "typemix" does not exist', '42P01'));
        $validation->persist();

        $parameters = ReflectionCache::create($this->cacheFile);
        $parameters->putParameterTypes($query, $types);
        $parameters->persist();

        $replay = ReflectionCache::create($this->cacheFile);
        $replayed = (new ReplayQueryReflector($replay))->getParameterTypes($query);

        self::assertNotNull($replayed);
        self::assertSame(self::describe($types), self::describe($replayed));
        $error = (new ReplayQueryReflector($replay))->validateQueryString($query);
        self::assertNotNull($error);
        self::assertSame('relation "typemix" does not exist', $error->getMessage());
    }

    /**
     * @param list<Type> $types
     *
     * @return list<string>
     */
    private static function describe(array $types): array
    {
        return array_map(static fn (Type $type) => $type->describe(VerbosityLevel::precise()), $types);
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [
            __DIR__ . '/../../config/extensions.neon',
        ];
    }
}
