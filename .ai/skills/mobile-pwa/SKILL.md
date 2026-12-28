---
name: mobile-pwa
description:
  Builds and changes the member phone client at /m (Blade + Alpine +
  resources/js/mobile, /m/data JSON, service worker and IndexedDB offline
  cache). Use when adding or changing an /m screen, a /m/data payload,
  MobileUrl mappings, offline warming or US-58 grants, mobile chips or styling,
  or when a member-facing Filament change has an /m equivalent to keep in step.
---

# Mobile PWA (`/m`)

`docs/mobile-pwa.md` holds the product decisions, roadmap, role action map and navigation end state. Read the relevant section there before adding a new screen or changing navigation. This skill holds the engineering rules and shipped patterns.

## Shape

- `/m/*` is a separate member phone client on the same origin and session as Filament. It uses Blade layouts, Vite Tailwind, Alpine and small modules in `resources/js/mobile/*`. Do not add Inertia, Vue, React, Livewire or Filament to `/m`.
- Controllers live in `App\Http\Controllers\Mobile` (JSON reads under `Mobile\Data`). Presenters and helpers live in `App\Support\Mobile`.
- Business rules, authorisation and write paths belong in domain Actions, policies and Support builders shared with Filament (`BookingGuestList`, `BookingPeople`, `BookingAttendancePolicy`). Never call Filament from `/m`, scrape panel HTML, or leave a rule only in a Filament form closure. Extracting that domain code is expected work, not scope creep.
- Reuse Filament's phone-friendly UI ideas (attendance bars, booking-row chips, `Palette` and enum colours, icons, British copy) through shared helpers and partials. Prefer stacked rows, push screens and chips over tables.
- `/m` is built for attendees and lead instructors first. Do not add a manager-only feature or detail to `/m` unless the product owner has chosen to add it; leave it on the full site. A manager still sees at least what the lead sees: follow the role order in `docs/stories/README.md`.
- Installed and in-browser `/m` have the same features. Never make installing the app a requirement for a member flow.

## Routing and links

- `App\Support\Mobile\MobileUrl` is the single equivalence map between Filament URLs and `/m` routes. It drives auto-switch redirects (`RedirectPhonesToMobile`, behind `mobile.auto_switch`), the **Open on mobile site** footer link, inbox destinations (`preferMobile()`), and markdown href rewriting. When a new `/m` screen has a Filament equivalent, add the mapping there. Never add a one-off redirect.
- Links inside `/m` target `/m` URLs. The only intended exits to Filament are View full site and explicit “Open on full site” affordances, routed through `MobileUrl::fullSite()` (`/m/full-site?to=`), which sets sticky full site.
- Rewrite stored markdown or HTML through the map: mapped internal links become `/m`, unmapped ones become explicit full-site exits.
- Icons: **Open app** (into `/m`) uses `device-phone-mobile`; **View full site** (out to Filament) uses `computer-desktop` in footer links, or `arrow-top-right-on-square` in place of a `chevron-right`. Pure `/m` destinations use neither. Every Filament exit shows the out icon.
- Tab roots (Home, Bookings, Inbox, More) are always `/m` screens, never Filament hops. Inbox is a tab only. The Inbox tab shows the unread count when it is above zero, matching the Filament header badge; opening the list does not clear it. Lead and manager powers are contextual on the booking, never a separate tab.
- Online in-app GET navigation keeps the mounted shell. `resources/js/mobile/navigate.ts` shows the top progress bar and replaces `main` with the shared Loading state, fetches the next Blade document, then swaps `header.mobile-header` and `main.mobile-main`. The tab bar stays in the document after `main` and is `position: fixed`. Copy the selected tab and the Inbox unread badge from the next document. Mark the direction with `data-mobile-nav` (`tab`, `push`, `back`) when it is known; unmarked same-origin `/m` links still swap. Filament exits, `/m/full-site`, failed fetches, non-OK responses, and redirects that leave `/m` stay full document loads so the service worker and HTTP responses remain authoritative.
- Prefetch keeps fetched HTML in page memory only, never in the service worker or storage. Links marked `data-mobile-prefetch="menu"` (the More tab and in-app More rows) are fetched when idle and kept for five minutes. Every other in-app link starts its fetch on `pointerdown`, and that response is used only by the tap that follows; a scroll gesture drops it. A GET with side effects (such as opening an inbox notice, which marks it read) must carry `data-mobile-prefetch="never"`, in Blade and in any JS that renders the same row. Only mark menu-like screens as `menu`, never ones showing personal or restricted content.
- Every online `/m` screen must use `x-mobile.layout` so a swap can find the header, main, tab bar, progress bar and loading template. Do not put one-shot inline scripts in a screen: swapped HTML does not run them. Put re-entrant setup in `resources/js/mobile/*` and run it on first load and after each swap.

## Data and offline

- Reads for the phone go through session-authenticated JSON at `/m/data/...`, the same payload online and offline. Add a data route per screen rather than a parallel Blade-only shape. `/m/api/ok` is the reconnect probe; it returns the viewer id and a CSRF token.
- The service worker (`public/sw.js`) precaches only the non-personalised `/m/offline` shell and its build assets. Never cache `/m/data/*`, `/m/api/ok`, authenticated HTML or avatars. Only a transport failure on `/m`, `/m/bookings`, a booking, a booking person or a warmed task (`/m/tasks/{id}`) serves the shell. HTTP error responses are never replaced. `/m/tasks` is not a shell route. Type-check it with `tsconfig.sw.json`; keep the file as classic JS.
- `/site.webmanifest` and `/offline.html` are Laravel routes without a session, not static files, so they can use the configured app name (`config('mobile.app_name')`). The worker re-caches them only when its `?v=` version changes, which includes a hash of the names. Keep the manifest `id` as `/m`.
- The server decides what may be warmed: `can_warm`, `BookingAttendancePolicy::warmPhone` / `warmEmergencyContact` and `BookingPersonAccess::mayWarm`, plus `warm_from` / `retain_until` and per-section `visible_from` / `visible_until`. The client only compares instants. Do not move these decisions into JavaScript.
- An authoritative refresh replaces snapshots; it never merges them. 403 or 404 evicts that branch. A transport failure is not an empty agenda.
- Local US-58 grants last 30 minutes per viewer, person and section. An offline acknowledgement stores the grant and a value-free audit event together, then syncs to `POST /m/data/acknowledgements` idempotently at the original time.
- When the signed-in viewer changes (`mobile.viewer` in `localStorage`), private snapshots and grants are cleared. Unsent audit events wait for the same person.
- No writes offline. Respond and acknowledgement forms disable when the connection drops and return after a real `/m/api/ok` probe for the same viewer.
- Pure window and grant decisions live in `resources/js/mobile/cache/rules.ts`. Put new decision logic there and unit test it with Vitest.
- `/m/data` and IndexedDB shapes live in `resources/js/mobile/cache/payloads.ts`, hand-written to match the PHP presenters. Parse `unknown` at `fetch` and IndexedDB boundaries; do not assert JSON bodies.

## Keeping both clients in step

- When changing a member-facing booking, inbox, person or home feature in Filament, check the `/m` equivalent. Booking screens aim for data parity: facts, guest list, gated contact, lead roster, respond, and the same snapshot offline.
- `MobileHomePresenter` adapts `MemberDashboard` and `DebriefCatchUp`. Home sections follow the Filament member dashboard's order and rules.
- Keep `resources/js/mobile/offline/render.ts` markup in step with the booking, person and task Blade views, and `bookings-list.ts` / `inbox-list.ts` in step with their Blade rows. Inbox pull-to-refresh must also update the tab unread badge from `unread_count` on `/m/data/inbox`.
- Comment threads are polymorphic. Read them through `App\Support\CommentThread` and present them with `App\Support\Mobile\CommentThreadPresenter`. Include `resources/views/mobile/partials/comments.blade.php` with that payload. Edit and remove act on the open comment; remove confirms in a sheet. Post through `PostCommentAction`; edit and remove through `UpdateCommentAction` and `RemoveCommentAction`. `/m` write routes for edit and remove are comment-scoped so a later commentable screen can reuse them.
- When a `/m` screen ships or changes scope, update the status, slices and action map in `docs/mobile-pwa.md`.

## Tests

- PHP: the `tests/Feature/Mobile*Test.php` files (shell, data payloads, detail, comments, related lists, weather and timeline, person snapshot, respond, acknowledgement sync, auto-switch, URL equivalence, news, qualifications, keys and pass key) plus `PwaShellTest`, `OpenOnMobileLinkTest` and `OpenAppMenuItemTest`. Unit tests cover `MobileUrl`, `CommentThread`, `PhoneUserAgent`, `ChipTone`, `SelectOption`, `RelatedBookingList`, `BookingTaskList`, `TaskRelatedBookingList` and `BookingTimelineFilter`.
- JavaScript: colocated `*.test.ts` files under `resources/js/mobile/`, including `navigate.test.ts`, run with `vendor/bin/sail npm test`. Tests narrow DOM nodes with `resources/js/mobile/test-dom.ts`.
- Real offline, install and service worker behaviour needs HTTPS on the phone, through a tunnel or mkcert. Plain LAN HTTP is fine for layout and online flows. See "Local phone testing" in the doc.

## UI patterns (shipped — reuse, don’t rediscover)

For `/m` Blade and `resources/js/mobile/*`. Prefer these over rescanning sibling views. Update this list when a pattern is deliberately changed.

**Surfaces / backgrounds**

- **Page** (`x-mobile.layout`): `bg-zinc-50` / `dark:bg-zinc-950`. Use Tailwind Zinc to match Filament’s default grey palette.
- **Header, tab bar and raised panels** (booking facts, person header, guest groups, More menu, key rings, qual cards): `bg-white dark:bg-zinc-900` + `border-zinc-950/5 dark:border-white/10`. Panels are usually `rounded-xl` (More list uses `rounded-2xl`).
- **Do not** paint nested blocks `bg-zinc-50` on the page — they disappear. Softened / “already seen” surfaces use **`bg-zinc-100`** (inbox read rows). Likewise avoid `open:bg-zinc-50` on `<details>` that sit on the page.
- **Row hover**: `hover:bg-zinc-50 dark:hover:bg-white/5` inside panels. Standalone cards (bookings, unread inbox rows) use `dark:hover:bg-zinc-800`.

**Chips**

- Always `<x-mobile.chip>` (Blade) or the helpers in `bookings-list.ts` (agenda soft-refresh). Do **not** hand-roll `rounded-full bg-zinc-100 …` chip classes.
- **Toned:** pass `:color="$enum->getColor()"` / `Palette::…()` / team `brandColor()->getColor()` — booking status, attendance, lead (`Palette::manager()`), team brand. Soft fill via `App\Support\Mobile\ChipTone` + `.mobile-chip--tone` in `mobile.css` (light shade 50/700; dark uses accent mix + fg-dark).
- **Neutral** (no `:color`): time, venue, Ended, Guest, Parent, Under 18, and other labels without a `Palette` / `HasColor` meaning.
- **`ChipTone::style()`** must return a **full CSS declaration string** (e.g. `--mobile-chip-bg: #…; …`). Laravel `Arr::toCssStyles` / `->style([...])` keeps array **keys** and drops values — `['--x' => '#fff']` renders colourless. Agenda JSON uses `ChipTone::vars()` and builds the `style=""` string in JS.

**Type / chrome**

- Titles: `text-base` or `text-sm font-semibold text-zinc-950 dark:text-white`.
- Section headings: `text-sm font-semibold` (same colours).
- Field / day labels: `text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400`.
- Body / secondary: `text-sm text-zinc-600|700 dark:text-zinc-300|400`.
- People shown by name get their avatar, including fact fields such as Assignee, Lead instructor and Completed by (`<x-mobile.person-fact>`). Leave the avatar off only when the person is already in a chip that cannot show one.
- In-app text links: `text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300`. Primary buttons: `bg-sky-600` (respond / ack).
- Push affordance: `heroicon-o-chevron-right` (`size-5`, zinc-400/500). Disclosure summaries: same chevron with `group-open/…:rotate-90`.

**Lists & disclosure**

- Stacked rows / sections: outer `space-y-6`; section blocks `space-y-3`; chip rows `flex flex-wrap gap-2`.
- Task row titles sit in a `min-h-7` band so they middle-align with the leading complete circle or assignee avatar. Keep chips below that band.
- Task priority is the enum icon before the title, matching Filament: `filament.tasks.priority-icon` on the full site, `mobile.partials.enum-icon` on `/m`. The label is the tooltip and `sr-only` text. Do not add a priority chip. Booking task rows use the same title icon.
- When a list task is in process, show that status icon after the title. Keep due, venue, team, assignee and the viewer's response as chips. Home uses the same `task-rows` partial. Keep `TaskListPresenter` JSON in step with the Blade.
- Booking and task **Change your response** sheets use the enum icon with the response colour (`text-emerald-600`, `text-amber-500`, `text-rose-600`). First-response buttons keep the filled colour and the same icon.
- Back from a task opened from a booking returns to that booking. Otherwise Back opens `/m/tasks` (Assigned) when that list would show the task, or `/m/tasks?scope=all` when only All would show it.
- Grouped lists inside a panel: `divide-y divide-zinc-200 dark:divide-white/10`.
- Contact / quals `<details>`: start **closed**; no open background that matches the page. Contact PII stays behind US-58 gates (copy + checkbox already on person).

**Booking rows**

- Class `mobile-booking-row` + attendance bar modifiers from `BookingAttendanceBar` / `mobile.css` (`booking-row--attendance-*`). Left colour bar, white card, chips as above. Keep Blade `booking-row` and `bookings-list.ts` markup in sync.

**Dark mode**

- Pair every light surface/text with `dark:`. Appearance is `.dark` on `<html>` from Settings / system (`mobile.appearance`); review both modes when changing UI.

**Pickers**

- Every `/m` choice field uses `<x-mobile.select name label :options>` with a list of `SelectOption`. Do not hand-roll a `<select>`.
- Build options rich even though the native select shows only text: `avatarUrl` for people, `icon` for things, `color` (a `Palette` or `HasColor` array) for tones, `description` to tell same-named options apart. `SelectOption::fromEnum()` covers enums with a label, icon and colour.
- The component renders a native select (with `<optgroup>`s from `group`) plus a `<script type="application/json" data-mobile-select-options>` payload inside `[data-mobile-select]`.
- `resources/js/mobile/select.ts` reads that JSON, hides the native select, shows a trigger and a bottom sheet with rich rows, and writes the chosen value back to the native select. Search appears when the field is `searchable` or there are more than three options. It must re-run after each navigation swap (`syncSelects`) and leave the native select working if it fails. Form submission and server validation never change.
- List filters use a quiet header funnel button and a filters sheet of GET links. Team choices follow the same picker: hide for one team, a vertical group for two or three, and a searchable sheet for four or more.

**Components / CSS entry points**

- Layout: `resources/views/components/mobile/layout.blade.php`
- Chip: `resources/views/components/mobile/chip.blade.php` + `App\Support\Mobile\ChipTone`
- Person fact: `resources/views/components/mobile/person-fact.blade.php`
- Select: `resources/views/components/mobile/select.blade.php` + `App\Support\Mobile\SelectOption` (see Pickers). `resources/js/mobile/select.ts` parses the option JSON before enhancing the field.
- Chrome: `appearance.ts`, `sheet.ts`, `toast.ts`, `share.ts`, `directions.ts`, `comments.ts`, `tab-bar.ts`, `pull-to-refresh.ts`, `related-bookings.ts`. Parse `data-share` and `data-directions` JSON as `unknown`.
- Shell CSS: `resources/css/mobile.css` (chips, PTR, navigation progress, view transitions, attendance bars)
- In-place navigation: `resources/js/mobile/navigate.ts`
- Soft-refresh list HTML: `resources/js/mobile/bookings-list.ts`, `inbox-list.ts`. Parse `/m/data/bookings` and `/m/data/inbox` JSON as `unknown`.
- Offline data: `resources/js/mobile/cache/` (`payloads.ts` `/m/data` and store shapes, including inbox rows, `rules.ts` pure window and grant decisions, `store.ts` / `memory-store.ts` guarded batches, `repository.ts` owner and prune, `warm.ts`, `acknowledgements.ts`). Online pages wire it through `connectivity.ts`; the `/m/offline` shell renders through `offline/app.ts` + `offline/render.ts`. Keep `offline/render.ts` markup in step with the booking and person Blade views.
- Shell boot: `resources/js/mobile/shell.ts`
