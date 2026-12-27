## Static analysis and Rector

After modifying PHP files, sign off in this order: Rector, Pint, PHPStan, then the full test suite. Rector can rewrite PHP, so Pint and PHPStan should see the code after any applied Rector changes.

After modifying first-party TypeScript, run `vendor/bin/sail npm run typecheck`, then `vendor/bin/sail npm run lint`, then Vitest. Do not add `tsc` or ESLint suppressions, `@ts-ignore`, or baselines without approval.

- Rector: `vendor/bin/sail bin rector process --dry-run --no-progress-bar --memory-limit=2G` (inside Sail: `vendor/bin/rector process --dry-run --no-progress-bar --memory-limit=2G`).
- Pint: `vendor/bin/sail bin pint --dirty --format agent` (inside Sail: `vendor/bin/pint --dirty --format agent`).
- PHPStan: `vendor/bin/sail bin phpstan analyse --no-progress --memory-limit=1G` (inside Sail: `vendor/bin/phpstan analyse --no-progress --memory-limit=1G`).

Review Rector's proposed changes before applying them. Limit writes to the affected files, then rerun the full dry run. It must report no errors or proposed changes. If Rector changes files, run Pint and PHPStan again. Do not disable rules or exclude files without approval.

Never raise a Rector level in the same PR as a PHPStan level change. Read the `tooling-first` skill before raising either level; Rector levels go one step at a time with `rector-step.sh`.

- Keep PHPStan clean at the level configured in `phpstan.neon`. Do not lower the level or add suppressions, exclusions, or baselines without approval.
- Fix the underlying issue. Prefer accurate native types, relationship generics, and PHPDoc. Do not weaken assertions or misrepresent types to satisfy PHPStan.
- If a fix would change application behaviour, establish the intended behaviour and add regression coverage where appropriate.
