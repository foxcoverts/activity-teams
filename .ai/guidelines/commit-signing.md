## Commit signing

Prefer signing each commit when it is created. Temporary unsigned commits are allowed on local feature branches when signing is unavailable or a run will be unattended. Make that choice explicit, record the starting commit, and tell the product owner what remains unsigned. Do not disable signing in Git configuration or bypass hooks.

Before opening or updating a PR (including pushing to an existing PR), re-sign any temporary commits and verify **every** commit in the PR range against the latest base, normally `origin/main..HEAD`. Stop if any signature is missing or cannot be verified. Re-signing changes commit IDs: keep temporary commits local and ask before rewriting shared history.
