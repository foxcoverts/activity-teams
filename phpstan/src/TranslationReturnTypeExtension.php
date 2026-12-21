<?php

declare(strict_types=1);

namespace App\PHPStan;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;

/**
 * Types `__()` and `trans()` as `string` when every possible key is a literal that cannot name a translation group.
 *
 * A key returns an array only when it names a PHP lang file (`validation`) or a namespaced group (`filament::...`).
 * Larastan's return type extensions for these helpers run first and always answer, so this resolves the whole call.
 */
final class TranslationReturnTypeExtension implements ExpressionTypeResolverExtension
{
    /** @var array<string, true>|null */
    private ?array $groups = null;

    /**
     * @param  list<string>  $langPaths  Directories holding `{locale}/{group}.php` lang files.
     */
    public function __construct(
        private readonly ReflectionProvider $reflectionProvider,
        private readonly array $langPaths,
    ) {}

    public function getType(Expr $expr, Scope $scope): ?Type
    {
        if (! $expr instanceof FuncCall || ! $expr->name instanceof Name) {
            return null;
        }

        if (! $this->reflectionProvider->hasFunction($expr->name, $scope)) {
            return null;
        }

        $function = $this->reflectionProvider->getFunction($expr->name, $scope)->getName();

        if (! in_array($function, ['__', 'trans'], true)) {
            return null;
        }

        $args = $expr->getArgs();

        if ($args === []) {
            return null;
        }

        $keys = $scope->getType($args[0]->value)->getConstantStrings();

        if ($keys === []) {
            return null;
        }

        foreach ($keys as $key) {
            if ($this->mayNameGroup($key->getValue())) {
                return null;
            }
        }

        return new StringType;
    }

    private function mayNameGroup(string $key): bool
    {
        if (str_contains($key, '::')) {
            return true;
        }

        return isset($this->groups()[explode('.', $key, 2)[0]]);
    }

    /**
     * @return array<string, true>
     */
    private function groups(): array
    {
        if ($this->groups !== null) {
            return $this->groups;
        }

        $this->groups = [];

        foreach ($this->langPaths as $langPath) {
            foreach (glob($langPath.'/*/*.php') ?: [] as $file) {
                $this->groups[basename($file, '.php')] = true;
            }
        }

        return $this->groups;
    }
}
