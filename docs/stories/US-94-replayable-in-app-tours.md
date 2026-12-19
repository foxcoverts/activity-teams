---
id: US-94
title: "Replayable in-app tours"
status: partial
area: communications
scope: extra
---

## Story

As a member, I want interactive how-to tours in the app that I can replay, so that evergreen “how the site works” guidance does not have to live as news posts.

## Acceptance criteria

- Tours are code-defined in git (PHP classes with a stable string `key`, `rank`, `label`, optional search-only `keywords`, page match, steps, and `autoStart`), registered explicitly per Filament panel — not authored only in the database.
- Completions are stored per user and tour key (complete or dismiss/skip). Raw PHP class names are not stored as keys.
- On first visit to a matching page, an eligible tour may auto-start when the tour allows it and the member has not turned off global auto-start.
- Only one tour overlay mounts at a time; when several match a page, `rank()` (lower first, then `key`) decides order.
- A shared Help modal lists: unplayed tours on this page (Start / Dismiss), previously played or skipped on this page (Replay), then other tours for the panel. A toggle “Automatically start tours” lives in that modal (not Notification settings).
- User-menu Help always opens that modal. A header Help shortcut appears only while the current page has unplayed matching tours (same modal).
- Replay clears the completion for that tour and remounts from the first step.
- The first member dashboard tour teaches the auto-start preference.
- `php artisan make:tour` scaffolds new tours; agents and developers prefer that generator over copying existing tours.
- News stays for announcements and time-bound notices; how-tos belong in tours.
- New or substantially changed member- and manager-facing features should consider a tour (or an update to an existing one); defer only when the UI is still unsettled or Help copy alone is enough for now.
- When a listed tour cannot run (`isAvailable` false), Help shows a short member-friendly reason (`unavailableHint`) instead of a vague “not available” line, and may offer a recovery link (`recoveryUrl` / `recoveryLabel`) to a place where the tour can run.
- Member and Teams panels share the Help catalogue via `RegisteredTours`. Tour classes live under documented role audiences (`User`, `Oversight`, `SystemAdmin`, `Member`, `Manager`, `Attendee`, `LeadInstructor`, `Assignee`), not Filament panel folders. Oversight / System admin tours may be added when needed; register them on the panels that should list them.
- Multi-page tours may hand off across pages (sessionStorage progress, silent resume on planned handoff, Help Resume when the visitor wanders back). The Help shortcut stays lit for dormant progress.
- Help is also a panel-scoped pretend resource (`/help`, `/teams/{slug}/help`, and per-tour view URLs) so global search can find offered tours by label or keywords and open a tour page (Start / unavailable hint). Everyday Help remains the modal; shareable/no-JS Help URLs are secondary. Unknown tour keys are 404; not-offered is 403.

## Progress

Partial. Runner (including multi-page handoff / Resume), Help modal, Help resource + global search (label/keywords), auto-start preference, `make:tour`, `isAvailable` gating with friendlier unavailable hints (and recovery links where a destination helps), and tours for Home, Respond, Maybe, Respond to a task, Complete a debrief (equipment step skipped when absent), Leading a session (dashboard → booking guest list / person modal / keys), Inbox, booking view, create booking, invite people to a booking, add or edit attendance (Help-only managers; needs another attendee; Help hint + Open booking when this roster is only you), pass key, invite team members, activities, equipment sets (+ organise when ≥2 groups and ≥3 sets), venues, Shop-gated merchandise (Member shop/basket; Manager catalogue, order review, backorders, goods-in, picking, stock — ranks 81–87; hidden when Shop is off; keywords for Help search; auto-start when available), and calendar feeds (Feeds page / Help only) are in place.
