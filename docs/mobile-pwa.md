# Mobile / PWA — dedicated member phone client

Priorities and design for a **dedicated mobile PWA** at `/m`, separate from the Filament desktop site. Not a relaunch blocker, not a native app commitment, and not a formal user story yet — this note is the holding place (same role as [merchandise-stash-domain](stories/merchandise-stash-domain.md)).

**Direction:** `/m` is the primary member phone experience over time (browser and installed). Filament remains desktop / full site / admin density. Install is optional progressive enhancement, not a feature gate.

## Status

| Piece | Status |
| --- | --- |
| **Early installable shell** | Done — `public/site.webmanifest` (`start_url` `/m`, `scope` `/m`), [`public/sw.js`](../public/sw.js) + offline fallback. |
| **Dedicated `/m` client (MVP)** | Slices 0–5 done (shell, bookings, inbox, person/contact/roster, offline read, Home triage) and the auto-switch is built. Next: rollout — set `MOBILE_AUTO_SWITCH=true` in production. |
| **Offline read — today and tomorrow (MVP Slice 4)** | Done — product owner verified offline reads locally. Rota, booking details and permitted guest-list people (contacts, quals, keys) warm into IndexedDB; local US-58 with audit sync. |
| **Whole-team directory / rollcall + write outbox** | Beyond MVP — design kept below. |

Phase 0 must not be described as “offline ready” or as the finished mobile product. Auto-switch Filament → `/m` stays **off** until MVP slices pass.

## Product decision

| Client | Audience | Role |
| --- | --- | --- |
| **Mobile PWA** (`/m`) | Phones — **installed and in-browser** — likely what most members use day to day | Primary member experience over time |
| **Filament** (Member / Teams / Admin) | Desktop browsers + **View full site** from phone | Dense management, setup, admin, tables; complete site while mobile catches up |

Many Filament Member actions will be **re-presented** in `/m` (not abandoned on desktop). Filament Member is not deleted; phone users should not need it for routine member jobs once migrated.

### Installed vs mobile browser (parity)

**Same client:** phone browsers get `/m`, not a second-class Filament-responsive experience. Install must not unlock core member flows.

| | Mobile browser (not installed) | Installed (standalone) |
| --- | --- | --- |
| **UI / routes** | `/m` shell, same screens | Same |
| **Online member core** | Full parity | Full parity |
| **Offline cache** | Same once SW registered and warmed | Same |
| **Browser chrome** | Has Back / Reload / URL | None — PWA supplies Home / Back; refresh via pull-to-refresh |
| **Entry** | Filament → `/m` equivalent if mapped and not sticky (behind auto-switch); Open app → `/m` | `start_url` → `/m` |
| **Install affordance** | Optional “Add to Home Screen” coaching (esp. iOS) | N/A |

**Do not:** require install for respond, booking view, or today offline; or ship “mobile web = Filament, installed = PWA”.

### Why not “Filament + offline skin”

- iOS standalone has no Back/Reload — the PWA owns Back; refresh is pull-to-refresh.
- Member→Teams Filament hops (`viewUrl` → `/teams/{slug}/bookings/…`) strand phones without chrome. A `/m` booking lives in one client with its own stack.
- Offline Filament is a non-starter; offline **is** the same PWA with a cache.
- Visual continuity is automatic when online and offline share one mobile UI.

### Domain barrier (expect more PHP)

Shared backend: Laravel domain Actions, policies, Support builders (`BookingGuestList`, `BookingPeople`, etc.). `/m` talks via authorised read/write contracts (not Livewire). Filament keeps calling the same Actions.

**Expect more domain code — on purpose.** Dual clients stay healthy only if business rules, snapshots, and write paths live **outside** Filament Livewire/resources. As `/m` grows, extract and add Support/Actions/policies so both UIs stay thin adapters. Do not call Filament from `/m`, scrape panel HTML, or leave authorisation/merge rules only in a Filament form closure. That barrier work is normal MVP/soon cost, not scope creep to avoid.

```mermaid
flowchart TB
  subgraph clients [Clients]
    Filament[Filament desktop]
    MobilePWA[Mobile PWA /m]
  end
  subgraph server [Laravel]
    Actions[Domain Actions and policies]
    Snapshots[Authorised JSON snapshots]
  end
  Filament --> Actions
  MobilePWA --> Snapshots
  Snapshots --> Actions
  MobilePWA --> Cache[Device cache IndexedDB]
```

## Stack for `/m/*`

Stay inside Laravel, Vite 8, Tailwind 4, session auth. Do **not** introduce Inertia/Vue/React for MVP unless the product owner later chooses a SPA investment.

| Layer | Choice | Why |
| --- | --- | --- |
| **URL** | `/m/*` same origin (`auth` middleware) | Short; same session as Filament; not a subdomain for MVP |
| **Auth** | Existing session cookie | No Sanctum/token app for MVP |
| **UI** | Blade layouts + Vite Tailwind | Same visual system; no second CSS stack |
| **Appearance** | More → Settings: **System / Light / Dark** (`localStorage` `mobile.appearance`; Tailwind `dark:` via `.dark` class) | Default System still follows the device; override is in-app only |
| **Behaviour** | Alpine.js + small `resources/js/mobile/*` modules | Push screens, offline banner, cache reads |
| **Motion** | Cross-document **View Transitions** (`/m` ↔ `/m`) + page-enter fallback; `prefers-reduced-motion` disables | Tab / push / back directions via `data-mobile-nav`; header + tab bar stay named so content moves |
| **Data** | Session-authenticated JSON under **`/m/data/…`** (e.g. `/m/data/bookings`) | Warm IndexedDB; same payloads online/offline; soft pull-to-refresh. Tiny probes may stay at `/m/api/ok` |
| **Offline** | [`public/sw.js`](../public/sw.js) precaches the `/m/offline` shell and its build assets; navigate miss → shell or fallback; IndexedDB (`resources/js/mobile/cache/*`) for booking and person snapshots | See Slice 4 |
| **Not for `/m`** | Filament panels, Livewire as the offline path, a separate Node BFF | Offline Livewire is the trap already rejected |

**Shell shape:** prefer a mobile app shell (Blade layout + client-side screen swaps for hub → booking → person) so offline navigation does not depend on fetching new Livewire HTML. Multi-page Blade is fine for early spikes.

**Manifest:** `start_url` → `/m`; `scope: "/m"` so View full site opens Filament in the **browser** (intentional).

**Why not subdomain for MVP:** shared login and View full site; Sail/dev stays boring. Revisit subdomain only for a hard install boundary or separate deploy.

**Stack headroom:** thin `/m` shell over Actions + outbox-shaped client is enough for online writes and later offline outbox. Growing **server** domain PHP is expected. What fails the stack: Livewire as the offline write path; auth-only in the browser; forking Filament vs PWA write shapes; treating “more domain PHP” as failure.

**Deferred:** prettier brand path than `/m`; subdomain; Alpine as a direct npm dep.

## Equivalence map and routing

**Equivalence map (from day one):** one shared resolver (e.g. `MobileUrl` / `FilamentMobileEquivalent`) maps Filament (and other internal) URLs ↔ `/m` routes. Expand as each screen ships. Same map for inbound redirects, outbound links, markdown rewrite, and later mail/inbox deep links. Do not invent one-off redirects per feature.

### Phone browser (map + sticky full-site)

Behind config flag `mobile.auto_switch` (or env) — **off until MVP**:

1. On a phone Filament request, if **not** sticky: resolve `/m` equivalent. Mapped → redirect. Unmapped → stay on Filament.
2. **View full site** → Filament + session sticky flag.
3. While sticky: no auto Filament → `/m` redirects.
4. **Open app** / explicit `/m` clears sticky.
5. Installed standalone: Filament is out of scope → browser; sticky applies there as a normal mobile session.

Built as `App\Http\Middleware\RedirectPhonesToMobile` on the member and Teams panels (after profile confirmation; Admin never switches). A phone is a user agent with `Mobi` that is not an iPad (`PhoneUserAgent`); tablets keep the full site. Mapped today: member Dashboard → `/m` (so a phone sign-in lands on Home), member and team Bookings lists → `/m/bookings`, team booking view → `/m/bookings/{id}`, Inbox and Inbox notices → `/m/inbox…`. Everything else stays on Filament.

On a phone, member and Teams pages that have an `/m` equivalent also show **Open on mobile site** in the panel footer (`OpenOnMobileLink`, a `FOOTER` render hook). It reads the same map, so new mappings get the link without page changes. It matters most while View full site is sticky or the flag is off.

### Outbound from `/m` — no accidental Filament

- In-app navigation, lists, buttons, and inbox opens target **`/m` URLs** (or non-app externals), never Filament panel paths by default.
- **Intentional** escapes only: **View full site**, or explicit “Open on full site” when there is no `/m` equivalent yet.
- **Markdown / stored HTML** rendered in `/m`: run hrefs through the map — rewrite mapped internal links to `/m`; unmapped internals become explicit full-site affordances (not silent `/teams/…` exits).
- Same map eventually powers mail/ICS/`inboxUrl()` (phased; Filament URLs remain valid for desktop).

### Cross-client icons

Rectangle = phone. **end-on = into**; **start-on = out**:

| Affordance | Icon | Direction |
| --- | --- | --- |
| **Open app** (Filament → `/m`) | `arrow-left-end-on-rectangle` | In |
| **View full site** (`/m` → Filament) | `arrow-right-start-on-rectangle` | Out |

Also on More stubs / unmapped “open on full site”. Pure `/m` destinations use neither. Copy: British/member-safe (do not mention system admin on member surfaces).

## Revised MVP (member phone core)

Earlier “on-the-day read only” assumed layering PWA onto Filament. With `/m` as primary phone UX, that bar is too low.

**MVP test:** a member can land on `/m`, see what’s relevant, open a booking, respond to an invite, dig into on-the-day people/contacts when online — and, after one online visit to Bookings, still read today’s and tomorrow’s bookings, guest lists and permitted people (contacts behind local US-58, quals, keys) when offline — without needing Filament for that loop. Everything else → **View full site**.

### In MVP

1. **Shell:** `/m` chrome, `start_url` `/m`, scope `/m`, View full site → browser Filament.
2. **Equivalence map** stub + first mappings; outbound/`/m` link discipline; markdown rewrite helper. Auto-switch still off until slices pass.
3. **Home** + **Bookings** rota list + **Inbox** + **booking** detail + **respond** + **person/contact/roster read**.
4. **Offline read (today and tomorrow)** of warmed bookings and permitted guest-list people, including contacts and roster enrichment where warmed and authorised.
5. Visual continuity; install optional.

### After MVP

Today-anchored Bookings agenda with a my-rota / all filter (sticky app preference), comments read and write, tasks, optional month grid under Bookings, profile/logbook/keys, team directory, rollcall/debrief (+ outbox), oversight directory-if-easy, then the Filament-only tail.

**Merchandise:** not part of `/m` MVP. After this MVP lands, merch on `/m` is a separate product call; if pursued, build it in the **merch feature area**, not as an ad-hoc More stub here.

Admin density, kit ops, documents setup — **View full site**.

### Steal Filament UX that already fits a phone

Before inventing `/m` patterns, **reuse Member (and other) Filament UI that already works in a narrow viewport**: attendance colour bars, booking-row chips (time, venue, team brand, response, lead), status colours from `Palette` / enums, icons, British copy, and similar list density. Prefer shared Support helpers, Blade partials, or CSS classes over a parallel visual language. Skip dense desktop-only chrome (multi-column forms, tenant switcher). **Tables are unlikely to be the right `/m` view** — prefer stacked rows, push screens, and chips (dashboard widget rows are the better inheritance than Filament resource tables). When something is almost right, adapt it rather than redesigning from scratch.

### UI patterns (shipped — reuse, don’t rediscover)

Agent-facing notes for `/m` Blade + `resources/js/mobile/*`. Prefer these over rescanning sibling views. Update this list when a pattern is deliberately changed.

**Surfaces / backgrounds**

- **Page** (`x-mobile.layout`): `bg-zinc-50` / `dark:bg-zinc-950`. Use Tailwind Zinc to match Filament’s default grey palette.
- **Header, tab bar and raised panels** (booking facts, person header, guest groups, More menu, key rings, qual cards): `bg-white dark:bg-zinc-900` + `border-zinc-950/5 dark:border-white/10`. Panels are usually `rounded-xl` (More list uses `rounded-2xl`).
- **Do not** paint nested blocks `bg-zinc-50` on the page — they disappear. Softened / “already seen” surfaces use **`bg-zinc-100`** (inbox read rows). Likewise avoid `open:bg-zinc-50` on `<details>` that sit on the page.
- **Row hover**: `hover:bg-zinc-50 dark:hover:bg-white/5` inside panels. Standalone cards (bookings, unread inbox rows) use `dark:hover:bg-zinc-800`.

**Chips**

- Always `<x-mobile.chip>` (Blade) or the helpers in `bookings-list.js` (agenda soft-refresh). Do **not** hand-roll `rounded-full bg-zinc-100 …` chip classes.
- **Toned:** pass `:color="$enum->getColor()"` / `Palette::…()` / team `brandColor()->getColor()` — booking status, attendance, lead (`Palette::manager()`), team brand. Soft fill via `App\Support\Mobile\ChipTone` + `.mobile-chip--tone` in `mobile.css` (light shade 50/700; dark uses accent mix + fg-dark).
- **Neutral** (no `:color`): time, venue, Ended, Guest, Parent, Under 18, and other labels without a `Palette` / `HasColor` meaning.
- **`ChipTone::style()`** must return a **full CSS declaration string** (e.g. `--mobile-chip-bg: #…; …`). Laravel `Arr::toCssStyles` / `->style([...])` keeps array **keys** and drops values — `['--x' => '#fff']` renders colourless. Agenda JSON uses `ChipTone::vars()` and builds the `style=""` string in JS.

**Type / chrome**

- Titles: `text-base` or `text-sm font-semibold text-zinc-950 dark:text-white`.
- Section headings: `text-sm font-semibold` (same colours).
- Field / day labels: `text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400`.
- Body / secondary: `text-sm text-zinc-600|700 dark:text-zinc-300|400`.
- In-app text links: `text-sky-700 hover:text-sky-600 dark:text-sky-400 dark:hover:text-sky-300`. Primary buttons: `bg-sky-600` (respond / ack).
- Push affordance: `heroicon-o-chevron-right` (`size-5`, zinc-400/500). Disclosure summaries: same chevron with `group-open/…:rotate-90`.

**Lists & disclosure**

- Stacked rows / sections: outer `space-y-6`; section blocks `space-y-3`; chip rows `flex flex-wrap gap-2`.
- Grouped lists inside a panel: `divide-y divide-zinc-200 dark:divide-white/10`.
- Contact / quals `<details>`: start **closed**; no open background that matches the page. Contact PII stays behind US-58 gates (copy + checkbox already on person).

**Booking rows**

- Class `mobile-booking-row` + attendance bar modifiers from `BookingAttendanceBar` / `mobile.css` (`booking-row--attendance-*`). Left colour bar, white card, chips as above. Keep Blade `booking-row` and `bookings-list.js` markup in sync.

**Dark mode**

- Pair every light surface/text with `dark:`. Appearance is `.dark` on `<html>` from Settings / system (`mobile.appearance`); review both modes when changing UI.

**Components / CSS entry points**

- Layout: `resources/views/components/mobile/layout.blade.php`
- Chip: `resources/views/components/mobile/chip.blade.php` + `App\Support\Mobile\ChipTone`
- Shell CSS: `resources/css/mobile.css` (chips, PTR, view transitions, attendance bars)
- Soft-refresh list HTML: `resources/js/mobile/bookings-list.js`, `inbox-list.js`
- Offline data: `resources/js/mobile/cache/` (`rules.js` pure window and grant decisions, `store.js` / `memory-store.js` guarded batches, `repository.js` owner and prune, `warm.js`, `acknowledgements.js`). Online pages wire it through `connectivity.js`; the `/m/offline` shell renders through `offline/app.js` + `offline/render.js`. Keep `offline/render.js` markup in step with the booking and person Blade views.

### Booking screen parity (data)

High data parity for key reads; not a Filament widget clone. Push screens OK.

**Include in MVP:** booking facts; guest list; Contact PII (gated); lead quals/keys; respond online; offline read (today and tomorrow) of the same snapshot where warmed, including permitted people; comments/related/tasks read as practical.

**Defer:** whole-team directory; live weather/maps; activity timeline; offline writes; desktop-only density.

Product bar: offline = same mobile PWA with fewer actions — not a bare utility page.

**Guest list manage:** bulk stays Filament; **Later** `/m` may do single-person add/remove/invite.

## Mobile action map by role

Timing: **MVP** · **Soon** · **Later** · **Filament-only**. Roles follow [stories/README](stories/README.md) glossary.

### User / Member / Attendee

| Action | Notes | When |
| --- | --- | --- |
| Auth (login / session) | Shared with Filament | **MVP** |
| Home | Today, upcoming, needs response, led-next | **MVP** |
| Booking list / detail | Facts, guest list as policy allows | **MVP** |
| Respond (accept / maybe / decline) | Incl. lead step-down confirm | **MVP** |
| Person / contact (US-19) | Lead (+ attending manager phone); local US-58 | **MVP** |
| Offline read (today and tomorrow) | Same booking/person UI from cache; writes disabled | **MVP** |
| View full site | Escape to Filament in browser | **MVP** |
| Inbox (list / open) | Deep links into `/m` bookings when migrated | **MVP** |
| Comments read | On booking; full site until then | **Soon** |
| Comments post | Online | **Soon** |
| Related bookings / booking tasks | Read; open if in `/m` | **Soon** |
| Tasks list / respond / complete | Assignee flows | **Soon** |
| Calendar | Month/list under Bookings | **Soon** |
| Team overview | Light | **Soon** |
| Profile / emergency (edit) | Annual confirm banner sooner | **Soon** / **Later** |
| Logbook | Quick “log from booking” sooner | **Soon** / **Later** |
| My keys / own quals | Self lists; booking-linked key read sooner | **Soon** / **Later** |
| News read | Inbox deep links matter | **Soon** (before or with self quals list) |
| Report incident | Reliably reachable on most member/teams screens; `/m` and Filament | **MVP access** (More always; prefer durable overflow). Native form can follow; Filament OK initially |
| Notification prefs | | **Later** |
| Feeds / Security / Your data | Sensitive or rare | **Filament-only** (rows may still appear under More → Account) |
| Help / tours | Only if `/m`-specific tours | **Omit** until then |

### Lead instructor (per booking, on top of member)

| Action | Notes | When |
| --- | --- | --- |
| Next led / debriefs due | Home affordances | **MVP** / **Soon** |
| Roster + quals/keys ([US-52](stories/US-52-lead-instructor-session-roster.md)) | Guest list enrichment | **MVP** read · offline **MVP** where warmed |
| Participant contact ([US-18](stories/US-18-lead-instructor-contact-access.md)) | Phone/emergency + [US-58](stories/US-58-personal-data-viewing-acknowledgement.md) | **MVP** online · offline **MVP** where warmed and authorised |
| Booking keys summary | Who holds what for venue | **Soon** |
| Lead notes read | | **MVP** / **Soon** |
| Confirm attendees (rollcall) | Online first | **Soon** · offline outbox **Soon** |
| Complete debrief | Online; no overnight offline compose | **Soon** · outbox **Soon** |

### Manager (`manages($team)`)

| Action | Notes | When |
| --- | --- | --- |
| Same on-the-day as lead | Rollcall / debrief / roster / contact | **Soon** (with lead) |
| Manager home triage | Outstanding debriefs, needs lead/staffing | **Soon** |
| Team member directory (read) | Names/avatars; powers rollcall search later | **Soon** |
| Guest list manage | Dense multi-select Filament; single-person Later on `/m` | **Later** `/m` · bulk **Filament-only** |
| Booking create / edit / status | | **Filament-only** |
| Attendance override | | **Later** online or **Filament-only** |
| Members admin / setup / reports / news CRUD / documents | | **Filament-only** |
| Merchandise | Post-MVP; merch feature area if pursued | **Post-MVP / merch track** |
| Bounce triage | | **Filament-only** |

### Oversight / System admin

| Action | Notes | When |
| --- | --- | --- |
| View full site → Admin | Default for almost all admin | **MVP** |
| Global user directory (read) | Maybe later on same primitives as team directory | **Later** or **Filament-only** |
| Break-glass / catalog / mail | | **Filament-only** |
| Booking/rollcall/debrief as admin-only | Still needs `manages` / lead — do not special-case in `/m` | N/A |

**Directory note:** manager **team directory** (Soon) is the natural primitive. Oversight “see all users” can reuse that shape later; do not build Admin Users into `/m` first.

## End-state UX / navigation

Target IA once the action map is largely on `/m` — detect nav behaviour now, before screens multiply.

### Chrome

- **Appearance:** More → Settings **System / Light / Dark** (default System). Stored in `localStorage` as `mobile.appearance`; Tailwind `dark:` follows the `.dark` class on `<html>`. Design and review screens in both light and dark.
- **Motion:** soft page enter + View Transitions between `/m` screens (push/back/tab). Honour `prefers-reduced-motion`. Filament exits stay hard navigations (no fake slide).
- **Pull-to-refresh:** shell-wide. Default reloads the page; **Bookings** soft-refreshes via `GET /m/data/bookings` and re-renders the list. Extend the same pattern as other `/m/data/*` reads land.
- **`/m/data/*`:** light read contracts for the phone client (session auth). Start with bookings rota; expand per screen rather than inventing parallel Blade-only shapes.
- **Settings (`/m/settings`):** More → Settings — phone-client prefs, future appearance toggle, and any app diagnostics/stats discovered along the way. Not a Filament surface; no out icon.
- **Top bar:** Back (when stack depth > 0), title; quiet **Offline** pill when disconnected / serving cache. Prefer **pull-to-refresh** over a Reload button. Explicit retry only on dead-end offline fallback if pull isn’t available.
- **Offline fallback:** listen for `online` / `visibilitychange`, and/or periodically probe **`/m/api/ok`** (or `/up`-style); on success, auto-navigate back to `/m` (or last intended URL). Prefer a real request over `navigator.onLine` alone. `/m/api/ok` returns the signed-in viewer id (and a CSRF token for audit sync) so a reconnect can confirm it is still the same person.
- **Bottom tabs (≤4):** Home · **Bookings** · Inbox · More.
  - **Home** — attention + today (needs response, this week/today, debriefs due, next led, assigned tasks teaser).
  - **Bookings** — **agenda** anchored around today. Prefer continuous agenda scroll; day-by-day scrub OK earlier if continuous is costly. Not labelled “Rota”; rota-relevant default. Month grid later as a segment. Tab name **Bookings** (not “Calendar”).
  - **Inbox** — notifications; open pushes onto the right stack without a stranded Filament URL. **Tab-only** (not also under More). Optional cog → notification settings.
  - **More** — Account and Teams push clusters, logbook, keys, quals, tasks, news, **Report an incident** (always), View full site, install coaching. Prefer incident also on a durable overflow on most `/m` screens.
- **Teams cluster:** team header → Leaders, member directory (managers), Documents, etc. — not a second Home/Bookings.
- **Team switcher (later polish):** Instagram-style **“{Team name} ⌄”** or **“Everything ⌄”** in the top bar. Sheet: **Everything** first (all-teams default), then each team (check current). Choosing a team focuses Home/Bookings/related listings; **Everything** clears focus. First draft may switch context only inside More → Teams.
- **Bookings filter (sticky):** default my/rota-relevant; toggle for all/broader. Persist as **app preference** (`localStorage` / cookie) first — not production DB until worth it.
- **No fifth tab for Lead/Manager** — powers are contextual on the booking (and Home cards).

### Stacks (per tab)

```mermaid
flowchart TB
  subgraph tabs [Bottom tabs]
    HomeTab[Home]
    BookingsTab[Bookings agenda]
    InboxTab[Inbox]
    MoreTab[More]
  end
  HomeTab --> Booking[Booking]
  BookingsTab --> Booking
  InboxTab --> Booking
  InboxTab --> Task[Task]
  InboxTab --> News[News]
  MoreTab --> Task
  MoreTab --> News
  MoreTab --> Account[Account menu]
  Account --> AccountHeader[Avatar name summary]
  Account --> AccountDetails[Details]
  Account --> AccountFeeds[Feeds]
  Account --> AccountNotif[Notification settings]
  Account --> AccountSecurity[Security]
  Account --> AccountData[Your data]
  MoreTab --> Logbook[Logbook]
  MoreTab --> Keys[My keys]
  MoreTab --> QualsSelf[Qualifications]
  MoreTab --> Teams[Teams menu]
  Teams --> TeamHeader[Team name brand]
  Teams --> Leaders[Leaders]
  Teams --> Members[Member list managers]
  Teams --> Documents[Documents]
  MoreTab --> Settings[Settings]
  MoreTab --> FullSite[View full site]
  Booking --> Person[Person]
  Person --> Contact[Contact US-58]
  Person --> QualsKeys[Quals and keys]
  Booking --> Rollcall[Rollcall]
  Booking --> Debrief[Debrief]
  Booking --> Comments[Comments]
  Booking --> BookingTasks[Booking tasks]
  BookingTasks --> Task
  Task --> TaskComments[Task detail]
```

- Home / Bookings / Inbox can all push the same Booking screen.
- Inbox also opens Task, News, and other mapped destinations.
- Task is first-class: More list + Home teasers + Inbox + **tasks section on Booking** when linked (no Task tab).
- Switching tabs preserves each tab’s stack. Deep links land on the sensible tab + push; don’t always dump on Home.

### Booking screen (hub of density)

Single column, same online/offline:

1. Facts (when, where, activity, status, notes / lead notes if allowed)
2. **Primary actions** (role-aware): Respond · Confirm attendees · Complete debrief · Keys summary — policy-gated; offline disables or queues writes
3. Guest list → row opens **Person** push screen
4. Comments / related / tasks sections
5. Single-person guest manage (Later) as overflow on guest list

**Person** push: identity, attendance, Contact (US-58 gate), Quals/Keys (lead/manager). Back → booking. Never a Filament modal.

### Role behaviour without mode-switching

| Role | Nav difference |
| --- | --- |
| Member / attendee | Home + Bookings + Inbox; booking respond + limited roster/contact |
| Lead | Same tabs; Home shows led/debrief cards; booking gains rollcall/debrief/keys/roster enrichment |
| Manager | Same; Home may add triage; More gains team directory; booking gains manager-capable actions |
| Oversight / admin | Same member shell if they have memberships; View full site for Admin |

### Nav pitfalls

- Don’t mirror Filament sidebar groups in a hamburger.
- Don’t add a “Manager app” tab.
- Don’t let markdown/inbox open Filament mid-stack.
- Don’t omit the out icon on Filament exits — or use it on in-app `/m` links.
- Don’t hide Home behind “up to Teams dashboard”.
- **Don’t make tab roots Filament hops** — Home / Bookings / Inbox / More stay on `/m`.
- Offline: keep tab bar; dead-end only for uncacheable routes → fallback with Home.

## Member panel → first-draft `/m` nav

Rule: anything in today’s Member panel nav (or Account user-menu cluster) appears in the first-draft `/m` IA. **Tab roots are always `/m` screens** — empty/incomplete landings that fill in before ship; a landing may offer a link to the matching Filament area (out icon), but the tab itself never redirects there. **More menu rows** (and nested Account/Teams rows) may Filament-exit until native. Only omit when **explicitly justified**. No silent drops.

| Member surface | Today | First-draft `/m` | Notes |
| --- | --- | --- | --- |
| **Home** | Sidebar | Home tab root — member dashboard sections (Slice 5) | Never a Filament tab hop |
| **Calendar** | Sidebar | Under Bookings (agenda first; month later) | Not a fifth tab |
| **Bookings** | Sidebar | Bookings tab root → agenda as Slice 1 fills in | Stay on `/m` |
| **News** | Sidebar | More → News; inbox deep links when mapped | At least as early as Qualifications; stub → full site OK |
| **Tasks** | Sidebar | More → Tasks; also on booking when linked | Not a primary tab |
| **Inbox** | Personal | Inbox tab root only | Optional Filament link on landing |
| **My keys** | Personal | More → My keys | Stub OK |
| **Logbook** | Personal | More → Logbook | Stub OK |
| **Qualifications** | Personal | More → Qualifications | Filament link OK; native Later |
| **Report an incident** | Personal | Always in More (+ prefer durable shortcut) | Safety > polish; Filament OK initially |
| **Account (cluster)** | User menu / `/account/` | More → Account → option list | App cluster even when rows Filament-exit. Later: avatar/name summary header |
| **Help** | Resource + user menu | **Omit** unless app-only tours exist | Filament tours don’t help from `/m` |
| **Teams** (cross-panel) | Sidebar | More → Teams → light team menu | Not a Filament panel hop. Later: team switcher + Everything |
| **Settings** (app-only) | — | More → Settings (`/m/settings`) | In-app only: appearance prefs later, device/app stats; never Filament-exit |
| **Admin** (cross-panel) | Sidebar | More → View full site / Admin (out icon) | Filament-only by design |

**First-draft chrome:** tabs Home · Bookings · Inbox · More — each tab root is an in-app `/m` screen from Slice 0. Complete More roster (Filament links OK on rows).

## Build sequence

Shell first, then modules until the MVP test passes. Prefer vertical value over long empty chrome.

### Slice 0 — `/m` shell ✅

- Layout: top bar, pull-to-refresh, tabs Home · Bookings · Inbox · More
- **Tab roots stay on `/m`** (incomplete landings + optional “Open on full site” OK)
- More: Member checklist including Account + Teams push clusters; Report an incident always; Open app on Filament (in icon)
- Equivalence map + sticky full-site (auto-switch still off)
- Manifest `start_url` `/m`, scope `/m`
- Offline page: `online` + `/m/api/ok` probe → reload the intended URL (fall back to `/m` only if the document is `/offline.html`)
- **Done when:** phone lands in `/m`, all four tabs open `/m` roots, can hop to Filament from landings/More and back

### Slice 1 — Bookings spine ✅

- **List:** rota-style Bookings tab with attendance bars; soft PTR via `GET /m/data/bookings`. Rows push `/m/bookings/{id}` (not Filament).
- **Detail:** facts + collapsible guest list (Filament visibility) + respond online (`POST /m/bookings/{id}/respond`, lead step-down confirm) + full-site exit; `GET /m/data/bookings/{id}` for the read payload.
- **Equivalence map:** `App\Support\Mobile\MobileUrl` maps Teams booking view/list ↔ `/m/bookings/{id}` / `/m/bookings` (edit/create stay Filament). Notes HTML rewrites mapped hrefs. `config/mobile.php` `auto_switch` stays **off**. Visiting `/m` clears sticky full-site.
- **Deferred:** today-anchored continuous agenda; my/rota vs all sticky filter (rota list is enough for now). Home → booking → Slice 5.
- **Done when:** Bookings → booking → respond without Filament

### Slice 2 — Inbox ✅

- **List:** `/m/inbox` with unread affordance; soft PTR via `GET /m/data/inbox`. Rows open `/m/inbox/{id}` (mark-read + redirect).
- **Open:** `MobileUrl::preferMobile()` on `destinationUrl()` — booking invites land on `/m/bookings/{id}`; unmapped destinations exit to Filament with sticky full-site + exit icon.
- **Cog:** Notification settings (Filament Account) from the header.
- **Done when:** notification → `/m` booking (or explicit full site if unmapped)

### Slice 3 — Person / contact / roster ✅

- **Person push:** guest list rows that Filament would open → `/m/bookings/{booking}/people/{user}`
- **Contact:** US-18/19 via `BookingAttendancePolicy`; US-58 ack through `AcknowledgePersonalDataAction` (server 30‑minute rows; not local-only yet)
- **Roster:** lead/manager quals + held keys via `BookingPeople::panel()` when those tabs would show on Filament
- **Done when:** on-the-day contact/roster works online in `/m`

### Slice 4 — Offline read (today and tomorrow)

- **Shell:** `GET /m/offline` is a non-personalised document (chrome, empty mount, copy, production Vite entries; no session, CSRF or user data). The service worker is registered as `sw.js?v={manifest hash}`, precaches that document plus the `mobile.css` / `shell.js` asset graph from `build/manifest.json`, and keeps a runtime cache of `/build/*` files. Same-origin navigations go to the network first; only a **transport failure** on `/m`, `/m/bookings`, a booking or a booking person serves the shell (`/m` opens the cached agenda). Everything else falls back to `offline.html`. HTTP responses (login, 401/403/404/5xx) are never replaced. `/m/data/*`, `/m/api/ok`, authenticated HTML and avatars are never cached.
- **Horizon:** a booking is warmed while its local start date ≤ tomorrow and its local end date ≥ today, in the booking’s timezone. The agenda row carries server-computed `warm_from` (local midnight the day before it starts) and `retain_until` (local midnight after the last day); the client compares instants only and rechecks on every read.
- **Warm:** on Bookings load, pull-to-refresh, booking/person visits and reconnect: agenda → booking detail → each guest row with `can_warm` → `GET /m/data/bookings/{booking}/people/{user}`. Bounded concurrency; an authoritative refresh replaces (never merges) snapshots and drops missing bookings, people and revoked sections. 403/404 evicts that branch; a transport failure is not an empty agenda. Status is `complete` or `partial` (shown in More → Settings).
- **Warm now, display later:** the server decides who may be downloaded (`BookingAttendancePolicy::warmPhone` / `warmEmergencyContact`, `BookingPersonAccess::mayWarm`). A lead and an eligible attendee may warm each other’s emergency contact the evening before; an attendee may warm an attending non-lead manager’s phone, not their emergency details. Each contact section carries `visible_from` / `visible_until`, and the offline UI withholds values (no checkbox, no `tel:` link) outside them — emergency opens at local midnight on the start date without reconnecting. Online display windows and team-manager rules are unchanged; managers have no start gate but still expire at the end of the last day.
- **Local US-58:** per viewer, person and section, 30 minutes from the device acknowledgement. Confirming offline stores the grant and a minimal audit event (no contact values) in one transaction before revealing. Events sync to `POST /m/data/acknowledgements` with their own id, device time and device `now`; the server stores them idempotently at the adjusted original time, so a late sync never becomes a fresh grant. Online form acknowledgements are mirrored locally with their real expiry; server grants are never prefetched.
- **Viewer isolation:** every page stamps the signed-in viewer into `localStorage` (`mobile.viewer`, blank when signed out) via `partials.browser-icons`. A change — including signing out on the full site or losing the session — clears private snapshots and grants and tells other tabs. Unsent audit events survive and flush only when the same person signs in again on this device.
- **Writes:** none offline. Respond and acknowledgement forms are disabled when an online screen loses its connection; on reconnect a real `/m/api/ok` probe for the same viewer reconciles data and reloads the screen before actions return.
- **Limits:** a safeguard against accidental early or late viewing, not a GDPR guarantee. Anyone with access to browser storage can read warmed values, and an offline device clock is not authoritative. Remote revocation is only seen on reconnect.
- **Done when:** after one online warm from Bookings, close the app, disconnect and reopen `/m`: Bookings → booking → permitted person → Back works without having opened those pages online, with a quiet Offline pill and no writes. A booking warmed tonight is still readable tomorrow.

### Slice 5 — Home attention ✅

- **Sections:** the Filament member dashboard in the same order and with the same rules — Debriefs due, This week, Needs your response (awaiting, maybe, task invites), Your tasks (overdue, assigned), Next booking you lead (with the lead warning), All caught up, My Teams, Latest news. Each hides when empty. `App\Support\Mobile\MobileHomePresenter` adapts `MemberDashboard` and `DebriefCatchUp`; no new queries.
- **Links:** booking rows push `/m/bookings/{id}` and respond there (no inline buttons). Debriefs, tasks, news, teams and "see all" exits go through `MobileUrl::fullSite()` → `/m/full-site?to=` (same-origin paths only), which sets sticky full site; they show the exit icon. "See all on your rota" stays on the Bookings tab.
- **Inbox only:** when the only thing outstanding is unread inbox notices, Home points to the Inbox instead of showing All caught up.
- The temporary "in development" notice is gone. Offline `/m` still opens the cached agenda (Slice 4).
- **Done when:** Home is useful triage

**Discipline:** don’t block Slice 1 on offline or person PII; don’t block shell on JSON snapshots. Expand the equivalence map with every native screen.

### Rollout: manual `/m` until MVP, then auto-switch

1. Ship `/m` with auto-switching **OFF**.
2. Reach `/m` only deliberately (URL, bookmark, Open app for testers, allowlist).
3. Flag gates sticky-aware Filament → `/m` redirects and default phone post-login → `/m`.
4. When slices 0–5 pass: turn flag **ON** in production (`MOBILE_AUTO_SWITCH=true`). Slices 0–5 and the redirect are built; this step is the release.
5. Equivalence map and More Filament exits work the whole time — only automatic steering waits.

### Local phone testing

| Approach | When it works | Limits |
| --- | --- | --- |
| **LAN HTTP** (`http://$(ipconfig getifaddr en0)/…`) | Layout, tabs, Filament hops, most online `/m` UI | Not a secure context — SW / install / offline usually won’t register on a phone |
| **HTTPS tunnel** (e.g. cloudflared) | Full PWA: SW, install, offline slice | Point `APP_URL` / trust proxies / Vite at the public URL when assets break |
| **mkcert + LAN HTTPS** | Same as tunnel without Cloudflare | Local CA on the phone is fiddly |

**Practical split:** en0 for shell + bookings + inbox while auto-switch is off; cloudflared (or equivalent) for Slice 4 / Add to Home Screen / SW. Production deploy is optional for product-owner iteration.

## Gap from today

| Piece | Gap |
| --- | --- |
| Doc + architecture framing | This pass |
| Mobile shell + `start_url` `/m` + View full site | Medium |
| Equivalence map + sticky routing + markdown rewrite | Medium (small core, grows) |
| Home | Built (Slice 5) |
| Booking + person screens (online) | Medium–large |
| Respond online (Action JSON) | Small–medium |
| Snapshot APIs + offline cache (today and tomorrow) | Built (Slice 4) |
| Contact PII + local US-58 in PWA | Built (Slice 4) |
| Account / logbook / … migration | Large — after MVP |
| Offline outbox | Later |
| Offline Filament | Skip |

## Beyond MVP — tiered cache and write outbox

Design kept from the earlier Filament-layer note so on-the-day work does not paint us into a corner. Schedule with rollcall/debrief / directory slices, not MVP.

### Priority surfaces (on the day)

**Read:** today’s bookings; attendees + contacts ([US-18](stories/US-18-lead-instructor-contact-access.md) / [US-19](stories/US-19-participant-lead-contact-access.md) + [US-58](stories/US-58-personal-data-viewing-acknowledgement.md)); quals and keys ([US-52](stories/US-52-lead-instructor-session-roster.md)); tasks, related bookings, comments ([US-22](stories/US-22-task-management.md), [US-37](stories/US-37-related-bookings-multi-day.md), [US-40](stories/US-40-booking-commenting-threads.md)).

**Write:** rollcall (`ConfirmAttendanceAction`); debrief (`CompleteDebriefAction`); delayed flush; consolidate differing pending PATCHes before flush.

### Team-member cache

Rollcall can pull in **any non-suspended team member**, not only the guest list. Caching only today’s attendees is not enough for offline rollcall.

| Tier | What | Who may hold it offline | Notes |
| --- | --- | --- | --- |
| **Directory** | Member id, display name, avatar | Lead/manager who can run rollcall for a team with a booking spanning today | Search and add to local rollcall marks |
| **Roster enrichment** | In-date quals (incl. permit restrictions), key rings | Same actor; **whole team** | Instant on-site access ([US-52](stories/US-52-lead-instructor-session-roster.md), [US-66](stories/US-66-audience-qualification-requirements.md)). Less sensitive than Contact PII |
| **Contact PII** | Phone, emergency contact | Two audiences | **(A) Lead/manager:** warm whole-team contact when they have an in-window booking spanning today. **(B) Attendee / invitee (accepted/tentative):** warm only what policy allows — lead phone + emergency ([US-19](stories/US-19-participant-lead-contact-access.md)); phone for attending team managers (`BookingAttendancePolicy::viewPhone`). Never whole-team contact onto attendee devices |

#### Safety / hygiene

- Scope prefetch by role; exclude suspended members; drop them on next successful sync.
- **Expire using story windows:** wipe Contact PII, directory, and read snapshot when US-18/US-19 (and “no remaining relevant booking today”) say the window ends; also wipe on logout or when eligibility ends. Do **not** keep the directory overnight for next-day offline debrief.
- **Refresh while warm:** re-fetch on reconnect / periodic background sync.
- Treat device storage as sensitive; Contact PII is the highest-sensitivity tier.
- Server remains source of truth on flush.

**Non-team-member invitees:** no separate offline path. Same attendee read + Contact PII rules. [US-50](stories/US-50-invite-non-members.md) remains deferred for inviting.

**US-58 offline:** built in Slice 4 for guest-list people — see Slice 4 above. Do **not** prefetch acknowledgement rows. Record acknowledgements **locally** (per-person / per-section / 30 minutes), gate Contact PII on that local record, and **sync acknowledgements out** when signal returns. If offline with no local ack (or expired), acknowledge again.

### Snapshot retention

- Slice 4 warms guest-list people for bookings in the **today and tomorrow** horizon (booking timezone), and holds values back until each section’s display window opens. The whole-team directory below still waits for a booking **spanning today**.
- Pending outbox ≠ directory: keep queued write payloads; directory and Contact PII can be wiped.
- No overnight offline debrief for now — completing debrief after the day is an **online** action.
- Later (parked): light next-day warm (ulid + name + attendance awaiting debrief) without Contact PII.

### Sync / write outbox

```mermaid
flowchart LR
  Prefetch[TeamDirectoryAndTodaySnapshot] --> Cache[TieredDeviceCache]
  UI[OnDayUI] --> Cache
  UI --> Local[LocalDraftOrOutbox]
  Local --> Merge[ConsolidatePendingPatches]
  Merge --> Flush[BackgroundFlush]
  Flush --> Actions[ConfirmAttendance_CompleteDebrief]
  Actions --> Server[ServerOfRecord]
```

**Conflict / late-sync:**

- **Debrief already completed** when offline debrief flushes: non-error; drop/no-op and refresh. **No actor-facing notice.**
- **Attendance mark conflicts:** later timestamp wins (after device–server delta). Prefer per-attendee marks with client event time.

## Design constraints (“don’t block”)

Use during normal feature work (Filament and `/m`):

- **Prefer existing phone-fit Filament UX on `/m`:** when building mobile screens, check Member widgets, booking rows, badges, and palette colours first; reuse or extract rather than inventing a second look. Do not port Filament resource tables into `/m` — use stacked lists / push screens instead.
- **Client time is a sync norm:** offline-originated events that order, expire, or conflict should carry device event time **and** send device `now` on each sync/flush for a device–server delta.
- Prefer invokable Actions (or similar domain services) for attendance, debrief, and other on-the-day mutations; avoid Filament-only side effects a sync path cannot reuse.
- Prefer merge-friendly write shapes (per-attendee marks with client timestamps) over “replace entire form state” where possible.
- Avoid baking critical on-the-day data only into Livewire ephemeral state.
- Keep Contact PII behind US-58 and calendar-day windows. Keep directory / roster / contact tiers separable.
- Prefer progressive enhancement on booking / today’s schedule surfaces rather than desktop-only dense tables for the same jobs.
- When changing rollcall “add person” search or team-member listing, prefer shapes that could back a prefetchable directory snapshot (stable ids, name, avatar, team scope).
- Prefer snapshot-friendly Support builders; expect ongoing domain extraction so Filament and `/m` stay thin over shared domain.

## Current anchors

- Write logic already lives in invokable Actions used by Filament modals.
- UI already uses `modal-mobile-full` in several booking panels; responsive affordances are not the same as offline/PWA.
- No general member API yet (`routes/api.php` is webhooks-only) — `/m` needs stable, authorisation-aware read/write contracts.
- GDPR / contact windows are calendar-day based in the booking timezone — offline caches must respect expiry.
- Install shell: `public/site.webmanifest` (`start_url` `/m`, `scope` `/m`), service worker with the `/m/offline` shell, offline fallback, and IndexedDB snapshots for the today-and-tomorrow horizon.

## Formal stories

The MVP is [US-98 Mobile Phone App (PWA)](stories/US-98-mobile-phone-app.md). Add new stories for After MVP work as it is scheduled.
