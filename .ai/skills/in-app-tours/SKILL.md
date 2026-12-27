---
name: in-app-tours
description:
  Creates and changes in-app tours (App\Tours, TourStep, TourEnsure,
  resources/js/tours.ts) and their Help listing. Use when adding a tour,
  changing tour steps, targets, availability or handoffs, or when a UI change
  moves elements an existing tour points at.
---

# In-app tours

## When to add a tour

When shipping or substantially changing a member- or manager-facing feature, consider an in-app tour (or an update to an existing one). Prefer a tour over a news how-to for evergreen “how this works” guidance. Defer only when the UI is still too unsettled, or the product owner decides Help copy alone is enough for now.

## Creating a tour

- Create new tours with `vendor/bin/sail artisan make:tour {Name}` (or `php artisan make:tour` inside Sail). Choose the audience role from the documented glossary (User, Oversight, System admin, Member, Manager, Attendee, Lead instructor, Assignee) via the interactive select or `--role=`. That places the class under `App\Tours\{Role}\` with a matching KEY prefix (e.g. `manager.create-booking`, `system-admin.…`).
- Do **not** organise tours by Filament panel (`Member`/`Teams` as panel folders).
- **Parent** has no tour audience yet.
- Capability badges (key holder) and outside contacts (treasurer) do not get tour folders — nest under the nearest role (`Member` for pass-key; merch shop under Member, merch ops under Manager when those land).
- Fill in the stub and register the class in `App\Tours\RegisteredTours::all()` for Member/Teams Help, or the Admin panel plugin list when the tour is Admin-only. `ToursPlugin` merges into the registry rather than replacing.
- Do **not** copy or invent structure from existing tour classes — they may lag the stub; the generator is the source of truth.
- Persist completions by the tour’s stable string `KEY`, never `::class`.

## Search keywords

Implement `keywords()` with a few search-only synonyms (nav labels, RSVP-style terms, domain slang) so global Help search can find the tour when the `label()` alone would miss. Never render keywords in the UI, and do not index step titles or descriptions. Merchandise tours should get keywords when they land.

## Targets

- Prefer `data-tour` targets via `TourTarget::attributes()`. In Blade, merge with `new ComponentAttributeBag(TourTarget::attributes(…))` — bare `@attributes(…)` on a plain HTML tag does not apply.
- CSS selectors are allowed when the target is Filament chrome you do not own.
- Use `skipIfMissing()` for targets that are often absent (e.g. empty task panels).
- Dashboard widgets and relation managers stay Livewire-lazy for normal browsing — do not set `$isLazyLoaded = false` only for tours. `resources/js/tours.ts` eager-loads pending lazy placeholders before `skipIfMissing` decisions so below-the-fold targets can appear.

## Step interaction

- Use `TourStep` flags for interaction (`allowPageInteraction()`, `advanceOn()`, `ensure(TourEnsure::…)`, optional `page(Page::class)` for multi-page handoffs) and `overlayClickBehavior()` on the tour (default `TourOverlayClickBehavior::None`).
- An `ensure` must not `.click()` the current step’s `advanceOn` target (open menus via Livewire/`mousedown` on a non-advance control). The runner also skips a duplicate `moveNext` if the step already advanced.
- Tour Livewire/Alpine calls are typed in `resources/js/livewire.d.ts`. Extend that file when the runner needs another injected global; do not add the Alpine runtime package.
- Link soft-stops that navigate (`a[href]`) rely on the runner’s capture handoff — do not expect Driver `advanceOn` alone to survive a same-page reload.

## Soft Filament confirmation modals

Pass, Give, Invite, Add, Edit attendance, and similar explore-without-committing dialogs:

- Do not leave the highlight on the trigger after the dialog opens. Use a trigger step with `advanceOn('click')`, then `TourStep::softModal(TourEnsure::…ModalOpen, …)` so the runner targets the open window, re-drives after ensure/Previous, and advances when the dialog closes (cancel or confirm).
- Add the `TourEnsure` constant and a matching `ensure*` handler in `resources/js/tours.ts` (open without `.click()` on the current `advanceOn` target).
- Follow with `ensure(TourEnsure::ModalClosed)` on the next step when Previous must not leave a stale dialog.
- Soft-modal steps are skipIfMissing: the runner pre-skips when the dialog is not open (e.g. after a skipped trigger) so Next does not wait on ensure timeouts.
- Prefer `isAvailable()` when the walkthrough needs that trigger UI.
- Keep multi-step walkthroughs inside one dialog (debrief, lead person) on field targets instead.

## Pages and handoffs

- Put the Help “Open page” destination first in `pages()`.
- An empty `pages()` means the tour matches every Filament page (header-chrome walkthroughs such as the notification bell — leave step `page()` unset so Start does not hand off).
- Off-page Start hands off via `entryPages()` when that differs, otherwise `pages()[0]`. Then per-step `page()` continues the walkthrough.
- Parallel starts (Member vs Teams panel lists) declare `entryPages()` so a handoff skips the sibling list.
- Multi-page progress lives in `sessionStorage`: planned handoffs resume silently; wandering back keeps the Help shortcut lit and offers Resume beside Start/Replay (not a third Restart button).

## Offering and availability

- Implement `isOffered()` when a tour is role-gated (e.g. manager setup — hide from Help when the user manages no teams; system-admin / oversight tours similarly).
- Implement `isAvailable()` when a tour needs live UI (outstanding invites, etc.). Unavailable tours stay out of unplayed, auto-start, and the Help badge.
- When `isAvailable()` can be false, implement `unavailableHint()` with short British member/manager copy that says what the tour needs (e.g. “This tour needs another person on the booking.”) — not jargon about pages, rosters, or gating. Default Help text is “Not available on this page”.
- Add `recoveryUrl()` / `recoveryLabel()` when there is a useful destination (Open booking, Open Feeds). Help shows that link beside the disabled Start/Replay.
