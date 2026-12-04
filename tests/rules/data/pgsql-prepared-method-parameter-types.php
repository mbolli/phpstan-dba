<?php

namespace PgsqlPreparedMethodParameterTypesTest;

use staabm\PHPStanDba\Tests\Fixture\Connection;

class Foo
{
    /**
     * @param 'small'|'medium'|'huge' $size
     */
    public function errors(Connection $connection, string $email, \DateTimeImmutable $date, string $size)
    {
        $connection->preparedQuery('SELECT adaid FROM ada WHERE adaid = :id', ['id' => $email]);

        $connection->preparedQuery('SELECT pid FROM typemix WHERE c_datetime = :date', ['date' => $date]);

        $connection->preparedQuery('SELECT pid FROM typemix WHERE c_enum = :size', ['size' => $size]);
    }

    /**
     * @param 'small'|'large' $size
     */
    public function fine(Connection $connection, int $id, ?int $nullable, string $size, bool $flag)
    {
        $connection->preparedQuery('SELECT adaid FROM ada WHERE adaid = :id AND gesperrt = :locked', ['id' => $id, 'locked' => $nullable]);

        $connection->preparedQuery('SELECT pid FROM typemix WHERE c_enum = :size', ['size' => $size]);

        // a wrapper that binds with PDO::PARAM_BOOL sends false as false, unlike execute()
        $connection->preparedQuery('SELECT pid FROM typemix WHERE c_boolean = :flag', ['flag' => $flag]);
    }
}
