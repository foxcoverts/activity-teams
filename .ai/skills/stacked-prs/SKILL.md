---
name: stacked-prs
description:
  Splitting work into a stack of dependent pull requests with git branches,
  gh pr create --base and the gh stack extension, then merging the stack in one
  go. Use before splitting work into a chain of PRs that build on each other, or
  related PRs that should deploy together.
---

# Stacked PRs

A stack is a chain of PRs where each one targets the branch below it. Each PR stays small enough to review on its own, while the whole chain lands in one atomic merge. Stack 204 ([#202](https://github.com/foxcoverts/activity-teams/pull/202) to [#218](https://github.com/foxcoverts/activity-teams/pull/218)) is the worked example.

## When to stack

A merge to `main` deploys, so one stack merge means one deploy instead of one per PR. That matters most when the PRs change little at runtime, such as code quality, tooling or docs: stack 204's 17 PRs would otherwise have been 17 deploys that effectively did nothing.

- Stack a chain of PRs where each builds on the one below, or related PRs that should deploy together.
- Don't stack unrelated work that should ship on its own.

## Branches

- Create each branch from the one below with plain `git switch -c <branch>`. The bottom branch comes from `main` (or from an existing PR's branch that becomes the bottom of the stack).
- Push with `git push -u origin <branch>`.
- `gh` and pushes need the unsandboxed shell (`required_permissions: ["all"]`), as does 1Password signing.

## Opening each PR

1. `gh pr create --base <branch below> --head <branch> --assignee sparksp --label …`, following the pull-request rule for assignee and labels. The bottom PR's base is `main`.
2. Start the body with "Stacked on <URL of the PR below>." (not for the bottom PR).
3. Link it into the stack on GitHub:
   - New stack: `gh stack link <PR> <PR> …` with the first PRs, bottom first. Read the stack number from the URL it prints.
   - Existing stack: `gh stack link <stack number> <PR number>` adds the PR to the top. It is safe to rerun: existing members are skipped and nothing is removed.

Prefer this over local `gh stack init`, `add` and `submit`: `submit`'s editor needs an interactive terminal, and `--auto` gives generated titles.

## Before each push

- Sign off in the same order as any PR: Rector, Pint, PHPStan, then the full suite.
- Every commit in `origin/main..HEAD` must be signed. Re-sign temporary unsigned commits first under the commit-signing rules; `bash scripts/rector-step.sh --resign` does this for runs it recorded, and `bash scripts/rector-step.sh --check-signatures` verifies the range.

## Review changes to a lower PR

Commit on that branch, then rebase each branch above it in order (`git rebase <branch below>`), and push each one. These are force-pushes (`--force-with-lease`) of shared branches, so ask the product owner first.

## Merging

1. Check every PR in the stack is open, green and mergeable, with `gh pr checks <PR>` or `gh pr view <PR> --json state,mergeable,statusCheckRollup`.
2. The product owner runs one of:
   - `gh stack merge <stack number>` to merge everything.
   - `gh stack merge <PR number>` to merge from the bottom up to that PR, when only the lower part is ready.
3. Use the **merge commit** method, which is what `main` uses. Squashing folds each PR's commits together.

The merge is all or nothing and does not bypass branch protection. On a long or wide stack, suggest merging the lower part early to reduce conflicts as `main` moves.

## Commands

`gh stack view` shows a stack, and `gh stack --help` lists the rest. The extension is `github/gh-stack`.
