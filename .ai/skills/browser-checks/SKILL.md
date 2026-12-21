---
name: browser-checks
description:
  Choosing and recording local logins for browser checks of the app. Use before
  signing into the local app in a browser, or when a browser check needs an
  account with particular teams, panels or roles.
---

# Local browser accounts

The gitignored file `.agent-accounts.json` lists local logins that are safe for browser checks. It is not seeded and must not be committed. A fresh database still has no users so the first person can register.

- Before signing into the local app, read that file and pick the account whose `use_for`, teams, and panels match the check. Do not inspect the database to choose a login when the file already has a suitable entry.
- Never sign in as a real person's mailbox (for example a Gmail address) unless that person listed it in the file.
- Prefer an existing account. Create a new local user for browser work only when none fits. Use an `@example.test` address, a known password, and append an entry with name, email, password, panels, teams (name, slug, role), flags, and `use_for`.
- If you change an account you created, update its entry. If a listed password fails, stop and tell the product owner; do not reset a password you did not just set.
- Feature tests keep using factories. Do not create users only to fill this file.
