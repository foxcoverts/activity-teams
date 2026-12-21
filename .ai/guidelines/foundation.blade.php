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
