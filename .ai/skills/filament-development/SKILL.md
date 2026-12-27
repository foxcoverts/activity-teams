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
- Project conventions take precedence over the general guidance below.

## How to apply

1. Check nearby Filament resources, pages, widgets, forms, tables, actions, and tests. Follow an established pattern unless it conflicts with current docs or project rules.
2. Read every mapped reference file before editing. Skip unrelated files.
3. Verify version-sensitive Filament APIs with `search-docs`, or the installed-version docs when that tool is unavailable.
4. Cover new panel actions and changed behaviour with the project's PHPUnit / `Livewire::test(...)` style.

## Reference index

| When | Read |
| --- | --- |
| Forms, layout, tables, filters, actions, or wizards | [`references/patterns.md`](references/patterns.md) |
| Filament tests, Livewire assertions, or wizard tests | [`references/testing.md`](references/testing.md) |
| Palette, icons, enums, nav, sections, shared schemas, widgets, or public forms | [`references/conventions.md`](references/conventions.md) |

## Artisan

- Before creating a Filament resource, page, relation manager, widget, or other generated component, check the installed Filament version in `composer.json`, discover the available `make:filament-*` commands with `php artisan list`, and inspect the chosen command's `--help`.
- Run the most specific suitable generator with the required options and `--no-interaction`. Follow the repository's Laravel/Sail command-context instructions in `AGENTS.md` (`php artisan` inside the app container; `vendor/bin/sail artisan` outside it).
- Treat generated files as the version-matched scaffold, not as finished application code. Read every generated file, preserve the current Filament API and lifecycle, then adapt it to this app's explicit architecture, authorization, UX, naming, and testing conventions. Do not replace the generator's scaffold by copying a nearby resource wholesale, especially when that example conflicts with current docs or project rules.
- If no suitable generator exists, or its output cannot sensibly serve the requested component, create the files manually using the installed-version docs and the closest relevant project patterns. Keep the implementation focused and explain any necessary deviation.

## Boy scout rule

When modifying an existing Filament resource, page, widget, form, infolist, table, or action, bring the surface being changed into line with the applicable project conventions in `AGENTS.md` and [`references/conventions.md`](references/conventions.md) where it is safe and reasonably within scope. For example, when a form or infolist is already being changed, apply the required section layout; use the semantic palette and icon guidance for components in scope.

Keep this cleanup bounded to the component or screen being touched. Do not restyle unrelated resources or expand a focused change into a broad UI redesign. If conformity would require unrelated behavior changes or substantial scope, leave that work alone and call it out.

## Always apply

- Use static `make()` methods. Closures may supply dynamic values. Read [`references/patterns.md`](references/patterns.md) for field, layout, table, and action examples, including wizards.
- Never nest a `Wizard` inside an action or create-option modal schema. Use `->steps()` on the action.
- Use `App\Support\Palette` for semantic colours. Prefer Heroicon, then Lucide.
- Livewire actions that use `InteractsWithActions` must match method names: `Action::make('assign')` comes from `assignAction()`.
- Filament tests use PHPUnit and `Livewire::test(...)`. Read [`references/testing.md`](references/testing.md) before writing or changing them.
- Read [`references/conventions.md`](references/conventions.md) before changing user-facing Filament UI, enums, navigation, shared schemas, widgets, or public forms on `layouts.filament-form`.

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
- **Never nest a `Wizard` inside an action or create-option modal schema.** Use `->steps()` on the action, otherwise Enter submits the modal from the first step. See "Wizard in an action modal" in [`references/patterns.md`](references/patterns.md).
- **Never add `->dehydrated(false)` to fields that need to be saved.** It strips the value from form state before `->action()` or the save handler runs. Only use it for helper/UI-only fields.
- **Use correct property types when overriding `Page`, `Resource`, and `Widget` properties.** These properties have union types or modifiers that must be preserved:
  - `$navigationIcon`: `protected static string | BackedEnum | null` (not `?string`)
  - `$navigationGroup`: `protected static string | UnitEnum | null` (not `?string`)
  - `$view`: `protected string` (not `protected static string`) on `Page` and `Widget` classes
