<?php

declare(strict_types=1);

namespace staabm\PHPStanDba\TypeMapping;

use PHPStan\Php\PhpVersion;
use PHPStan\ShouldNotHappenException;
use PHPStan\Type\Accessory\AccessoryNumericStringType;
use PHPStan\Type\BooleanType;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\IntersectionType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use staabm\PHPStanDba\QueryReflection\DbaApi;
use staabm\PHPStanDba\QueryReflection\DIContainerBridge;
use staabm\PHPStanDba\Types\PgsqlIntegerRanges;
use function strtoupper;

final class PgsqlTypeMapper implements TypeMapper
{
    private ?DbaApi $dbaApi;

    public function __construct(?DbaApi $dbaApi)
    {
        $this->dbaApi = $dbaApi;
    }

    public function mapToPHPStanType(string $type, array $flags, int $length): Type
    {
        $numeric = false;
        $notNull = false;
        $autoIncrement = false;

        foreach ($flags as $flag) {
            switch (strtoupper($flag)) {
                case self::FLAG_NUMERIC:
                    $numeric = true;
                    break;

                case self::FLAG_NOT_NULL:
                    $notNull = true;
                    break;

                case self::FLAG_AUTO_INCREMENT:
                    $autoIncrement = true;
                    break;
            }
        }

        $phpstanType = null;
        $integerRanges = new PgsqlIntegerRanges();

        if ($numeric) {
            switch ($length) {
                case 2:
                    $phpstanType = $integerRanges->smallint();
                    break;
                case 4:
                    $phpstanType = $integerRanges->integer();
                    break;
                case 8:
                    $phpstanType = $integerRanges->bigint();
                    break;
                default:
                    $phpstanType = null;
                    break;
            }
        }

        if ($autoIncrement) {
            switch ($length) {
                case 4:
                    $phpstanType = $integerRanges->serial();
                    break;
                case 8:
                    $phpstanType = $integerRanges->bigserial();
                    break;
                default:
                    throw new ShouldNotHappenException();
            }
        }

        // pdo_pgsql returns numeric as a string, which keeps its precision
        if (\in_array(strtoupper($type), ['DECIMAL', 'NUMERIC'], true)) {
            $phpstanType = new IntersectionType([new StringType(), new AccessoryNumericStringType()]);
        }

        // pdo_pgsql returns float4 and float8 as float since PHP 8.4, as a string before
        if (\in_array(strtoupper($type), ['REAL', 'DOUBLE PRECISION', 'FLOAT4', 'FLOAT8'], true)) {
            $phpstanType = self::phpVersionId() >= 80400
                ? new FloatType()
                : new IntersectionType([new StringType(), new AccessoryNumericStringType()]);
        }

        // fallbacks
        if (null === $phpstanType) {
            switch (strtoupper($type)) {
                case 'BOOL':
                    $phpstanType = new BooleanType();
                    break;
                case 'BIT':
                case 'INT2':
                case 'INT4':
                case 'INT8':
                    $phpstanType = new IntegerType();
                    break;
                case 'JSON':
                case 'JSONB':
                case 'VARCHAR':
                case 'TEXT':
                    $phpstanType = new StringType();
                    break;
                case 'DATE':
                case 'TIME':
                case 'TIMESTAMP':
                    if (null !== $this->dbaApi && $this->dbaApi->returnsDateTimeImmutable()) {
                        $phpstanType = new ObjectType(\DateTimeImmutable::class);
                        break;
                    }

                    $phpstanType = new StringType();
                    break;
                default:
                    $phpstanType = new MixedType();
                    break;
            }
        }

        if (false === $notNull) {
            $phpstanType = TypeCombinator::addNull($phpstanType);
        }

        return $phpstanType;
    }

    private static function phpVersionId(): int
    {
        if (! DIContainerBridge::isAvailable()) {
            return \PHP_VERSION_ID;
        }

        return DIContainerBridge::getByType(PhpVersion::class)->getVersionId();
    }

    public function isNumericCol(string $mysqlType): bool
    {
        switch (strtoupper($mysqlType)) {
            case 'DECIMAL':
            case 'NUMERIC':
            case 'REAL':
            case 'DOUBLE PRECISION':
            case 'INT2':
            case 'INT4':
            case 'INT8':
                return true;
            default:
                return false;
        }
    }
}
