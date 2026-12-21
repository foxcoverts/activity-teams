<?php

declare(strict_types=1);

namespace App\PHPStan;

use Illuminate\Support\Enumerable;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Type\Accessory\AccessoryArrayListType;
use PHPStan\Type\ArrayType;
use PHPStan\Type\ErrorType;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\IntegerRangeType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * Types `$collection->values()->all()` as `list<TValue>`.
 *
 * `values()` reindexes from zero, but Larastan types `all()` as `array<TKey, TValue>`, which loses that.
 */
final class CollectionValuesListExtension implements ExpressionTypeResolverExtension
{
    public function getType(Expr $expr, Scope $scope): ?Type
    {
        if (! $this->isCallWithoutArguments($expr, 'all') || ! $this->isCallWithoutArguments($expr->var, 'values')) {
            return null;
        }

        $collection = $scope->getType($expr->var);

        if (! (new ObjectType(Enumerable::class))->isSuperTypeOf($collection)->yes()) {
            return null;
        }

        $value = $collection->getTemplateType(Enumerable::class, 'TValue');

        if ($value instanceof ErrorType) {
            return null;
        }

        return TypeCombinator::intersect(
            new ArrayType(IntegerRangeType::fromInterval(0, null), $value),
            new AccessoryArrayListType,
        );
    }

    /**
     * @phpstan-assert-if-true MethodCall $expr
     */
    private function isCallWithoutArguments(Expr $expr, string $method): bool
    {
        return $expr instanceof MethodCall
            && ! $expr->isFirstClassCallable()
            && $expr->name instanceof Identifier
            && $expr->name->toLowerString() === $method
            && $expr->getArgs() === [];
    }
}
