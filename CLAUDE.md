# AI and Credit Efficiency

- Keep AI work proportionate: use the smallest relevant context, the fewest useful tool calls, and focused tests. Avoid broad repository scans, repeated reads, speculative subagents, and external research when the answer is already clear locally.
- Before repeating a PHP edit across files, check whether Rector can do it (`vendor/bin/sail bin rector list-rules`, or `vendor/bin/rector list-rules` inside Sail). Use Pint for formatting.
- Preview one configured rule on the relevant paths with `rector process <paths> --dry-run --only='<fully qualified rule class>'` using the same command prefix. Review the diff, then omit `--dry-run` to apply the matching edits. Handle exceptions and behaviour changes individually. Scoped runs do not replace the full sign-off checks below.
- For large diagnostic sets, start with a compact machine-readable summary. Group PHPStan findings by identifier and fix shared causes at source before working file by file.
- Propose a custom Rector rule only when recurring project-specific edits justify its maintenance. Keep rule expansion separate from the refactor.
- Proceed without asking when the task is bounded, the desired behavior is clear, and implementation is likely more efficient than handing it back.
- Before substantial open-ended research or multi-step work, assess whether it is best done by Copilot/Cursor, Gemini, or the product owner. If the task depends on live legacy behavior, operational access, product judgment, or real-world acceptance, ask the product owner to investigate or decide rather than guessing from source code.
- If broad independent reasoning or alternative prioritization is needed, suggest Gemini and offer a concise, sanitized prompt the product owner can use. Never send repository code, private data, credentials, or other sensitive material to Gemini or another external service.
- When a task is likely to consume significant credits or its direction is uncertain, pause before doing that work. Briefly state what is known, what needs resolving, and the lower-cost options; ask whether to continue with Copilot/Cursor, have the product owner investigate or implement a part, or use Gemini for independent reasoning. Do not pause for routine, clearly scoped implementation.
- Use the product owner's strong domain and backend experience: keep domain decisions and legacy interpretation with them; favor AI assistance for bounded Livewire, front-end, and feature-test implementation and iteration. Use AI for execution and alternatives, not as the authority on legacy requirements.

## Local browser accounts

The gitignored file `.agent-accounts.json` lists local logins that are safe for browser checks. It is not seeded and must not be committed. A fresh database still has no users so the first person can register.

- Before signing into the local app, read that file and pick the account whose `use_for`, teams, and panels match the check. Do not inspect the database to choose a login when the file already has a suitable entry.
- Never sign in as a real person's mailbox (for example a Gmail address) unless that person listed it in the file.
- Prefer an existing account. Create a new local user for browser work only when none fits. Use an `@example.test` address, a known password, and append an entry with name, email, password, panels, teams (name, slug, role), flags, and `use_for`.
- If you change an account you created, update its entry. If a listed password fails, stop and tell the product owner; do not reset a password you did not just set.
- Feature tests keep using factories. Do not create users only to fill this file.

## Git branches

`main` is a protected branch. Do not commit to it or push to it. Create or switch to a feature branch for work, and open a pull request into `main`. If commits land on `main` locally by mistake, move them onto a feature branch and reset local `main` to `origin/main`.

## Commit signing

Prefer signing each commit when it is created. Temporary unsigned commits are allowed on local feature branches when signing is unavailable or a run will be unattended. Make that choice explicit, record the starting commit, and tell the product owner what remains unsigned. Do not disable signing in Git configuration or bypass hooks.

Before opening or updating a PR (including pushing to an existing PR), re-sign any temporary commits and verify **every** commit in the PR range against the latest base, normally `origin/main..HEAD`. Stop if any signature is missing or cannot be verified. Re-signing changes commit IDs: keep temporary commits local and ask before rewriting shared history.

## Filament actions on Livewire components

On Livewire components that use `InteractsWithActions`, Filament resolves mounted actions by method name after each request. `Action::make('assign')` must be returned from `assignAction()` (or a method literally named `assign`). Nested actions in an `ActionGroup` follow the same rule. A mismatch (for example `Action::make('assignTask')` on `assignAction()`) renders the trigger but clicks do nothing. Prefer `BookingTasks` / `TaskAssigneePanel` as the naming pattern, and cover new panel actions with `callAction` / `mountAction` tests.

## In-app tours

When shipping or substantially changing a member- or manager-facing feature, consider an in-app tour (or an update to an existing one). Prefer a tour over a news how-to for evergreen “how this works” guidance. Defer only when the UI is still too unsettled, or the product owner decides Help copy alone is enough for now.

Create new tours with `vendor/bin/sail artisan make:tour {Name}` (or `php artisan make:tour` inside Sail); choose the audience role from the documented glossary (User, Oversight, System admin, Member, Manager, Attendee, Lead instructor, Assignee) via the interactive select or `--role=`. That places the class under `App\Tours\{Role}\` with a matching KEY prefix (e.g. `manager.create-booking`, `system-admin.…`). Do **not** organise tours by Filament panel (`Member`/`Teams` as panel folders). **Parent** has no tour audience yet. Capability badges (key holder) and outside contacts (treasurer) do not get tour folders — nest under the nearest role (`Member` for pass-key; merch shop under Member, merch ops under Manager when those land). Fill in the stub and register the class in `App\Tours\RegisteredTours::all()` for Member/Teams Help, or the Admin panel plugin list when the tour is Admin-only. Do **not** copy or invent structure from existing tour classes — they may lag the stub; the generator is the source of truth. Persist completions by the tour’s stable string `KEY`, never `::class`. Implement `keywords()` with a few search-only synonyms (nav labels, RSVP-style terms, domain slang) so global Help search can find the tour when the `label()` alone would miss; never render keywords in the UI, and do not index step titles or descriptions. Merchandise tours should get keywords when they land. Prefer `data-tour` targets via `TourTarget::attributes()` (in Blade, merge with `new ComponentAttributeBag(TourTarget::attributes(…))` — bare `@attributes(…)` on a plain HTML tag does not apply). Use `TourStep` flags for interaction (`allowPageInteraction()`, `advanceOn()`, `ensure(TourEnsure::…)`, optional `page(Page::class)` for multi-page handoffs) and `overlayClickBehavior()` on the tour (default `TourOverlayClickBehavior::None`). **Soft Filament confirmation modals** (Pass, Give, Invite, Add, Edit attendance, and similar explore-without-committing dialogs): do not leave the highlight on the trigger after the dialog opens — use a trigger step with `advanceOn('click')`, then `TourStep::softModal(TourEnsure::…ModalOpen, …)` so the runner targets the open window, re-drives after ensure/Previous, and advances when the dialog closes (cancel or confirm). Add the `TourEnsure` constant and a matching `ensure*` handler in `resources/js/tours.js` (open without `.click()` on the current `advanceOn` target). Follow with `ensure(TourEnsure::ModalClosed)` on the next step when Previous must not leave a stale dialog. Soft-modal steps are skipIfMissing: the runner pre-skips when the dialog is not open (e.g. after a skipped trigger) so Next does not wait on ensure timeouts. Prefer `isAvailable()` when the walkthrough needs that trigger UI. Keep multi-step walkthroughs inside one dialog (debrief, lead person) on field targets instead. Link soft-stops that navigate (`a[href]`) rely on the runner’s capture handoff — do not expect Driver `advanceOn` alone to survive a same-page reload. Put the Help “Open page” destination first in `pages()`; an empty `pages()` means the tour matches every Filament page (header-chrome walkthroughs such as the notification bell — leave step `page()` unset so Start does not hand off). Off-page Start hands off via `entryPages()` when that differs, otherwise `pages()[0]`. Then per-step `page()` continues the walkthrough. Parallel starts (Member vs Teams panel lists) declare `entryPages()` so a handoff skips the sibling list. Use `skipIfMissing()` for targets that are often absent (e.g. empty task panels). Dashboard widgets and relation managers stay Livewire-lazy for normal browsing — do not set `$isLazyLoaded = false` only for tours; `resources/js/tours.js` eager-loads pending lazy placeholders before `skipIfMissing` decisions so below-the-fold targets can appear. CSS selectors are allowed when the target is Filament chrome you do not own. An `ensure` must not `.click()` the current step’s `advanceOn` target (open menus via Livewire/`mousedown` on a non-advance control); the runner also skips a duplicate `moveNext` if the step already advanced. Multi-page progress lives in `sessionStorage`: planned handoffs resume silently; wandering back keeps the Help shortcut lit and offers Resume beside Start/Replay (not a third Restart button). Implement `isOffered()` when a tour is role-gated (e.g. manager setup — hide from Help when the user manages no teams; system-admin / oversight tours similarly). Implement `isAvailable()` when a tour needs live UI (outstanding invites, etc.); unavailable tours stay out of unplayed, auto-start, and the Help badge. When `isAvailable()` can be false, implement `unavailableHint()` with short British member/manager copy that says what the tour needs (e.g. “This tour needs another person on the booking.”) — not jargon about pages, rosters, or gating. Default Help text is “Not available on this page”. Add `recoveryUrl()` / `recoveryLabel()` when there is a useful destination (Open booking, Open Feeds); Help shows that link beside the disabled Start/Replay. `ToursPlugin` merges into the registry rather than replacing.

## Account area

Personal settings live in the Account cluster (`App\Filament\Member\Clusters\Account`) in the Member panel: Details, Feeds, Notifications, Security and Your data, under `/account/`. Add new personal settings pages to that cluster rather than as user-menu items. The user menu has one Account entry, and Teams and Admin link to it. When a page moves, add a permanent redirect from its old URL in `routes/web.php`.

## System admin is not a team manager

`User::isSystemAdmin()` does **not** imply `manages($team)`. Prefer `manages($team)` (or lead checks) for booking create/update, attendance override/rollcall, debrief complete, and manager booking triage. Allow `isSystemAdmin() || manages($team)` only where product rules intentionally let admins act without membership (equipment sets, catalog give, members/roles, Manager bounce dashboard access without triage). Do not invent a helper that treats every admin as a manager.

## Test layering

Prefer a plain unit test for logic that needs no database, Livewire, or HTTP: parsing, date and duration arithmetic, formatting, enum and value-object behaviour, and the decision logic behind validation rules. Unit tests extend `PHPUnit\Framework\TestCase` (not `Tests\TestCase`) and do not use `RefreshDatabase`. Use `Carbon::setTestNow()` (reset in `tearDown`) and data providers rather than the real clock or copy-pasted cases.

When a feature is mostly logic, extract it into a framework-free class under `App\Support` (or the model, enum, or value object it belongs to) so it can be unit tested. Keep the adapters thin: Filament closures, validation rules, and model helpers should only call that class and translate its result.

Feature tests cover wiring: authorisation, persistence, that a form or action calls the logic, and translated messages. Do not re-test the logic's edge cases through the UI. This overrides the Boost line "Most tests should be feature tests" for pure logic.

When already changing a feature test that only exercises pure logic through the UI, move that case to a unit test. Do not open unrelated tests only for this.

In feature tests on the `teams` panel, `TestCase::actingAs()` automatically sets the Filament tenant to the user's first managed team (falling back to their first team, or `Team::first()` for system admins). Set up the team (e.g. `Team::factory()->withTasks()`) before `actingAs()`, or call `Filament::setTenant($team)` *after* `actingAs()` when targeting a different team or after mutating team features.

## Static analysis and Rector

After modifying PHP files, run both CI checks before sign-off alongside Pint and the full test suite:

- PHPStan: `vendor/bin/sail bin phpstan analyse --no-progress --memory-limit=1G` (inside Sail: `vendor/bin/phpstan analyse --no-progress --memory-limit=1G`).
- Rector: `vendor/bin/sail bin rector process --dry-run --no-progress-bar --memory-limit=1G` (inside Sail: `vendor/bin/rector process --dry-run --no-progress-bar --memory-limit=1G`).

Review Rector's proposed changes before applying them. Limit writes to the affected files, then rerun the full dry run. It must report no errors or proposed changes. Do not disable rules or exclude files without approval.

Raise `withTypeCoverageLevel` / `withCodeQualityLevel` one step at a time. Each step that changes code gets its own commit, named after the rule that changed it. Steps that propose no changes may be bundled into the next commit. One PR may carry several steps. Never raise a Rector level in the same PR as a PHPStan level change.

- Keep PHPStan clean at the level configured in `phpstan.neon`. Do not lower the level or add suppressions, exclusions, or baselines without approval.
- Fix the underlying issue. Prefer accurate native types, relationship generics, and PHPDoc. Do not weaken assertions or misrepresent types to satisfy PHPStan.
- If a fix would change application behaviour, establish the intended behaviour and add regression coverage where appropriate.

<laravel-boost-guidelines>
=== .ai/account-area rules ===

## Account area

Personal settings live in the Account cluster (`App\Filament\Member\Clusters\Account`) in the Member panel: Details, Feeds, Notifications, Security and Your data, under `/account/`. Add new personal settings pages to that cluster rather than as user-menu items. The user menu has one Account entry, and Teams and Admin link to it. When a page moves, add a permanent redirect from its old URL in `routes/web.php`.

=== .ai/agent-guidance rules ===

# Agent guidance sources

`AGENTS.md`, `CLAUDE.md` and the skills under `.cursor/skills`, `.claude/skills` and `.github/skills` are generated by Laravel Boost. `boost:update` replaces them, so never edit them by hand. Edit the sources in `.ai/` instead:

- **Project guidance:** one topic per file in `.ai/guidelines/{topic}.md`.
- **Changing a Boost section:** add an override at the same path as Boost's source. Core sections need the Blade extension: `foundation.blade.php`, `boost/core.blade.php`, `sail/core.blade.php`, `enforce-tests.blade.php`. Package sections are `{package}/core.md`, for example `laravel/core.md` or `phpunit/core.md`. Keep overrides free of Blade syntax.
- **Skills:** add or override a skill in `.ai/skills/{name}/`. Boost links it into each agent's skills folder.

After editing a source, run `vendor/bin/sail artisan boost:update --no-interaction` and commit the sources with the regenerated files. On a clean tree, `boost:update` must change nothing. If it removes guidance, restore it in `.ai/`, not in the generated files.

An override replaces Boost's whole section and does not pick up upstream changes. After upgrading Boost or a package with guidelines, compare each override with the new upstream text and merge what still applies. Remove an override that no longer differs.

Keep always-loaded guidance short. Put task-specific how-to in a skill and leave a one-line pointer saying when to read it.

=== .ai/ai-and-credit-efficiency rules ===

# AI and Credit Efficiency

- Keep AI work proportionate: use the smallest relevant context, the fewest useful tool calls, and focused tests. Avoid broad repository scans, repeated reads, speculative subagents, and external research when the answer is already clear locally.
- Before repeating a PHP edit across files, check whether Rector can do it (`vendor/bin/sail bin rector list-rules`, or `vendor/bin/rector list-rules` inside Sail). Use Pint for formatting.
- Preview one configured rule on the relevant paths with `rector process <paths> --dry-run --only='<fully qualified rule class>'` using the same command prefix. Review the diff, then omit `--dry-run` to apply the matching edits. Handle exceptions and behaviour changes individually. Scoped runs do not replace the full sign-off checks below.
- For large diagnostic sets, start with a compact machine-readable summary. Group PHPStan findings by identifier and fix shared causes at source before working file by file.
- Propose a custom Rector rule only when recurring project-specific edits justify its maintenance. Keep rule expansion separate from the refactor.
- Proceed without asking when the task is bounded, the desired behavior is clear, and implementation is likely more efficient than handing it back.
- Before substantial open-ended research or multi-step work, assess whether it is best done by Copilot/Cursor, Gemini, or the product owner. If the task depends on live legacy behavior, operational access, product judgment, or real-world acceptance, ask the product owner to investigate or decide rather than guessing from source code.
- If broad independent reasoning or alternative prioritization is needed, suggest Gemini and offer a concise, sanitized prompt the product owner can use. Never send repository code, private data, credentials, or other sensitive material to Gemini or another external service.
- When a task is likely to consume significant credits or its direction is uncertain, pause before doing that work. Briefly state what is known, what needs resolving, and the lower-cost options; ask whether to continue with Copilot/Cursor, have the product owner investigate or implement a part, or use Gemini for independent reasoning. Do not pause for routine, clearly scoped implementation.
- Use the product owner's strong domain and backend experience: keep domain decisions and legacy interpretation with them; favor AI assistance for bounded Livewire, front-end, and feature-test implementation and iteration. Use AI for execution and alternatives, not as the authority on legacy requirements.

=== .ai/application-palette rules ===

## Application Palette

Use `App\Support\Palette` for semantic colors in Filament components and status enums instead of hard-coded Filament color names or `Color` constants:

- `Palette::positive()` for affirmative or confirmed states (green).
- `Palette::destructive()` for negative, cancellation, or removal states (red).
- `Palette::uncertain()` for tentative or undecided states (amber).
- `Palette::neutral()` for present but undecided or informational states (gray).
- `Palette::manager()` for team-manager identity (sky).

Use the palette method that matches the meaning of the UI, not merely its appearance. If a reusable semantic color is needed and none fits, extend `Palette` with a clearly named method rather than adding a one-off color. The panel's primary color is configured separately.

=== .ai/commit-signing rules ===

## Commit signing

Prefer signing each commit when it is created. Temporary unsigned commits are allowed on local feature branches when signing is unavailable or a run will be unattended. Make that choice explicit, record the starting commit, and tell the product owner what remains unsigned. Do not disable signing in Git configuration or bypass hooks.

Before opening or updating a PR (including pushing to an existing PR), re-sign any temporary commits and verify **every** commit in the PR range against the latest base, normally `origin/main..HEAD`. Stop if any signature is missing or cannot be verified. Re-signing changes commit IDs: keep temporary commits local and ask before rewriting shared history.

=== .ai/filament-actions-on-livewire-components rules ===

## Filament actions on Livewire components

On Livewire components that use `InteractsWithActions`, Filament resolves mounted actions by method name after each request. `Action::make('assign')` must be returned from `assignAction()` (or a method literally named `assign`). Nested actions in an `ActionGroup` follow the same rule. A mismatch (for example `Action::make('assignTask')` on `assignAction()`) renders the trigger but clicks do nothing. Prefer `BookingTasks` / `TaskAssigneePanel` as the naming pattern, and cover new panel actions with `callAction` / `mountAction` tests.

=== .ai/filament-icons rules ===

## Filament icons

Prefer icons in this order:

1. **Heroicon** (`Filament\Support\Icons\Heroicon`) whenever a suitable glyph exists. Use outlined vs solid the way neighbouring Filament code already does.
2. **Lucide** (`mallardduck/blade-lucide-icons`, Blade name `lucide-{name}`) only when Heroicons has no suitable glyph. Pass that string to `->icon()` / `HasIcon::getIcon()`.
3. Do not add further icon packages without approval. Do not migrate existing Heroicons to Lucide, and do not replace Filament chrome icons.

=== .ai/filament-ui-conventions rules ===

## Filament UI Conventions

- **Navigation within a group:** keep items alphabetical by navigation label. When adding or renaming an item, renumber that group's `navigationSort` values densely from 1 so the order stays alphabetical (e.g. Teams **Setup**: Activities, Equipment sets, Venues). Nested items under a parent (e.g. Debriefs under Bookings) stay with their parent and do not reshuffle siblings in the parent group. Ungrouped items such as dashboards keep their existing negative sorts outside this rule. Ungrouped Teams top nav: **Overview** (team dashboard), then **Manager** (managers only), then cross-panel **Home**. Teams **Manage** is alphabetical (Keys, Members, Reports). Teams group order is feature-gated **Merchandise** (Shop flag; alphabetical within: Issued, Items, later Orders/Shop), then **Manage**, then **Setup**, then **Admin**.
- When an enum is shown in Filament, implement `HasLabel`; add `HasColor` and `HasIcon` when they help distinguish values. Return translated labels, semantic colors from `App\Support\Palette`, and icons following the Filament icons hierarchy. Apply this when the enum is in scope rather than restyling unrelated enums. `BookingStatus` is the pattern: confirmed is green with a check circle, tentative is yellow with a question-mark circle, and cancelled is red with an x circle. Accreditation, membership role, attendee status, and the permit, qualification, and task enums from [climbing-team pull 303](https://github.com/foxcoverts/climbing-team/pull/303) are the reference.
- **Form select options:** for backed enums with meaningful icons, use `App\Filament\Support\Forms\EnumSelect` as in `EnumSelect::make('weather')->options(WeatherCondition::class)`. Pass the enum class directly, not a closure or a second mapping. `HasLabel`, `HasIcon` and optional `HasColor` provide the text, icon and semantic icon colour in both the dropdown and selected value. Never rely on colour or icons alone. Keep plain selects where icons add nothing. Enum options load with the form; enabling label search on icon options uses Livewire so searches match text, not SVG markup.
- **Table filters:** use `App\Filament\Support\Tables\EnumSelectFilter::make('status')->options(BookingStatus::class)` for the same enums. Use `onlyCases([...])` to limit the choices. Keep pills in Filament’s **Active filters** row: one removable indicator per filter, with individually coloured icons for multiple selections.
- **Grouped enum options:** both components accept `->groupedOptions(['__empty' => __('None'), __('Team') => MembershipRole::class, __('System') => AccountRole::class])` (Admin Users → Roles). Keep backing values and standalone option keys unique across groups. Grouped fields submit scalar values, not enum cases.
- Use **Remove**, **Remove selected**, and **Removed** in user-facing actions that take related records off a parent. Keep Filament's detach/dissociate action types and existing localized wording overrides; do not restore relationship jargon in labels, modal copy, or notifications.
- Do not display seconds in booking dates or times.
- Do not display record IDs in user-facing screens.
- Show slugs only on edit forms, never in lists, view screens, or create forms.
- Do not show another person's email address, phone number, or emergency-contact details in multi-person lists or tables. Keep those details on individual-person screens where US-58 acknowledgement and existing authorization can be enforced. Only make an exception when a user story explicitly requires it, and preserve its access and time limits.
- **Forms and infolists:** on resource pages, multi-section layouts, and other bare form surfaces, every field lives in a `Section` with `->icon(…)->columns(1)->columnSpanFull()`. Do not leave fields on Filament’s default multi-column schema. **More than one root section is allowed** when the groups are distinct; do not collapse everything into a single wrap. Pattern: Member (one section), User (**User** and **Access** as siblings), and the booking **form and infolist** (`BookingResource`; the member booking view uses the same infolist section). Booking sections also set `iconColor` from the status enum. **Short or simple action modals** skip the section chrome when a section would only wrap the whole form without adding useful grouping, and put the icon on the modal header via `->modalIcon(…)` instead — equipment set create/edit group and set modals are the pattern. Keep sections when the modal has distinct groups that benefit from them.
- **Repeaters / grouped fields:** stack inner fields unless a true side-by-side pair is required. The booking form’s fused start/end schedule groups are the example of that exception; Keys and Locks have no such pair.
- **Empty values:** prefer hiding blank infolist entries over `->placeholder('-')`. Use `->hidden(...)` or `->visible(...)` with a positive statement of intent in the closure (e.g. `->hidden(fn (Venue $record): bool => empty($record->location->addressArray()))`), not a negated condition on the other helper.
- **`hidden` / `visible`:** pick the helper whose closure reads as an affirmative reason — hide when empty, show when the user may edit, and so on. Avoid `->visible(fn (…) => ! …)` / `->hidden(fn (…) => ! …)` when the other helper would state the same rule positively.
- **Member-facing copy:** do not mention system admin, or other internal roles the member does not use.
- **Selects that mix a special destination with people:** keep the special option visually separate (ungrouped or its own group) and wrap the people in an optgroup, as Pass does for cupboard vs Members.
- **Dashboard widget meta:** item rows on member/team dashboard widgets use **chips only** for due time, priority, team, venue, and similar meta. Do not mix Filament badges into that chip row. Colour a chip with `get_color_css_variables(...)` and the palette/`HasColor` colour when it needs semantic colour (priority, team brand). Filament badges stay on tables, forms, infolists, and section chrome — not in widget chip rows.
- **`recordTitleAttribute`:** prefer `protected static ?string $recordTitleAttribute` on the resource. Filament’s `configureTable()` already applies it, so do not repeat the same attribute on `table()` / `*Table::configure`. Relation managers keep their own title-attribute wiring. When already editing a resource table that restates the resource attribute, drop the redundant table call — do not open files only to strip these.
- **Shared schemas:** when splitting or editing resource form / infolist / table classes, check whether another panel already has the same schema. If the fields and layout match (or should), prefer one shared class under a neutral namespace such as `App\Filament\Venues` (`VenueLocationSchema`, `VenueInfolist`) over parallel panel copies. Keep panel-only differences in the resource or a thin wrapper; do not share when behaviour meaningfully diverges.
- **Shared resource tables:** when Admin and Teams (or other panels) would otherwise duplicate the same columns and row shape, prefer one shared table class and keep panel-specific filters, record actions, and toolbar actions on each resource’s `table()` (compose after `SomeTable::configure($table)`). Do not force a share when the columns or row behaviour already diverge — separate `*Table` classes are fine then (Venues is the example).
- **Boy scout:** when already working in an area, bring nearby code up to the standards that apply there; do not open unrelated files only to clean them. Known cases: Filament forms/infolists already being changed → this layout; resource tables already being changed → drop a redundant `->recordTitleAttribute(...)` that matches the resource; test files already being changed → drop discarded-copy `assertDontSee` scaffolding (see Testing) and replace deprecated Filament test helpers (e.g. `*InfolistAction*` / `*TableAction*` → `TestAction::make(...)`) flagged by IDE diagnostics.
- **Setup catalog tables:** put model `description` / `notes` on the primary name/title column via `->description(...)`, not as a sibling column. Documents and Tasks are the reference; Admin Activities and Venues follow the same pattern. Keep operational notes (e.g. Logbook) as their own column when they are the row’s content, not setup metadata.
- **Textarea submit shortcut:** when a Filament action modal (or similar panel form) includes a `Textarea` where submitting from the keyboard is useful, wire `App\Filament\Support\SubmitsOnModEnter::attributes()` via `extraAlpineAttributes` so Cmd/Ctrl+Enter submits the enclosing form while plain Enter keeps newlines. Prefer that helper over one-off Alpine. Do not use it where Enter already means send (booking comments use Enter / Shift+Enter).

=== .ai/git-branches rules ===

## Git branches

`main` is a protected branch. Do not commit to it or push to it. Create or switch to a feature branch for work, and open a pull request into `main`. If commits land on `main` locally by mistake, move them onto a feature branch and reset local `main` to `origin/main`.

=== .ai/in-app-tours rules ===

## In-app tours

When shipping or substantially changing a member- or manager-facing feature, consider an in-app tour (or an update to an existing one). Prefer a tour over a news how-to for evergreen “how this works” guidance. Defer only when the UI is still too unsettled, or the product owner decides Help copy alone is enough for now.

Create new tours with `vendor/bin/sail artisan make:tour {Name}` (or `php artisan make:tour` inside Sail); choose the audience role from the documented glossary (User, Oversight, System admin, Member, Manager, Attendee, Lead instructor, Assignee) via the interactive select or `--role=`. That places the class under `App\Tours\{Role}\` with a matching KEY prefix (e.g. `manager.create-booking`, `system-admin.…`). Do **not** organise tours by Filament panel (`Member`/`Teams` as panel folders). **Parent** has no tour audience yet. Capability badges (key holder) and outside contacts (treasurer) do not get tour folders — nest under the nearest role (`Member` for pass-key; merch shop under Member, merch ops under Manager when those land). Fill in the stub and register the class in `App\Tours\RegisteredTours::all()` for Member/Teams Help, or the Admin panel plugin list when the tour is Admin-only. Do **not** copy or invent structure from existing tour classes — they may lag the stub; the generator is the source of truth. Persist completions by the tour’s stable string `KEY`, never `::class`. Implement `keywords()` with a few search-only synonyms (nav labels, RSVP-style terms, domain slang) so global Help search can find the tour when the `label()` alone would miss; never render keywords in the UI, and do not index step titles or descriptions. Merchandise tours should get keywords when they land. Prefer `data-tour` targets via `TourTarget::attributes()` (in Blade, merge with `new ComponentAttributeBag(TourTarget::attributes(…))` — bare `@attributes(…)` on a plain HTML tag does not apply). Use `TourStep` flags for interaction (`allowPageInteraction()`, `advanceOn()`, `ensure(TourEnsure::…)`, optional `page(Page::class)` for multi-page handoffs) and `overlayClickBehavior()` on the tour (default `TourOverlayClickBehavior::None`). **Soft Filament confirmation modals** (Pass, Give, Invite, Add, Edit attendance, and similar explore-without-committing dialogs): do not leave the highlight on the trigger after the dialog opens — use a trigger step with `advanceOn('click')`, then `TourStep::softModal(TourEnsure::…ModalOpen, …)` so the runner targets the open window, re-drives after ensure/Previous, and advances when the dialog closes (cancel or confirm). Add the `TourEnsure` constant and a matching `ensure*` handler in `resources/js/tours.js` (open without `.click()` on the current `advanceOn` target). Follow with `ensure(TourEnsure::ModalClosed)` on the next step when Previous must not leave a stale dialog. Soft-modal steps are skipIfMissing: the runner pre-skips when the dialog is not open (e.g. after a skipped trigger) so Next does not wait on ensure timeouts. Prefer `isAvailable()` when the walkthrough needs that trigger UI. Keep multi-step walkthroughs inside one dialog (debrief, lead person) on field targets instead. Link soft-stops that navigate (`a[href]`) rely on the runner’s capture handoff — do not expect Driver `advanceOn` alone to survive a same-page reload. Put the Help “Open page” destination first in `pages()`; an empty `pages()` means the tour matches every Filament page (header-chrome walkthroughs such as the notification bell — leave step `page()` unset so Start does not hand off). Off-page Start hands off via `entryPages()` when that differs, otherwise `pages()[0]`. Then per-step `page()` continues the walkthrough. Parallel starts (Member vs Teams panel lists) declare `entryPages()` so a handoff skips the sibling list. Use `skipIfMissing()` for targets that are often absent (e.g. empty task panels). Dashboard widgets and relation managers stay Livewire-lazy for normal browsing — do not set `$isLazyLoaded = false` only for tours; `resources/js/tours.js` eager-loads pending lazy placeholders before `skipIfMissing` decisions so below-the-fold targets can appear. CSS selectors are allowed when the target is Filament chrome you do not own. An `ensure` must not `.click()` the current step’s `advanceOn` target (open menus via Livewire/`mousedown` on a non-advance control); the runner also skips a duplicate `moveNext` if the step already advanced. Multi-page progress lives in `sessionStorage`: planned handoffs resume silently; wandering back keeps the Help shortcut lit and offers Resume beside Start/Replay (not a third Restart button). Implement `isOffered()` when a tour is role-gated (e.g. manager setup — hide from Help when the user manages no teams; system-admin / oversight tours similarly). Implement `isAvailable()` when a tour needs live UI (outstanding invites, etc.); unavailable tours stay out of unplayed, auto-start, and the Help badge. When `isAvailable()` can be false, implement `unavailableHint()` with short British member/manager copy that says what the tour needs (e.g. “This tour needs another person on the booking.”) — not jargon about pages, rosters, or gating. Default Help text is “Not available on this page”. Add `recoveryUrl()` / `recoveryLabel()` when there is a useful destination (Open booking, Open Feeds); Help shows that link beside the disabled Start/Replay. `ToursPlugin` merges into the registry rather than replacing.

=== .ai/inbox-notifications rules ===

## Inbox notifications

Every deferrable notice stored through `RecordsInbox` has a URL from `inboxUrl()`. The inbox row opens the resource view page. That page marks the row read and redirects to the URL. It does not render the notice.

When the record that notice points at has since been removed, delete the inbox row instead of redirecting. That includes a booking, task, news post, or key, and a comment that has been removed completely. Clear the row when the record is deleted, and again when the inbox or notification panel is shown, so a row already left behind does not open a missing page. A soft-deleted comment still opens its booking or task, so that notice stays.

Give every new notice a destination: the booking, key, team, person, or list the reader should open. Do not send a notice from a branch where `inboxUrl()` would return null.

If a notice truly cannot have a destination, stop and change `ViewNotification` so it shows the message instead of redirecting. Do not add that screen before such a notice exists.

The unread badge and inbox list use `read_at`. The digest outstanding queue is rows with both `read_at` and `digest_notified_at` null. When you send that notice's own email (immediate optional mail, or a one-item digest replay) and the member can clear it in-app, call `InboxNotification::markDigestNotified()` so only `digest_notified_at` is set and the unread badge stays. Use `markReadForDelivery()` when the member opens the destination, takes an action, or marks it read. Preference-blocked sends leave both null.

=== .ai/local-browser-accounts rules ===

## Local browser accounts

The gitignored file `.agent-accounts.json` lists local logins that are safe for browser checks. It is not seeded and must not be committed. A fresh database still has no users so the first person can register.

- Before signing into the local app, read that file and pick the account whose `use_for`, teams, and panels match the check. Do not inspect the database to choose a login when the file already has a suitable entry.
- Never sign in as a real person's mailbox (for example a Gmail address) unless that person listed it in the file.
- Prefer an existing account. Create a new local user for browser work only when none fits. Use an `@example.test` address, a known password, and append an entry with name, email, password, panels, teams (name, slug, role), flags, and `use_for`.
- If you change an account you created, update its entry. If a listed password fails, stop and tell the product owner; do not reset a password you did not just set.
- Feature tests keep using factories. Do not create users only to fill this file.

=== .ai/outbound-mail-content rules ===

## Outbound mail content

New mail follows these rules.

- Send team mail from that team's address: `mail_from_local`, or `team+{slug}` when the local part is blank. Do not send every team from the bare site address.
- The From name that will be sent is at least two words. That is `mail_from_name`, or the team name when the From name is blank. `Team::mailFromNameIsThin()` is that check. The Admin team form refuses to save a shorter name. Do not rewrite the name when sending.
- The body is more than one sentence: what happened, and what it means or what to do. A session, a comment, or a list already counts.
- A button does not repeat the raw URL underneath. Build notifications with `App\Notifications\Messages\MailMessage`, which uses `mail.notification`. That template has no “copy and paste the URL” subcopy. Do not call `action()` on Laravel's default notification template, or the repeated link comes back.
- Member-facing copy stays British English.

=== .ai/public-form-pages rules ===

## Public form pages

Pages that use `layouts.filament-form` (mail-preference links from email and similar token or signed-out forms) are not Filament panel schemas. That layout loads CDN Tailwind without `@tailwindcss/forms`, so a class like `border-slate-300` with no `border` or padding renders as a naked native control. Invitation create-account uses Filament `SimplePage` with `ContactFields` like profile and annual confirm.

Style those controls with the shared Blade components, not ad-hoc input classes:

- `x-form.input` for text, email, and password fields (`rounded border`, `px-3 py-2`)
- `x-form.select` for selects (`appearance-none`, `pl-3 pr-10`, chevron)

Labels are `block text-sm font-medium`. Helper copy is `text-sm` or `text-xs font-normal` and does not replace a visible field border. When adding a public form on this layout, reuse the components. Do not invent a third set of input classes. Filament panel pages keep using Filament fields.

=== .ai/queued-mail rules ===

## Queued Mail

Outbound email must leave the request on the queue. New mailables and mail notifications implement `ShouldQueue`, call `$this->afterCommit()` in the constructor, and set `$deleteWhenMissingModels = true`. `use Queueable` alone does not queue delivery.

Booking invite, update, confirm, and cancel mail already leaves the request through `SendBookingNotification`. Do not add `ShouldQueue` to those mailables, or the debounce job will enqueue a second hop. Keep `Mail::send()` inside that job.

Account emails the person is waiting for are sent immediately, not queued: the two-factor sign-in code (`EmailAuthenticationCodeNotification`), the password reset link (`PasswordResetLinkNotification`), and email verification (`VerifyEmailAddressNotification`). Each is one email to the person on screen, and the queue worker can add up to a minute. The last two replace Filament's queued `ResetPassword` and `VerifyEmail` through container bindings in `AppServiceProvider`. Do not add `ShouldQueue` to them, and do not send Filament's originals directly.

Use `Mail::assertQueued()` for queued mailables and `Mail::assertSent()` for mail sent inside `SendBookingNotification`.

=== .ai/static-analysis-and-rector rules ===

## Static analysis and Rector

After modifying PHP files, run both CI checks before sign-off alongside Pint and the full test suite:

- PHPStan: `vendor/bin/sail bin phpstan analyse --no-progress --memory-limit=1G` (inside Sail: `vendor/bin/phpstan analyse --no-progress --memory-limit=1G`).
- Rector: `vendor/bin/sail bin rector process --dry-run --no-progress-bar --memory-limit=1G` (inside Sail: `vendor/bin/rector process --dry-run --no-progress-bar --memory-limit=1G`).

Review Rector's proposed changes before applying them. Limit writes to the affected files, then rerun the full dry run. It must report no errors or proposed changes. Do not disable rules or exclude files without approval.

Raise `withTypeCoverageLevel` / `withCodeQualityLevel` one step at a time. Each step that changes code gets its own commit, named after the rule that changed it. Steps that propose no changes may be bundled into the next commit. One PR may carry several steps. Never raise a Rector level in the same PR as a PHPStan level change.

- Keep PHPStan clean at the level configured in `phpstan.neon`. Do not lower the level or add suppressions, exclusions, or baselines without approval.
- Fix the underlying issue. Prefer accurate native types, relationship generics, and PHPDoc. Do not weaken assertions or misrepresent types to satisfy PHPStan.
- If a fix would change application behaviour, establish the intended behaviour and add regression coverage where appropriate.

=== .ai/system-admin-is-not-a-team-manager rules ===

## System admin is not a team manager

`User::isSystemAdmin()` does **not** imply `manages($team)`. Prefer `manages($team)` (or lead checks) for booking create/update, attendance override/rollcall, debrief complete, and manager booking triage. Allow `isSystemAdmin() || manages($team)` only where product rules intentionally let admins act without membership (equipment sets, catalog give, members/roles, Manager bounce dashboard access without triage). Do not invent a helper that treats every admin as a manager.

=== .ai/test-layering rules ===

## Test layering

Prefer a plain unit test for logic that needs no database, Livewire, or HTTP: parsing, date and duration arithmetic, formatting, enum and value-object behaviour, and the decision logic behind validation rules. Unit tests extend `PHPUnit\Framework\TestCase` (not `Tests\TestCase`) and do not use `RefreshDatabase`. Use `Carbon::setTestNow()` (reset in `tearDown`) and data providers rather than the real clock or copy-pasted cases.

When a feature is mostly logic, extract it into a framework-free class under `App\Support` (or the model, enum, or value object it belongs to) so it can be unit tested. Keep the adapters thin: Filament closures, validation rules, and model helpers should only call that class and translate its result.

Feature tests cover wiring: authorisation, persistence, that a form or action calls the logic, and translated messages. Do not re-test the logic's edge cases through the UI. This overrides the Boost line "Most tests should be feature tests" for pure logic.

When already changing a feature test that only exercises pure logic through the UI, move that case to a unit test. Do not open unrelated tests only for this.

In feature tests on the `teams` panel, `TestCase::actingAs()` automatically sets the Filament tenant to the user's first managed team (falling back to their first team, or `Team::first()` for system admins). Set up the team (e.g. `Team::factory()->withTasks()`) before `actingAs()`, or call `Filament::setTenant($team)` *after* `actingAs()` when targeting a different team or after mutating team features.

=== .ai/user-story-progress rules ===

## User Story Progress

When a code change meets, partly meets, or stops meeting a user story's acceptance criteria, update that story in the same change. Stories are in `docs/stories/`; keep each file's frontmatter status in sync with its entry in `docs/stories/README.md`.

- Compare the change against the story's acceptance criteria.
- Use `done` only when every criterion is met in this repository.
- Use `partial` when some criteria are met and some remain; describe the remaining work in the story file. Criteria for functionality not yet built remain open.
- Leave unrelated `not-started` stories unchanged.

=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

## Command Execution Context

This repository's `.devcontainer/devcontainer.json` attaches VS Code to the `laravel.test` service in `compose.yaml`, which is the Laravel Sail application container. When the current terminal is already in that container, run application commands directly: `php artisan ...`, `composer ...`, `npm ...`, and `php ...`. Do not wrap them in `vendor/bin/sail`; that would unnecessarily try to start another container.

Before choosing a command form, check the current shell for `LARAVEL_SAIL=1` (for example, `printenv LARAVEL_SAIL`) and consult the Dev Container service configuration if needed. A generic container marker alone does not prove the shell is in Sail. If the shell is outside the Sail application container, use `vendor/bin/sail` for commands that need the app runtime, provided Sail is available.

Sail lifecycle and orchestration commands such as `up`, `stop`, and `open` are different: run them from a shell with access to Docker Compose, not from inside the application container. Commands shown below with a `vendor/bin/sail` prefix are for shells outside the Sail application container; use the equivalent direct command when already inside it.

Before relying on a package's API, confirm its installed version:

- PHP packages: run `composer show --direct` inside the Sail application container, or `vendor/bin/sail composer show --direct` outside it. Use the same context-dependent form for `composer show <vendor/package>`.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.
- Spelling: use US English in code (PHP identifiers, DB columns, config keys, routes, CSS/JS identifiers, test method names — e.g. `color`, `favor`, `normalize`). Use British English in user-facing interface copy (Filament labels, helper text, notifications, member-facing markdown, `__()` / lang strings — e.g. `colour`, `organise`, `normalise`), unless quoting a proper noun or third-party term.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `vendor/bin/sail npm run build` or ask the user to run `vendor/bin/sail npm run dev` or `vendor/bin/sail composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `vendor/bin/sail artisan route:list`). Use `vendor/bin/sail artisan list` to discover available commands and `vendor/bin/sail artisan [command] --help` to check parameters.
- Inspect routes with `vendor/bin/sail artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `vendor/bin/sail artisan config:show app.name`, `vendor/bin/sail artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `vendor/bin/sail artisan tinker --execute 'Your::code();'`
    - Double quotes for PHP strings inside: `vendor/bin/sail artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== sail rules ===

# Laravel Sail

- This project uses Laravel Sail, and its VS Code Dev Container attaches directly to the `laravel.test` Sail service. Follow the command execution context rules above.
- From outside the app container, start services using `vendor/bin/sail up -d` and stop them with `vendor/bin/sail stop`. Run `vendor/bin/sail open` from a shell with Docker Compose access.
- Inside the app container, run application commands directly. For example: `php artisan migrate`, `composer install`, `npm run dev`, or `php [script]`.
- Outside the app container, prefix app-runtime commands with `vendor/bin/sail`. For example: `vendor/bin/sail artisan migrate`, `vendor/bin/sail composer install`, `vendor/bin/sail npm run dev`, or `vendor/bin/sail php [script]`.
- View all available Sail commands by running `vendor/bin/sail` without arguments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `vendor/bin/sail artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `vendor/bin/sail artisan list` and check their parameters with `vendor/bin/sail artisan [command] --help`.
- If you're creating a generic PHP class, use `vendor/bin/sail artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `vendor/bin/sail artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `vendor/bin/sail artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.
- Negative UI assertions (`assertDontSee` / `assertDontSeeHtml`) stay when they lock visibility or toggle behaviour — empty widgets, excluded records, actions that disappear after a state change, and similar. Do not keep negatives that only prove discarded copy or temporary scaffolding from an earlier draft is gone; assert the desired positive copy instead. Boy-scout those leftovers when a test file is already being changed; do not open unrelated tests only to strip them.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/sail bin pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/sail bin pint --test --format agent`, simply run `vendor/bin/sail bin pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `vendor/bin/sail artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change while iterating. Pass a file path or `--filter=testName` to `vendor/bin/sail artisan test --compact`.
- Rerun a test after each change to it.
- Before sign-off (handing finished work to the product owner, or opening / updating a PR), run the full suite with `vendor/bin/sail artisan test --compact`. Do not rely on PR CI as the first full run.
- Run `vendor/bin/sail bin phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

=== ralphjsmit/laravel-filament-activitylog/core rules ===

## Filament Activitylog Pro

Easily add beautiful timelines to your Filament apps. Works out-of-the box & integrates with Spatie Activitylog. Its full documentation is available to you as machine-readable Markdown.

- Before writing or changing code that uses this package, consult the docs — do not guess the API.
- Start at the index: `https://filamentplugins.com/filament-activitylog-pro/docs/v2/llm/llms.txt`, then fetch the specific `<group>/<page>.md` files you need. Each `.md` page is fully assembled. For the whole documentation in one file, use `llm/llms-full.txt` at the same path.
- The `filament-activitylog-pro` skill describes this workflow in detail — use it whenever you work with this package.

=== spatie/laravel-activitylog/core rules ===

## Activitylog

- `spatie/laravel-activitylog` logs model events and manual activities to a database table, with subjects, causers, tracked attribute changes, and custom properties.
- Always activate the `activitylog-development` skill when working with activity logging or any code that uses the `LogsActivity`, `CausesActivity`, or `HasActivity` traits, `LogOptions`, the `Activity` model, or the `activity()` helper.
- If the skill is unavailable, read `vendor/spatie/laravel-activitylog/resources/boost/skills/activitylog-development/SKILL.md` before making changes.

</laravel-boost-guidelines>
