<?php

declare(strict_types=1);

namespace staabm\PHPStanDba\QueryReflection;

use PHPStan\Type\Type;

/**
 * A reflector that knows which PHP values the $1, $2, ... parameters of a prepared query accept.
 */
interface ParameterTypeReflector
{
    /**
     * @return list<Type>|null the accepted type of each parameter in order, null when unknown
     */
    public function getParameterTypes(string $queryString): ?array;
}
