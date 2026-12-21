## Test layering

Prefer a plain unit test for logic that needs no database, Livewire, or HTTP: parsing, date and duration arithmetic, formatting, enum and value-object behaviour, and the decision logic behind validation rules. Unit tests extend `PHPUnit\Framework\TestCase` (not `Tests\TestCase`) and do not use `RefreshDatabase`. Use `Carbon::setTestNow()` (reset in `tearDown`) and data providers rather than the real clock or copy-pasted cases.

When a feature is mostly logic, extract it into a framework-free class under `App\Support` (or the model, enum, or value object it belongs to) so it can be unit tested. Keep the adapters thin: Filament closures, validation rules, and model helpers should only call that class and translate its result.

Feature tests cover wiring: authorisation, persistence, that a form or action calls the logic, and translated messages. Do not re-test the logic's edge cases through the UI. This overrides the Boost line "Most tests should be feature tests" for pure logic.

When already changing a feature test that only exercises pure logic through the UI, move that case to a unit test. Do not open unrelated tests only for this.

In feature tests on the `teams` panel, `TestCase::actingAs()` automatically sets the Filament tenant to the user's first managed team (falling back to their first team, or `Team::first()` for system admins). Set up the team (e.g. `Team::factory()->withTasks()`) before `actingAs()`, or call `Filament::setTenant($team)` *after* `actingAs()` when targeting a different team or after mutating team features.
