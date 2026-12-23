# Deploy setup (product owner)

Do these after the workflow files land. Order matters where noted.

Production URL: **https://climbfoxcoverts.co.uk/**

Related files: [`.github/workflows/test.yml`](../.github/workflows/test.yml), [`.github/workflows/deploy.yml`](../.github/workflows/deploy.yml), [`.deploy/post.sh`](../.deploy/post.sh), [legacy import runbook](legacy-import-runbook.md).

## A. Repo workflow (do first)

1. Require pull requests to merge into `main` (branch protection).
2. Require the **Test** check to pass before merge.
3. Develop on branches / PRs only — do not push feature work straight to `main`.

## B. GitHub Actions access

1. Ensure Actions are enabled for `foxcoverts/activity-teams`.
2. Ensure the workflow can read repository / environment secrets (org policy allows the actions we use: `shivammathur/setup-php`, `easingthemes/ssh-deploy`, `appleboy/ssh-action`, `iamsauravsharma/create-dotenv`, etc.).

## C. GitHub Environment `production`

1. Create environment **`production`** with URL `https://climbfoxcoverts.co.uk/`.
2. Optional but useful: add required reviewers on that environment for an extra approval step on deploy.
3. Keep deploys blocked until cutover (see kill-switch below).

## D. Kill-switch (repository variable)

Set repository variable **`DEPLOY_ENABLED`** to `false` (or leave unset). The deploy job’s `if` condition reads this **repository** variable (environment-scoped vars are not reliable for job-level gates).

- `true` — allow deployment on push to `main` and `workflow_dispatch`
- unset / anything else — Test still runs; Deploy is skipped

## E. Secrets

### Repository secrets (required for Test on every PR)

Same Satis login Composer prompts for locally against `https://satis.ralphjsmit.com` (ralphjsmit account email + password). Workflows run:

`composer config http-basic.satis.ralphjsmit.com "$USERNAME" "$PASSWORD"`

before `composer install` ([ralphjsmit’s GitHub Actions notes](https://ralphjsmit.com/github-actions-private-composer)).

| Secret | Purpose |
|--------|---------|
| `RALPHJSMIT_COMPOSER_USERNAME` | Satis username (usually your email) |
| `RALPHJSMIT_COMPOSER_PASSWORD` | Satis password |

Keep these as **repository** secrets so both the Test workflow and the deploy job can read them.

### Secrets on `production` (preferred for deploy)

| Secret | Purpose |
|--------|---------|
| `APP_KEY` | Laravel app key written into deployed `.env` |
| `DB_PASSWORD` | Activity Teams database password |
| `LEGACY_DB_PASSWORD` | Read-only (preferred) legacy climbing-team DB password |
| `SSH_PRIVATE_KEY` | Deploy key; public half in IONOS `authorized_keys` |
| `MAIL_PASSWORD` | SMTP / mail auth password if used |
| `MAIL_WEBHOOK_SECRET` | ForwardEmail **Webhook Signature Payload Verification Key** (My Account → Domains → Settings). Used to verify `X-Webhook-Signature` (HMAC-SHA256 of the raw body). |
| Provider API keys | Any extra mail keys you already use (e.g. SendGrid / ForwardEmail) |

## F. Variables on `production`

| Variable | Purpose |
|----------|---------|
| `SSH_HOST` | IONOS SSH host |
| `SSH_USERNAME` | SSH user |
| `SSH_PORT` | SSH port |
| `SSH_PATH` | Absolute path to the web app root on the server |
| `APP_NAME` | Display name (optional; defaults to `Activity Teams`) |
| `MOBILE_APP_NAME` / `MOBILE_APP_SHORT_NAME` | Installed phone app name and the label under its home screen icon (optional; default `Activity Teams` / `Activities`; keep the short name to about 12 characters) |
| `APP_URL` | Public site URL (optional; defaults to `https://climbfoxcoverts.co.uk`) |
| `APP_ENV` / `APP_DEBUG` | Optional overrides (default `production` / `false`) |
| `APP_MAINTENANCE_DRIVER` / `LOG_CHANNEL` / `LOG_LEVEL` | Optional overrides (default `file` / `stack` / `error`) |
| `SESSION_DRIVER` / `QUEUE_CONNECTION` / `CACHE_STORE` / `FILESYSTEM_DISK` / `BROADCAST_CONNECTION` | Optional overrides (default `database` / `database` / `database` / `local` / `log`) |
| `DB_CONNECTION` | Activity Teams DB driver (optional; defaults to `mariadb`) |
| `DB_HOST` / `DB_PORT` / `DB_NAME` / `DB_USERNAME` | Activity Teams DB |
| `LEGACY_DB_CONNECTION` | Legacy DB driver (optional; falls back to `DB_CONNECTION`, then `mariadb`) |
| `LEGACY_DB_HOST` / `LEGACY_DB_PORT` / `LEGACY_DB_DATABASE` / `LEGACY_DB_USERNAME` | Co-located legacy DB |
| `LEGACY_DOCUMENTS_PATH` | Server path to legacy upload parent (omit if unused) |
| `MAILER` / `MAIL_HOST` / `MAIL_PORT` / `MAIL_ENCRYPTION` / `MAIL_USERNAME` / `MAIL_FROM_ADDRESS` | Outbound mail as needed |
| `MAIL_FROM_NAME` | From display name (optional; falls back to `APP_NAME`, then `Activity Teams`) |
| `MAIL_INBOUND_DOMAIN` | Keep `climbfoxcoverts.co.uk` unless you change inbound later |

Store variable values **without** surrounding quotes (e.g. `Fox Coverts`, not `"Fox Coverts"`). The workflow wraps sensitive values when writing `.env`.

### ForwardEmail webhooks

Configure these ForwardEmail domain settings against production:

| Purpose | URL |
|---------|-----|
| Inbound alias webhook (canonical) | `https://climbfoxcoverts.co.uk/api/webhooks/forwardemail/mail` |
| Bounce webhook | `https://climbfoxcoverts.co.uk/api/webhooks/forwardemail/bounces` |
| Deprecated inbound alias (remove after switchover) | `https://climbfoxcoverts.co.uk/api/mail` |

Both inbound URLs use the same adapter and `MAIL_WEBHOOK_SECRET` / `X-Webhook-Signature` verification. Prefer the canonical path for new alias configuration.

### ForwardEmail inbound aliases

Only these aliases post to the site inbound webhook. Everything else on the domain (including the catch-all) does **not**. In ForwardEmail, an alias for `something@` also receives `something+…@` — you do not configure the plus form separately.

| Alias | Delivers to |
|-------|-------------|
| `booking@…` | Site webhook (also `booking+…@…` — booking calendar / replies) |
| `task@…` | Site webhook (also `task+…@…` — task assignee calendar / replies) |
| `key@…` | Site webhook (also `key+…@…` — key-pass replies) |
| `team@…` | Site webhook (also `team+…@…` — team From / Reply-To; bare `team@` is `MAIL_FROM_ADDRESS` for non-scoped mail) |
| `teams@…` | Site webhook during transition (also `teams+…@…` — legacy team Reply-Tos); may be removed once traffic stops |

**Cutover:** point `team@` at the webhook before deploying team `team+{slug}` From addresses. Set `MAIL_FROM_ADDRESS` to bare `team@…`. The old human `team@` forward is unused (only two legacy replies historically). Keep `MAIL_WEBHOOK_SECRET` aligned with the domain’s webhook signature key. When the app gains a new webhook local-part, add that bare alias in ForwardEmail before relying on replies.

### How `create-dotenv` writes `.env`

- Every `DOTENV_*` key in the workflow is written. Unset GitHub vars become **empty** `.env` lines and override Laravel `env()` defaults — so optional drivers use workflow fallbacks (`vars.X || 'mariadb'`) instead of relying on PHP defaults.
- Values are written **as-is**; the action does **not** auto-quote. The workflow wraps names, URLs, hosts, usernames, passwords, paths, and secrets with `format('"{0}"', …)` so spaces and `#` survive. Do **not** put quotes inside the GitHub variable/secret value itself, or you will get double-quoted garbage in `.env`.
- Simple enums (drivers, ports, log level, `true`/`false`) stay unquoted; they have no spaces by convention.

## G. IONOS / server (before first real deploy)

1. Set site PHP runtime to **8.5** (CLI binary `php8.5-cli` must exist for `.deploy/post.sh`).
2. Create a **blank** Activity Teams database; note host/name/user/password for the secrets/vars above.
3. Keep the legacy climbing-team database available (prefer read-only user); note `LEGACY_DB_*`.
4. Note the on-server path to legacy document uploads for `LEGACY_DOCUMENTS_PATH`.
5. Install/authorize the deploy SSH public key for `SSH_USERNAME`.
6. Confirm `SSH_PATH` is the directory that should receive the rsynced app (same model as climbing-team). On this host, **`.ssh` lives inside `SSH_PATH`** — never delete it.
7. Point `LEGACY_DOCUMENTS_PATH` at the legacy upload tree under `storage` (rsync excludes all of `storage`, so those files survive deploy).
8. Keep [`public/.htaccess`](../public/.htaccess) front-controller rule as `RewriteRule ^ /index.php [L]` (leading slash). Stock Laravel’s relative `index.php` target **500s** on this host for `/login` and other rewritten paths; `/` can still work via DirectoryIndex alone.

## H. First cutover (when ready)

1. Freeze legacy writes / put legacy into maintenance as per the [import runbook](legacy-import-runbook.md).
2. Backup the current web root (tarball) and databases.
3. Optional: empty `SSH_PATH` **except** paths deploy must preserve (see below). Full-app rsync uses `--delete`, so old climbing-team code not in the new tree is removed automatically; excluded paths are left alone. Example wipe that matches the excludes:

```bash
cd "$SSH_PATH"   # the path from the GitHub variable
find . -mindepth 1 -maxdepth 1 \
  ! -name '.ssh' \
  ! -name 'storage' \
  ! -name 'logs' \
  -exec rm -rf {} +
```

4. Set repository variable `DEPLOY_ENABLED=true`.
5. Merge to `main` (or run **Deploy to Webspace** via `workflow_dispatch`).
6. Confirm Actions: Test passes → Deployment runs → remote `.deploy/post.sh` migrates, imports once, verifies, writes `storage/app/.legacy-imported`, then `up`.
7. Spot-check login, bookings, keys, a document, calendar feeds.
8. Leave `DEPLOY_ENABLED=true` for normal ongoing deploys, or set back to `false` to pause auto-deploy.

### Rsync `--delete` excludes

Deploy removes server files that are not in the build, except:

| Path | Why |
|------|-----|
| `.ssh` | Deploy keys live under `SSH_PATH` on this host |
| `storage` | Uploads, legacy document files, `storage/app/.legacy-imported`, logs, framework runtime |
| `logs` | Host-level logs directory if present (not Laravel `storage/logs`) |

`.env` is **not** excluded: each deploy ships a fresh file from GitHub secrets/vars. The maintenance-only rsync (down file) does not use `--delete`.

## I. If something goes wrong

- **Import/verify failed:** site stays in maintenance; fix data/env; remove `storage/app/.legacy-imported` only if you need a full re-import; re-run deploy.
- **Pause deploys:** set `DEPLOY_ENABLED=false`.
- **Force re-import:** remove the marker on the server while the app is down, then re-deploy (destructive relative to already-imported data — follow the runbook).
- **`/login` (or any path except `/`) returns 500:** check `public/.htaccess` uses `RewriteRule ^ /index.php [L]`. A relative `index.php` rewrite fails on IONOS; DirectoryIndex can still make `/` look fine.
- **Missing `cache` during `optimize:clear` in deploy logs:** post-deploy migrates **before** clearing so database cache/session tables exist first. An older clear-before-migrate log line can be stale once migrate has run. Deploy requires `cache`, `sessions`, and `jobs` after migrate.
- **“Nothing to migrate” but a required table is missing:** schema drift — do **not** `migrate:fresh` on production with imported data. Delete that migration’s row from `migrations` and re-run only that file with `--path=...`, or recreate the tables to match the migration.
- **500 with nothing new in `storage/logs/laravel.log`:** `storage` is not rsynced; ensure the web SAPI can write `storage` and `bootstrap/cache` (post-deploy runs `chmod -R ug+rwX`). Also check the IONOS/PHP error log. Briefly enabling `APP_DEBUG=true` can surface the exception in the browser.
