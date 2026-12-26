---
name: filament-development
description:
  Builds Filament application and admin panel interfaces. Use when creating,
  modifying, testing, or debugging Filament panels, resources, relation managers,
  pages, schemas, forms, tables, actions, infolists, widgets, imports, or exports.
  Also holds this project's conventions for palette colours, icons, enum display,
  navigation order, section layout, and public form pages.
---

# Filament Development

- Filament is a Laravel UI framework built on Livewire, Alpine.js, and Tailwind CSS. UIs are defined in PHP via fluent, chainable components. Follow existing conventions in this app.
- Use the `search-docs` tool for official documentation on Artisan commands, code examples, testing, relationships, and idiomatic practices. If `search-docs` is unavailable, refer to https://filamentphp.com/docs.

## Artisan

- Before creating a Filament resource, page, relation manager, widget, or other generated component, check the installed Filament version in `composer.json`, discover the available `make:filament-*` commands with `php artisan list`, and inspect the chosen command's `--help`.
- Run the most specific suitable generator with the required options and `--no-interaction`. Follow the repository's Laravel/Sail command-context instructions in `AGENTS.md` (`php artisan` inside the app container; `vendor/bin/sail artisan` outside it).
- Treat generated files as the version-matched scaffold, not as finished application code. Read every generated file, preserve the current Filament API and lifecycle, then adapt it to this app's explicit architecture, authorization, UX, naming, and testing conventions. Do not replace the generator's scaffold by copying a nearby resource wholesale, especially when that example conflicts with current docs or project rules.
- If no suitable generator exists, or its output cannot sensibly serve the requested component, create the files manually using the installed-version docs and the closest relevant project patterns. Keep the implementation focused and explain any necessary deviation.

## Patterns

Always use static `make()` methods to initialize components. Most configuration methods accept a `Closure` for dynamic values.

Use `Get $get` to read other form field values for conditional logic:

### Conditional form field visibility

```php
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;

Select::make('type')
    ->options(CompanyType::class)
    ->required()
    ->live(),

TextInput::make('company_name')
    ->required()
    ->visible(fn (Get $get): bool => $get('type') === 'business'),
```

Use `Set $set` inside `->afterStateUpdated()` on a `->live()` field to mutate another field reactively. Prefer `->live(onBlur: true)` on text inputs to avoid per-keystroke updates:

### Reactive field update

```php
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Str;

TextInput::make('title')
    ->required()
    ->live(onBlur: true)
    ->afterStateUpdated(fn (Set $set, ?string $state) => $set(
        'slug',
        Str::slug($state ?? ''),
    )),

TextInput::make('slug')
    ->required(),
```

Compose layout by nesting `Section` and `Grid`. Children span one column by default. Use `->columnSpan()` to span multiple columns or `->columnSpanFull()` to span the full width:

### `Section` and `Grid` layout

```php
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;

Section::make('Details')
    ->schema([
        Grid::make(2)->schema([
            TextInput::make('first_name'),
            TextInput::make('last_name'),
            TextInput::make('bio')
                ->columnSpanFull(),
        ]),
    ]),
```

Use `Repeater` for inline `HasMany` management. `->relationship()` with no args binds to the relationship matching the field name:

### `Repeater` for `HasMany`

```php
use Filament\Forms\Components\Repeater;

Repeater::make('qualifications')
    ->relationship()
    ->schema([
        TextInput::make('institution')
            ->required(),
        TextInput::make('qualification')
            ->required(),
    ])
    ->columns(2),
```

Use `state()` with a `Closure` to compute derived column values:

### Computed table column value

```php
use Filament\Tables\Columns\TextColumn;

TextColumn::make('full_name')
    ->state(fn (User $record): string => "{$record->first_name} {$record->last_name}"),
```

Use `SelectFilter` for enum or relationship filters, and `Filter` with a `->query()` closure for custom logic:

### Table filters

```php
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

SelectFilter::make('status')
    ->options(UserStatus::class),

SelectFilter::make('author')
    ->relationship('author', 'name'),

Filter::make('verified')
    ->query(fn (Builder $query) => $query->whereNotNull('email_verified_at')),
```

Actions are buttons that encapsulate optional modal forms and behavior:

### Action with modal form

```php
use Filament\Actions\Action;

Action::make('updateEmail')
    ->schema([
        TextInput::make('email')
            ->email()
            ->required(),
    ])
    ->action(fn (array $data, User $record) => $record->update($data)),
```

### Wizard in an action modal

Use the action's own `->steps()` for a multi-step modal. Never place a `Wizard` component inside `->schema()`, `->form()` or `createOptionForm()`: the modal then wraps the whole wizard in one `<form>`, so pressing Enter in any step submits the action and skips the remaining steps. With `->steps()` the action drops that wrapper and each step handles Enter itself (next step, or submit on the last step).

```php
use Filament\Actions\Action;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;

Action::make('create')
    ->steps([
        Step::make('Details')->schema([/* ... */]),
        Step::make('Confirm')->schema([/* ... */]),
    ])
    ->modifyWizardUsing(fn (Wizard $wizard): Wizard => $wizard->submitAction(/* custom final button */))
    ->action(fn (array $data) => /* ... */),
```

- `->steps()` replaces the modal footer; the wizard renders its own Back, Next, Cancel and submit buttons. `modalSubmitAction()` and `modalCancelAction()` do not apply, so do not call `modalSubmitAction(false)` on a wizard.
- Customise the wizard with `->modifyWizardUsing()`, plus `->startOnStep()` and `->skippableSteps()` on the action. A custom `submitAction()` must call `$wire.callMountedAction()` itself, because there is no form to submit. Resolve anything that needs the wizard's state path lazily (for example in an `Htmlable::toHtml()`), as the wizard has no container when the callback runs.
- On a `Select`, keep `->createOptionForm()` returning the steps (it makes the create-option action exist), then call `->steps()` and `->modifyWizardUsing()` inside `->createOptionAction()`. Persist the result in `->createOptionUsing()`.
- On a resource `CreateRecord` page use the `HasWizard` concern and `getSteps()` instead. That page has no form wrapper either.
- A step's fields are only validated when moving forward, so check any cross-step rule again in the final action.

## Boy scout rule

When modifying an existing Filament resource, page, widget, form, infolist, table, or action, bring the surface being changed into line with the applicable project conventions in `AGENTS.md` where it is safe and reasonably within scope. For example, when a form or infolist is already being changed, apply the required section layout; use the semantic palette and icon guidance for components in scope.

Keep this cleanup bounded to the component or screen being touched. Do not restyle unrelated resources or expand a focused change into a broad UI redesign. If conformity would require unrelated behavior changes or substantial scope, leave that work alone and call it out.

## Testing

Use the installed Filament major version's testing APIs. Check `composer.json` and consult the matching official docs before relying on an assertion or helper:

- [Testing resources](https://filamentphp.com/docs/5.x/testing/testing-resources)
- [Testing schemas](https://filamentphp.com/docs/5.x/testing/testing-schemas)
- [Testing tables](https://filamentphp.com/docs/5.x/testing/testing-tables)
- [Testing actions](https://filamentphp.com/docs/5.x/testing/testing-actions)

This project uses PHPUnit and `Livewire::test(...)`. Follow the surrounding tests rather than introducing Pest syntax or a Pest plugin.

- Authenticate as a user authorized for the panel. Set the current Filament panel and tenant when the page requires them.
- Test the application's contract, not Filament internals. Prefer assertions for the Filament surface being tested: table assertions for columns and records, form assertions for fields and validation, schema assertions for infolist entries and layout components, and action assertions for actions.
- Use component keys, not display labels, for schema assertions. Resource view pages use the `infolist` schema; pass that name explicitly when needed, for example `assertSchemaComponentDoesNotExist('id', 'infolist')`.
- For visible copy, use `assertSeeText()` or `assertDontSeeText()` with distinctive text. Avoid broad raw-HTML checks such as `assertDontSee('ID')`, which can match markup or generated identifiers that aren't visible to the user.
- For writes, assert the relevant persisted state and observable side effects as well as the Livewire result. Edit pages use `['record' => $record->getKey()]` and `->call('save')`; assert redirects only when the page configures one.

### Table test

```php
use Livewire\Livewire;

Livewire::test(ListUsers::class)
    ->assertCanSeeTableRecords($users)
    ->searchTable($users->first()->name)
    ->assertCanSeeTableRecords($users->take(1))
    ->assertCanNotSeeTableRecords($users->skip(1));
```

### Create resource test

```php
Livewire::test(CreateUser::class)
    ->fillForm([
        'name' => 'Test',
        'email' => 'test@example.com',
    ])
    ->call('create')
    ->assertNotified()
    ->assertHasNoFormErrors();

$this->assertDatabaseHas('users', [
    'name' => 'Test',
    'email' => 'test@example.com',
]);
```

### Edit resource test

```php
Livewire::test(EditUser::class, ['record' => $user->getKey()])
    ->fillForm(['name' => 'Updated'])
    ->call('save')
    ->assertNotified()
    ->assertHasNoFormErrors();

$this->assertDatabaseHas('users', [
    'id' => $user->getKey(),
    'name' => 'Updated',
]);
```

### Testing validation

```php
Livewire::test(CreateUser::class)
    ->fillForm([
        'name' => null,
        'email' => 'invalid-email',
    ])
    ->call('create')
    ->assertHasFormErrors([
        'name' => 'required',
        'email' => 'email',
    ])
    ->assertNotNotified();
```

Use `->callAction(DeleteAction::class)` for page actions, or `->callAction(TestAction::make('name')->table($record))` for table actions:

### Calling actions

```php
use Filament\Actions\Testing\TestAction;

Livewire::test(ListUsers::class)
    ->callAction(TestAction::make('promote')->table($user), [
        'role' => 'admin',
    ])
    ->assertNotified();
```

### Testing schema components

Use schema assertions to check that a form field or infolist entry exists, is absent, or is configured as intended. For example:

```php
Livewire::test(ViewUser::class, ['record' => $user->getKey()])
    ->assertSchemaComponentDoesNotExist('id', 'infolist');
```

Use `assertFormFieldExists()` / `assertFormFieldDoesNotExist()` for form fields, and `assertSchemaComponentExists()` / `assertSchemaComponentDoesNotExist()` for other schema components. For table columns, use table assertions such as `assertTableColumnDoesNotExist()` instead of checking rendered markup.

### Testing wizards

Drive wizard steps with `->goToNextWizardStep()` and `->goToPreviousWizardStep()`, and set state with `->fillForm()`. `fillForm()` disables state-update hooks, so it does not run `->afterStateUpdated()` callbacks; use `->set('data.field', $value)` when a test depends on a hook (for example one field clearing another).

For a wizard in an action modal, call `->mountFormComponentAction()` or `->mountAction()` and assert with `assertMountedActionModalSee()`. Real keypresses cannot be tested, so assert the rendered step handler instead, for example `assertMountedActionModalSeeHtml('isLastStep() ? $wire.callMountedAction() : requestNextStep()')`.

## Correct namespaces

- Form fields (`TextInput`, `Select`, `Repeater`, etc.): `Filament\Forms\Components\`
- Infolist entries (`TextEntry`, `IconEntry`, etc.): `Filament\Infolists\Components\`
- Layout components (`Grid`, `Section`, `Fieldset`, `Tabs`, `Wizard`, etc.): `Filament\Schemas\Components\`
- Schema utilities (`Get`, `Set`, etc.): `Filament\Schemas\Components\Utilities\`
- Table columns (`TextColumn`, `IconColumn`, etc.): `Filament\Tables\Columns\`
- Table filters (`SelectFilter`, `Filter`, etc.): `Filament\Tables\Filters\`
- Actions (`DeleteAction`, `CreateAction`, etc.): `Filament\Actions\`. Never use `Filament\Tables\Actions\`, `Filament\Forms\Actions\`, or any other sub-namespace for actions.
- Icons: prefer `Filament\Support\Icons\Heroicon` (e.g., `Heroicon::PencilSquare`) whenever a suitable glyph exists; use Lucide (`lucide-{name}` from `mallardduck/blade-lucide-icons`) only when Heroicons has no suitable glyph. Do not add further icon packages without approval.

## Common mistakes

- **Never assume public file visibility.** File visibility is `private` by default. Always use `->visibility('public')` when public access is needed.
- **Never assume full-width layout.** `Grid`, `Section`, `Fieldset`, and `Repeater` do not span all columns by default.
- **Use `Select::make('author_id')->relationship('author', 'name')` for `BelongsTo` fields.** `BelongsToSelect` does not exist; use `Select::relationship()`.
- **`Repeater` uses `->schema()`, not `->fields()`.**
- **Never nest a `Wizard` inside an action or create-option modal schema.** Use `->steps()` on the action, otherwise Enter submits the modal from the first step. See "Wizard in an action modal".
- **Never add `->dehydrated(false)` to fields that need to be saved.** It strips the value from form state before `->action()` or the save handler runs. Only use it for helper/UI-only fields.
- **Use correct property types when overriding `Page`, `Resource`, and `Widget` properties.** These properties have union types or modifiers that must be preserved:
  - `$navigationIcon`: `protected static string | BackedEnum | null` (not `?string`)
  - `$navigationGroup`: `protected static string | UnitEnum | null` (not `?string`)
  - `$view`: `protected string` (not `protected static string`) on `Page` and `Widget` classes

## Project conventions

These rules are specific to this application and take precedence over the general guidance above.

### Filament actions on Livewire components

On Livewire components that use `InteractsWithActions`, Filament resolves mounted actions by method name after each request. `Action::make('assign')` must be returned from `assignAction()` (or a method literally named `assign`). Nested actions in an `ActionGroup` follow the same rule. A mismatch (for example `Action::make('assignTask')` on `assignAction()`) renders the trigger but clicks do nothing. Prefer `BookingTasks` / `TaskAssigneePanel` as the naming pattern, and cover new panel actions with `callAction` / `mountAction` tests.

### Application Palette

Use `App\Support\Palette` for semantic colors in Filament components and status enums instead of hard-coded Filament color names or `Color` constants:

- `Palette::positive()` for affirmative or confirmed states (green).
- `Palette::destructive()` for negative, cancellation, or removal states (red).
- `Palette::uncertain()` for tentative or undecided states (amber).
- `Palette::neutral()` for present but undecided or informational states (gray).
- `Palette::manager()` for team-manager identity (sky).

Use the palette method that matches the meaning of the UI, not merely its appearance. If a reusable semantic color is needed and none fits, extend `Palette` with a clearly named method rather than adding a one-off color. The panel's primary color is configured separately.

### Filament icons

Prefer icons in this order:

1. **Heroicon** (`Filament\Support\Icons\Heroicon`) whenever a suitable glyph exists. Use outlined vs solid the way neighbouring Filament code already does.
2. **Lucide** (`mallardduck/blade-lucide-icons`, Blade name `lucide-{name}`) only when Heroicons has no suitable glyph. Pass that string to `->icon()` / `HasIcon::getIcon()`.
3. Do not add further icon packages without approval. Do not migrate existing Heroicons to Lucide, and do not replace Filament chrome icons.

### Filament UI Conventions

- **Navigation within a group:** keep items alphabetical by navigation label. When adding or renaming an item, renumber that group's `navigationSort` values densely from 1 so the order stays alphabetical (e.g. Teams **Setup**: Activities, Equipment sets, Venues). Nested items under a parent (e.g. Debriefs under Bookings) stay with their parent and do not reshuffle siblings in the parent group. Ungrouped items such as dashboards keep their existing negative sorts outside this rule. Ungrouped Teams top nav: **Overview** (team dashboard), then **Manager** (managers only), then cross-panel **Home**. Teams **Manage** is alphabetical (Keys, Members, Reports). Teams group order is feature-gated **Merchandise** (Shop flag; alphabetical within: Issued, Items, later Orders/Shop), then **Manage**, then **Setup**, then **Admin**.
- When an enum is shown in Filament, implement `HasLabel`; add `HasColor` and `HasIcon` when they help distinguish values. Return translated labels, semantic colors from `App\Support\Palette`, and icons following the Filament icons hierarchy. Apply this when the enum is in scope rather than restyling unrelated enums. `BookingStatus` is the pattern: confirmed is green with a check circle, tentative is yellow with a question-mark circle, and cancelled is red with an x circle. Accreditation, membership role, attendee status, and the permit, qualification, and task enums from [climbing-team pull 303](https://github.com/foxcoverts/climbing-team/pull/303) are the reference.
- **Form select options:** for backed enums with meaningful icons, use `App\Filament\Support\Forms\EnumSelect` as in `EnumSelect::make('weather')->options(WeatherCondition::class)`. Pass the enum class directly, not a closure or a second mapping. `HasLabel`, `HasIcon` and optional `HasColor` provide the text, icon and semantic icon colour in both the dropdown and selected value. Never rely on colour or icons alone. Keep plain selects where icons add nothing. Enum options load with the form; enabling label search on icon options uses Livewire so searches match text, not SVG markup.
- **Team colour:** use `App\Filament\Support\Forms\BrandColorSelect`. Options show the rounded ui-avatars swatch and colour name; search matches the colour name, not the image markup.
- **Table filters:** use `App\Filament\Support\Tables\EnumSelectFilter::make('status')->options(BookingStatus::class)` for the same enums. Use `onlyCases([...])` to limit the choices. Keep pills in Filament’s **Active filters** row: one removable indicator per filter, with individually coloured icons for multiple selections.
- **Person table filters:** use `App\Filament\Support\Tables\PersonFilter` for relationship filters that pick a person. Options reuse `PersonSelect` avatar + name labels; the active-filter pill shows the person’s name.
- **Team pickers:** use `App\Filament\Support\Forms\TeamSelect` and `App\Filament\Support\Tables\TeamFilter`. Options show a rounded team mark and name; search matches the team name, not the image markup. The active-filter pill shows the team name. Static `id => name` options still render the mark.
- **Team identity:** Filament tables, infolists, and news team links use `TeamColumn` / `TeamEntry` (rounded mark + name) rather than brand-colour badges. Member bookings and tasks lists use `TeamColumn` with `->heading(false)` so the mark stands alone and the team name is the tooltip. A person who belongs to several teams uses `TeamStackedColumn`. Widget and `/m` chip rows stay chips.
- **Grouped enum options:** both components accept `->groupedOptions(['__empty' => __('None'), __('Team') => MembershipRole::class, __('System') => AccountRole::class])` (Admin Users → Roles). Keep backing values and standalone option keys unique across groups. Grouped fields submit scalar values, not enum cases.
- Use **Remove**, **Remove selected**, and **Removed** in user-facing actions that take related records off a parent. Keep Filament's detach/dissociate action types and existing localized wording overrides; do not restore relationship jargon in labels, modal copy, or notifications.
- **Forms and infolists:** on resource pages, multi-section layouts, and other bare form surfaces, every field lives in a `Section` with `->icon(…)->columns(1)->columnSpanFull()`. Do not leave fields on Filament’s default multi-column schema. **More than one root section is allowed** when the groups are distinct; do not collapse everything into a single wrap. Pattern: Member (one section), User (**User** and **Access** as siblings), and the booking **form and infolist** (`BookingResource`; the member booking view uses the same infolist section). Booking sections also set `iconColor` from the status enum. **Short or simple action modals** skip the section chrome when a section would only wrap the whole form without adding useful grouping, and put the icon on the modal header via `->modalIcon(…)` instead — equipment set create/edit group and set modals are the pattern. Keep sections when the modal has distinct groups that benefit from them.
- **Repeaters / grouped fields:** stack inner fields unless a true side-by-side pair is required. The booking form’s fused start/end schedule groups are the example of that exception; Keys and Locks have no such pair.
- **Empty values:** prefer hiding blank infolist entries over `->placeholder('-')`. Use `->hidden(...)` or `->visible(...)` with a positive statement of intent in the closure (e.g. `->hidden(fn (Venue $record): bool => empty($record->location->addressArray()))`), not a negated condition on the other helper.
- **`hidden` / `visible`:** pick the helper whose closure reads as an affirmative reason — hide when empty, show when the user may edit, and so on. Avoid `->visible(fn (…) => ! …)` / `->hidden(fn (…) => ! …)` when the other helper would state the same rule positively.
- **Selects that mix a special destination with people:** keep the special option visually separate (ungrouped or its own group) and wrap the people in an optgroup, as Pass does for cupboard vs Members.
- **Dashboard widget meta:** item rows on member/team dashboard widgets use **chips only** for due time, priority, team, venue, and similar meta. Do not mix Filament badges into that chip row. Colour a chip with `get_color_css_variables(...)` and the palette/`HasColor` colour when it needs semantic colour (priority, team brand). Filament badges stay on tables, forms, infolists, and section chrome — not in widget chip rows.
- **`recordTitleAttribute`:** prefer `protected static ?string $recordTitleAttribute` on the resource. Filament’s `configureTable()` already applies it, so do not repeat the same attribute on `table()` / `*Table::configure`. Relation managers keep their own title-attribute wiring. When already editing a resource table that restates the resource attribute, drop the redundant table call — do not open files only to strip these.
- **Shared schemas:** when splitting or editing resource form / infolist / table classes, check whether another panel already has the same schema. If the fields and layout match (or should), prefer one shared class under a neutral namespace such as `App\Filament\Venues` (`VenueLocationSchema`, `VenueInfolist`) over parallel panel copies. Keep panel-only differences in the resource or a thin wrapper; do not share when behaviour meaningfully diverges.
- **Shared resource tables:** when Admin and Teams (or other panels) would otherwise duplicate the same columns and row shape, prefer one shared table class and keep panel-specific filters, record actions, and toolbar actions on each resource’s `table()` (compose after `SomeTable::configure($table)`). Do not force a share when the columns or row behaviour already diverge — separate `*Table` classes are fine then (Venues is the example).
- **Boy scout:** when already working in an area, bring nearby code up to the standards that apply there; do not open unrelated files only to clean them. Known cases: Filament forms/infolists already being changed → this layout; resource tables already being changed → drop a redundant `->recordTitleAttribute(...)` that matches the resource; test files already being changed → drop discarded-copy `assertDontSee` scaffolding (see Testing) and replace deprecated Filament test helpers (e.g. `*InfolistAction*` / `*TableAction*` → `TestAction::make(...)`) flagged by IDE diagnostics.
- **Setup catalog tables:** put model `description` / `notes` on the primary name/title column via `->description(...)`, not as a sibling column. Documents and Tasks are the reference; Admin Activities and Venues follow the same pattern. Keep operational notes (e.g. Logbook) as their own column when they are the row’s content, not setup metadata.
- **Textarea submit shortcut:** when a Filament action modal (or similar panel form) includes a `Textarea` where submitting from the keyboard is useful, wire `App\Filament\Support\SubmitsOnModEnter::attributes()` via `extraAlpineAttributes` so Cmd/Ctrl+Enter submits the enclosing form while plain Enter keeps newlines. Prefer that helper over one-off Alpine. Do not use it where Enter already means send (booking comments use Enter / Shift+Enter).

### Public form pages

Pages that use `layouts.filament-form` (mail-preference links from email and similar token or signed-out forms) are not Filament panel schemas. That layout loads CDN Tailwind without `@tailwindcss/forms`, so a class like `border-slate-300` with no `border` or padding renders as a naked native control. Invitation create-account uses Filament `SimplePage` with `ContactFields` like profile and annual confirm.

Style those controls with the shared Blade components, not ad-hoc input classes:

- `x-form.input` for text, email, and password fields (`rounded border`, `px-3 py-2`)
- `x-form.select` for selects (`appearance-none`, `pl-3 pr-10`, chevron)

Labels are `block text-sm font-medium`. Helper copy is `text-sm` or `text-xs font-normal` and does not replace a visible field border. When adding a public form on this layout, reuse the components. Do not invent a third set of input classes. Filament panel pages keep using Filament fields.
