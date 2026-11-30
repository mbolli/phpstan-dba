<?php

namespace PdoPgsqlPreparePlaceholdersTest;

use PDO;
use function PHPStan\Testing\assertType;

class Foo
{
    public function arrayParameter(PDO $pdo, string $ids)
    {
        $stmt = $pdo->prepare('SELECT adaid, email FROM ada WHERE adaid = ANY(CAST(:ids AS int[]))');
        $stmt->execute(['ids' => $ids]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            assertType('array{adaid: int<-32768, 32767>, email: string}', $row);
        }
    }

    public function jsonParameter(PDO $pdo, string $payload)
    {
        $stmt = $pdo->prepare('SELECT adaid FROM ada WHERE email = :payload::jsonb->>\'email\' AND gesperrt = :locked');
        $stmt->execute(['payload' => $payload, 'locked' => 0]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            assertType('array{adaid: int<-32768, 32767>}', $row);
        }
    }
}
