<?php

namespace PdoPgsqlParameterTypesTest;

use PDO;

class Foo
{
    /**
     * @param 'small'|'medium'|'huge' $size
     */
    public function errors(PDO $pdo, string $email, float $price, bool $flag, \DateTimeImmutable $date, string $size)
    {
        $stmt = $pdo->prepare('SELECT adaid FROM ada WHERE adaid = :id');
        $stmt->execute(['id' => $email]);

        $stmt = $pdo->prepare('SELECT adaid FROM ada WHERE adaid = ? AND email = ?');
        $stmt->execute([$price, 'a@example.com']);

        $stmt = $pdo->prepare('SELECT pid FROM typemix WHERE c_boolean = :flag');
        $stmt->execute(['flag' => $flag]);

        $stmt = $pdo->prepare('SELECT pid FROM typemix WHERE c_datetime = :date');
        $stmt->execute(['date' => $date]);

        $stmt = $pdo->prepare('SELECT pid FROM typemix WHERE c_enum = :size');
        $stmt->execute(['size' => $size]);

        $stmt = $pdo->prepare('INSERT INTO ak (akid, eladaid, eadavk) VALUES (:id, :ada, :amount)');
        $stmt->execute(['id' => 1, 'ada' => 'none', 'amount' => '12.50']);

        $stmt = $pdo->prepare('SELECT adaid FROM ada WHERE adaid = ANY(:ids)');
        $stmt->execute(['ids' => [1, 2]]);
    }

    /**
     * @param 'small'|'large' $size
     * @param numeric-string $id
     */
    public function fine(PDO $pdo, int $int, string $id, ?int $nullable, string $email, string $size, bool $flag, \Stringable $label)
    {
        $stmt = $pdo->prepare('SELECT adaid FROM ada WHERE adaid = :id AND gesperrt = :locked AND email = :email');
        $stmt->execute(['id' => $id, 'locked' => $nullable, 'email' => $email]);

        $stmt = $pdo->prepare('SELECT pid FROM typemix WHERE c_boolean = :flag AND c_enum = :size AND c_text = :text');
        $stmt->execute(['flag' => true, 'size' => $size, 'text' => $int]);

        $stmt = $pdo->prepare('SELECT pid FROM typemix WHERE c_boolean = ?');
        $stmt->bindValue(1, false, PDO::PARAM_BOOL);
        $stmt->execute();

        $stmt = $pdo->prepare('SELECT pid FROM typemix WHERE c_text = :text');
        $stmt->execute(['text' => $flag]);

        $stmt = $pdo->prepare('SELECT pid FROM typemix WHERE c_jsonb = CAST(:payload AS jsonb)');
        $stmt->execute(['payload' => $int]);

        $stmt = $pdo->prepare('SELECT pid FROM typemix WHERE c_text = :text AND c_datetime = :date');
        $stmt->execute(['text' => $label, 'date' => $label]);

        $stmt = $pdo->prepare('SELECT adaid FROM ada WHERE adaid = ANY(:ids)');
        $stmt->execute(['ids' => '{1,2}']);
    }
}
