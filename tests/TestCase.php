<?php

declare(strict_types=1);

namespace Tests;

use App\Jobs\SendBookingNotification;
use App\Jobs\SendTaskNotification;
use App\Models\Team;
use Filament\Facades\Filament;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\Resources\Resource as FilamentResource;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Mail\Factory;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\WithCachedConfig;
use Illuminate\Foundation\Testing\WithCachedRoutes;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use JsonException;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;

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
     * A Filament label, title or description as text. Filament types them as `string|Htmlable|null`.
     */
    protected function renderedText(Htmlable|string|null $value): string
    {
        return $value instanceof Htmlable ? $value->toHtml() : (string) $value;
    }

    /**
     * One option's label from a Filament select's options, which may also hold option groups.
     *
     * @param  array<array-key, array<array-key, string>|string>  $options
     */
    protected function optionLabel(array $options, int|string $key): string
    {
        $label = $options[$key] ?? null;

        return is_string($label) ? $label : '';
    }

    /**
     * One option group from a Filament select's options, which may also hold plain options.
     *
     * @param  array<array-key, array<array-key, string>|string>  $options
     * @return array<array-key, string>
     */
    protected function optionGroup(array $options, int|string $key): array
    {
        $group = $options[$key] ?? null;

        return is_array($group) ? $group : [];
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
     * A resource's global search results for the given query.
     *
     * @param  class-string<FilamentResource>  $resource
     * @return list<GlobalSearchResult>
     */
    protected function searchResults(string $resource, string $search): array
    {
        return $resource::getGlobalSearchResults($search)
            ->map(function (mixed $result): GlobalSearchResult {
                $this->assertInstanceOf(GlobalSearchResult::class, $result);

                return $result;
            })
            ->values()
            ->all();
    }

    /**
     * A global search result's detail rows as text. This app's resources return
     * `HtmlString` rows rather than Filament's documented label => string pairs.
     *
     * @return list<string>
     */
    protected function searchDetails(GlobalSearchResult $result): array
    {
        return array_values(array_map(
            $this->renderedText(...),
            $result->details,
        ));
    }

    /**
     * Run the faked queue's pushed notification jobs in order, and return how many ran.
     *
     * @param  class-string<SendBookingNotification|SendTaskNotification>  $job
     */
    protected function handlePushed(string $job): int
    {
        $jobs = Queue::pushed($job);

        foreach ($jobs as $pushed) {
            $this->assertInstanceOf($job, $pushed);
            $pushed->handle();
        }

        return $jobs->count();
    }

    /**
     * Emails captured by the array mail transport, oldest first.
     *
     * @return list<Email>
     */
    protected function sentEmails(): array
    {
        $mailer = resolve(Factory::class)->mailer();
        $this->assertInstanceOf(Mailer::class, $mailer);

        $transport = $mailer->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        return $transport->messages()
            ->map(function (mixed $sent): Email {
                $this->assertInstanceOf(SentMessage::class, $sent);
                $email = $sent->getOriginalMessage();
                $this->assertInstanceOf(Email::class, $email);

                return $email;
            })
            ->values()
            ->all();
    }

    protected function emailHtml(Email $email): string
    {
        $html = $email->getHtmlBody();
        $this->assertIsString($html);

        return $html;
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
