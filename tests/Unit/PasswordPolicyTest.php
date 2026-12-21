<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\PasswordPolicy;
use App\Support\SecurityEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PasswordPolicyTest extends TestCase
{
    /**
     * @return \Iterator<string, array{string, bool}>
     */
    public static function environments(): \Iterator
    {
        yield 'local' => ['local', true];
        yield 'testing' => ['testing', true];
        yield 'production' => ['production', false];
        yield 'staging' => ['staging', false];
        yield 'mistyped' => ['prod', false];
        yield 'empty' => ['', false];
    }

    #[DataProvider('environments')]
    public function test_only_local_and_testing_are_relaxed(string $environment, bool $isRelaxed): void
    {
        $this->assertSame($isRelaxed, SecurityEnvironment::isRelaxed($environment));
    }

    #[DataProvider('environments')]
    public function test_strict_environments_need_longer_unbreached_passwords(string $environment, bool $isRelaxed): void
    {
        $this->assertSame($isRelaxed ? 8 : 12, PasswordPolicy::minimumLength($environment));
        $this->assertSame(! $isRelaxed, PasswordPolicy::checksBreachedPasswords($environment));
    }
}
