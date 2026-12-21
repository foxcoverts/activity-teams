<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\PasswordPolicy;
use App\Support\SecurityEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PasswordPolicyTest extends TestCase
{
    /**
     * @return array<string, array{string, bool}>
     */
    public static function environments(): array
    {
        return [
            'local' => ['local', true],
            'testing' => ['testing', true],
            'production' => ['production', false],
            'staging' => ['staging', false],
            'mistyped' => ['prod', false],
            'empty' => ['', false],
        ];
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
