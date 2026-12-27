---
name: tooling-first
description:
  Lets Pint, Rector and PHPStan do mechanical PHP work instead of hand-editing.
  Use before tidying imports or formatting, repeating an edit across files,
  fixing a batch of PHPStan findings, adding types or docblocks, or raising a
  Rector or PHPStan level (including with rector-step.sh).
---

# Tooling first

Pint, Rector and PHPStan are here so agents spend credits on judgement, not on edits a tool can make. Before making a mechanical edit by hand, check whether one of them does it.

Commands below run from outside Sail. Inside the Sail container, drop `vendor/bin/sail` (and `bin`).

## Order of work

1. Make the change that needs judgement.
2. Rector, scoped to the paths you touched, when an edit repeats. At sign-off, run the full dry run from "Static analysis and Rector".
3. `vendor/bin/sail bin pint --dirty --format agent` to settle formatting and imports, including any Rector output.
4. PHPStan, grouped by identifier.
5. Focused tests, then the full test suite.

For first-party TypeScript, run `vendor/bin/sail npm run typecheck`, then `vendor/bin/sail npm run lint`, then Vitest. Do not silence `tsc` or ESLint with suppressions or baselines without approval.

Rector can rewrite PHP, so Pint and PHPStan run after it. Each tool's output feeds the next; if a later fix changes PHP, start again from Rector rather than looping back and forth.

## Pint

Pint fixes more than whitespace. Rely on it for:

- **Imports.** Write fully qualified names in code and docblocks (`\Illuminate\Support\Collection<int, \App\Models\User>`). Pint adds the `use` statement, shortens the name, sorts imports and removes unused ones. Do not add, sort or delete imports by hand.
- **Docblock alignment**, spacing, trailing commas, operator spacing and similar style.

Run it once after a batch of edits, not after each file. Its JSON output lists the fixers it applied.

## Rector

Use Rector when the same edit applies in more than one place.

- Search the configured rules first: `vendor/bin/sail bin rector list-rules`.
- Preview one rule on the relevant paths: `vendor/bin/sail bin rector process <paths> --dry-run --only='<fully qualified rule class>'`. Review the diff, then drop `--dry-run` to apply.
- Handle exceptions and behaviour changes individually. A scoped run does not replace the full dry run at sign-off.
- Propose a custom Rector rule only when a recurring project-specific edit justifies maintaining one. Keep a new rule separate from the refactor that uses it.

### Raising a Rector level

`scripts/rector-step.sh` walks a level track one step at a time: `php`, `type-coverage`, `docblock-types`, `dead-code`, `code-quality` or `coding-style`. Run `bash scripts/rector-step.sh --help` for options. It checks each level, applies the first one with changes, runs the checks, and with `--commit` makes one signed commit per step named after the rule. When a track is finished, it switches the level call to the matching `withPreparedSets(...)` flag. It stops before applying rules listed as needing care.

- Raise one step at a time. Each step that changes code gets its own commit, named after the rule that changed it. Steps that propose no changes may be bundled into the next commit. One PR may carry several steps.
- Never raise a Rector level in the same PR as a PHPStan level change.
- `--unsigned` commits stay local. Run `--resign` before any push, then `--check-signatures`.
- Composer-based sets have no levels. `rector.php` uses plain `withComposerBased()`, which enables the set for every installed package it supports and binds each rule to the installed version. So a Composer update that adds a package or raises a major version can bring new rules. After one, run the Rector dry run. If it proposes changes, apply them with `scripts/rector-rules.sh --set=NAME`, which applies one rule per commit with the same checks and the same `--unsigned`/`--resign` flow.
- Never skip a rule that only renames or reformats. Apply it without asking. Bring only rules that can change behaviour, such as strict comparisons, to the product owner. When a rule's output needs a hand fix, such as a docblock it dropped, fix it within that step.
- When the same hand fix keeps coming back and no packaged rule covers it, write a project rule in `rector/src` (namespace `App\Rector`) with fixture tests in `rector/tests`, and add it to `withRules()`. Run its tests with `vendor/bin/sail bin phpunit -c rector/phpunit.xml`; they cannot share a run with the app suite. Emit fully qualified names and leave imports and formatting to Pint.
- When a level belongs in its own PR, end the run there with `--to=LEVEL` and start the next branch from it. If a run was split across branches afterwards, run `--resign` on the branch with the newest commits. The other branches move with it.

## PHPStan

- When a framework helper's type is wrong for a whole class of calls, fix it once with a project extension in `phpstan/src` (namespace `App\PHPStan`), registered in `phpstan/extension.neon`, with `assertType()` data tests in `phpstan/tests`. Run them with `vendor/bin/sail bin phpunit -c phpstan/phpunit.xml`. For example, `TranslationReturnTypeExtension` types `__('Saved.')` as `string`.
- For many findings, get the full list as JSON rather than reading the summary: `vendor/bin/sail bin phpstan analyse --no-progress --memory-limit=1G --error-format=json -v`, then group `.error_details` by identifier with `jq`.
- Fix shared causes at the source. A shape or generic on the method being called clears every caller at once. Use `@phpstan-type` and `@phpstan-import-type` for shapes used in more than one place.
- Measure a higher level without changing config by adding `--level=N`.

Common fixes:

| Finding | Fix |
| --- | --- |
| Accessor `Attribute` missing generics | `@return Attribute<TGet, never>` for getter-only accessors |
| Relation missing generics | `@return MorphTo<Model, $this>` (and the other relation types) |
| Scope `Builder` missing generics | `@param Builder<static> $query` |
| Factory trait | `/** @use HasFactory<XFactory> */` |
| Custom cast | `@implements CastsAttributes<TGet, TSet>` |
| Test helper returning a response | `@return TestResponse<\Symfony\Component\HttpFoundation\Response>` |
| Livewire test helper | `@return Testable<SomeComponent>` |
| Generic interface where any type will do | `SomeInterface<*>` |
| Filament form state from `$get` | `$get->array('key')` |
| JSON from a test response | `$response->collect('key')` |
| Mixed value in a test | `assertIsArray()` / `assertInstanceOf()` before use |

When a finding shows the code is wrong, not just under-typed, fix the code. Do not silence PHPStan with ignores, baselines, inline `@var`, `assert()` or casts, and do not widen a type to make an error pass.

## What stays manual

- Domain decisions and behaviour changes.
- Choosing a better shape when the types reveal awkward code. For example, a test helper returning a positional tuple becomes a keyed array.
- Reviewing every Rector diff before applying it.
