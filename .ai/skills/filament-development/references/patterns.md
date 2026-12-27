# Filament patterns

Always use static `make()` methods to initialize components. Most configuration methods accept a `Closure` for dynamic values.

Use `Get $get` to read other form field values for conditional logic:

## Conditional form field visibility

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

## Reactive field update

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

## `Section` and `Grid` layout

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

## `Repeater` for `HasMany`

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

## Computed table column value

```php
use Filament\Tables\Columns\TextColumn;

TextColumn::make('full_name')
    ->state(fn (User $record): string => "{$record->first_name} {$record->last_name}"),
```

Use `SelectFilter` for enum or relationship filters, and `Filter` with a `->query()` closure for custom logic:

## Table filters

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

## Action with modal form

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

## Wizard in an action modal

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
