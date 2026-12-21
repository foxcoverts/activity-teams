<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Team;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\WithCachedConfig;
use Illuminate\Foundation\Testing\WithCachedRoutes;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use JsonException;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\Response;

abstract class TestCase extends BaseTestCase
{
    use WithCachedConfig;
    use WithCachedRoutes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Livewire::flushState();
        Sleep::fake(syncWithCarbon: true);
        Http::preventStrayRequests();
    }

    /**
     * Authenticate as the given user. When the current Filament panel is `teams`,
     * this also sets the active tenant to the user's first managed team (falling
     * back to their first team, or `Team::first()` for system admins).
     *
     * Call `Filament::setTenant($team)` after `actingAs()` when the test needs a
     * different team, or after mutating the team (e.g. `enableFeature()`).
     */
    public function actingAs(Authenticatable $user, $guard = null): static
    {
        $result = parent::actingAs($user, $guard);

        if (Filament::getCurrentPanel()?->getId() === 'teams') {
            $team = $user->managedTeams()->first();

            $team ??= $user->teams()->first();

            if ($team === null && $user->isSystemAdmin()) {
                $team = Team::query()->first();
            }

            Filament::setTenant($team instanceof Team ? $team : null);
        }

        return $result;
    }

    /**
     * Assert that a Livewire component renders the given child component.
     *
     * @param  Testable<covariant Component>  $testable
     * @param  class-string<Component>|string  $component
     */
    protected function assertSeeLivewireIn(Testable $testable, string $component): void
    {
        $this->assertStringContainsString(
            $this->livewireComponentMarker($component),
            $testable->html(),
            "Cannot find Livewire component [{$component}] rendered on page.",
        );
    }

    /**
     * Assert that a Livewire component does not render the given child component.
     *
     * @param  Testable<covariant Component>  $testable
     * @param  class-string<Component>|string  $component
     */
    protected function assertDontSeeLivewireIn(Testable $testable, string $component): void
    {
        $this->assertStringNotContainsString(
            $this->livewireComponentMarker($component),
            $testable->html(),
            "Found Livewire component [{$component}] rendered on page.",
        );
    }

    /**
     * The escaped `"name":"…"` fragment Livewire writes into a component's snapshot.
     *
     * @param  class-string<Component>|string  $component
     */
    private function livewireComponentMarker(string $component): string
    {
        if (is_subclass_of($component, Component::class)) {
            $component = resolve('livewire.factory')->resolveComponentName($component);
        }

        return trim(htmlspecialchars(json_encode(['name' => $component], JSON_THROW_ON_ERROR)), '{}');
    }

    /**
     * POST a ForwardEmail-style signed inbound mail webhook payload.
     *
     * @param  array<string, mixed>  $payload
     * @return TestResponse<Response>
     *
     * @throws JsonException
     */
    protected function postMailWebhook(array $payload): TestResponse
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $body, (string) config('mail.webhook_secret'));

        return $this->call('POST', route('api.mail.store'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $signature,
        ], $body);
    }
}
