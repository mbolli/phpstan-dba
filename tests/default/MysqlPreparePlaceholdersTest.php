<?php

declare(strict_types=1);

namespace staabm\PHPStanDba\Tests;

use PHPUnit\Framework\TestCase;
use staabm\PHPStanDba\DbaException;
use staabm\PHPStanDba\QueryReflection\MysqliQueryReflector;
use staabm\PHPStanDba\QueryReflection\PdoMysqlQueryReflector;
use staabm\PHPStanDba\QueryReflection\QueryReflection;
use function getenv;

class MysqlPreparePlaceholdersTest extends TestCase
{
    protected function setUp(): void
    {
        if (! \in_array(getenv('DBA_REFLECTOR'), [MysqliQueryReflector::NAME, PdoMysqlQueryReflector::NAME], true) || ReflectorFactory::MODE_RECORDING !== getenv('DBA_MODE')) {
            self::markTestSkipped('needs a MySQL database');
        }
    }

    public function testAWriteQueryIsRefusedInsteadOfRun(): void
    {
        $config = QueryReflection::getRuntimeConfiguration();
        $config->preparePlaceholders(true);
        try {
            $this->expectException(DbaException::class);
            (new QueryReflection())->validateQueryString("UPDATE ada SET email = 'prepared@example.com' WHERE adaid = 1");
        } finally {
            $config->preparePlaceholders(false);
        }
    }
}
