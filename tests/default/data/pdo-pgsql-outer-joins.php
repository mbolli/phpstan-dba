<?php

namespace PdoPgsqlOuterJoinsTest;

use PDO;
use function PHPStan\Testing\assertType;

class Foo
{
    public function outerJoins(PDO $pdo)
    {
        $stmt = $pdo->query('SELECT a.email, k.akid FROM ada a JOIN ak k ON k.eladaid = a.adaid', PDO::FETCH_ASSOC);
        foreach ($stmt as $row) {
            assertType('array{email: string, akid: int<-2147483648, 2147483647>}', $row);
        }

        $stmt = $pdo->query('SELECT a.email, k.akid FROM ada a LEFT JOIN ak k ON k.eladaid = a.adaid', PDO::FETCH_ASSOC);
        foreach ($stmt as $row) {
            assertType('array{email: string, akid: int<-2147483648, 2147483647>|null}', $row);
        }

        $stmt = $pdo->query('SELECT a.email, k.akid FROM ada a LEFT OUTER JOIN public.ak AS k ON k.eladaid = a.adaid', PDO::FETCH_ASSOC);
        foreach ($stmt as $row) {
            assertType('array{email: string, akid: int<-2147483648, 2147483647>|null}', $row);
        }

        $stmt = $pdo->query('SELECT a.email, s.akid FROM ada a LEFT JOIN (SELECT akid, eladaid FROM ak) s ON s.eladaid = a.adaid', PDO::FETCH_ASSOC);
        foreach ($stmt as $row) {
            assertType('array{email: string, akid: int<-2147483648, 2147483647>|null}', $row);
        }

        $stmt = $pdo->query('WITH linked AS (SELECT akid, eladaid FROM ak) SELECT a.email, l.akid FROM ada a LEFT JOIN linked l ON l.eladaid = a.adaid', PDO::FETCH_ASSOC);
        foreach ($stmt as $row) {
            assertType('array{email: string, akid: int<-2147483648, 2147483647>|null}', $row);
        }

        $stmt = $pdo->query('SELECT a.email, k.akid FROM ak k RIGHT JOIN ada a ON k.eladaid = a.adaid', PDO::FETCH_ASSOC);
        foreach ($stmt as $row) {
            assertType('array{email: string|null, akid: int<-2147483648, 2147483647>|null}', $row);
        }

        $stmt = $pdo->query('SELECT a.email, b.email AS other FROM ada a LEFT JOIN ada b ON b.adaid = a.gesperrt', PDO::FETCH_ASSOC);
        foreach ($stmt as $row) {
            assertType('array{email: string|null, other: string|null}', $row);
        }
    }
}
