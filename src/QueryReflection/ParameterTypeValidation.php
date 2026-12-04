<?php

declare(strict_types=1);

namespace staabm\PHPStanDba\QueryReflection;

use PHPStan\Type\ArrayType;
use PHPStan\Type\Constant\ConstantBooleanType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\MixedType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;

final class ParameterTypeValidation
{
    /**
     * Matches each value to its $n parameter the way QueryReflection numbers them, in the order of their keys.
     *
     * @param list<Type> $acceptedTypes
     * @param array<string|int, Parameter> $parameters
     * @param bool $viaExecute whether PDOStatement::execute() binds the values, which sends false as an empty string
     *
     * @return iterable<string>
     */
    public function checkParameterTypes(array $acceptedTypes, array $parameters, bool $viaExecute): iterable
    {
        ksort($parameters);

        $number = 0;
        foreach ($parameters as $key => $parameter) {
            $accepted = $acceptedTypes[$number++] ?? null;
            $given = $parameter->type;
            if (null === $accepted || $given instanceof MixedType) {
                continue;
            }

            if ($viaExecute) {
                // execute() cannot send an array
                $accepted = TypeCombinator::remove($accepted, new ArrayType(new MixedType(), new MixedType()));
            }

            $false = new ConstantBooleanType(false);
            $sentFalse = $viaExecute && ! $given->isSuperTypeOf($false)->no();
            if ($sentFalse) {
                // execute() binds every value as a string, and false as an empty one
                $given = TypeCombinator::union(TypeCombinator::remove($given, $false), new ConstantStringType(''));
            }

            if ($accepted->isSuperTypeOf($given)->yes()) {
                continue;
            }

            yield sprintf(
                'Query expects %s to be %s, %s given.%s',
                \is_string($key) ? $parameter->name : 'value #' . $number,
                $accepted->describe(VerbosityLevel::precise()),
                $parameter->type->describe(VerbosityLevel::precise()),
                $sentFalse ? ' execute() sends false as an empty string.' : ''
            );
        }
    }
}
