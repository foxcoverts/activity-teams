# Filament testing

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

## Table test

```php
use Livewire\Livewire;

Livewire::test(ListUsers::class)
    ->assertCanSeeTableRecords($users)
    ->searchTable($users->first()->name)
    ->assertCanSeeTableRecords($users->take(1))
    ->assertCanNotSeeTableRecords($users->skip(1));
```

## Create resource test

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

## Edit resource test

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

## Testing validation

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

## Calling actions

```php
use Filament\Actions\Testing\TestAction;

Livewire::test(ListUsers::class)
    ->callAction(TestAction::make('promote')->table($user), [
        'role' => 'admin',
    ])
    ->assertNotified();
```

## Testing schema components

Use schema assertions to check that a form field or infolist entry exists, is absent, or is configured as intended. For example:

```php
Livewire::test(ViewUser::class, ['record' => $user->getKey()])
    ->assertSchemaComponentDoesNotExist('id', 'infolist');
```

Use `assertFormFieldExists()` / `assertFormFieldDoesNotExist()` for form fields, and `assertSchemaComponentExists()` / `assertSchemaComponentDoesNotExist()` for other schema components. For table columns, use table assertions such as `assertTableColumnDoesNotExist()` instead of checking rendered markup.

## Testing wizards

Drive wizard steps with `->goToNextWizardStep()` and `->goToPreviousWizardStep()`, and set state with `->fillForm()`. `fillForm()` disables state-update hooks, so it does not run `->afterStateUpdated()` callbacks; use `->set('data.field', $value)` when a test depends on a hook (for example one field clearing another).

For a wizard in an action modal, call `->mountFormComponentAction()` or `->mountAction()` and assert with `assertMountedActionModalSee()`. Real keypresses cannot be tested, so assert the rendered step handler instead, for example `assertMountedActionModalSeeHtml('isLastStep() ? $wire.callMountedAction() : requestNextStep()')`.
