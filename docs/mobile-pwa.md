# Mobile / PWA — dedicated member phone client

Design reference for the **dedicated mobile PWA** at `/m`, separate from the Filament desktop site. The MVP is [US-98 Mobile Phone App (PWA)](stories/US-98-mobile-phone-app.md). Engineering rules and shipped UI patterns for agents live in the `mobile-pwa` skill (`.ai/skills/mobile-pwa/SKILL.md`); this doc holds the product decisions, design and roadmap.

**Direction:** `/m` is the primary member phone experience over time (browser and installed). Filament remains desktop / full site / admin density. Install is optional progressive enhancement, not a feature gate.

## Status

| Piece | Status |
| --- | --- |
| **MVP** (shell, Bookings, Inbox, person / contact / roster, offline read, Home) | Done — product owner verified offline reads locally. |
| **Auto-switch** (phones on Filament → `/m`) | Built, off. Turning on `MOBILE_AUTO_SWITCH=true` in production is the release. |
| **Booking parity** (attendee and lead reads on the booking screen) | In progress — see [Booking screen parity](#booking-screen-parity-data). Slice 1 shipped: Under 18 and Parent on guest rows and the completed debrief. Slice 2: Directions with a choice of map app. Slice 3: the header Share sheet (link and calendar). Slice 4: comments read, post, edit and remove. Slice 5: related bookings, booking tasks, and opening a warmed booking's tasks offline. Slice 6: cached weather in Facts, and the member-audience Recent activity timeline. |
| **Member reads** (News, Qualifications, My keys + Pass key) | Done — native `/m` screens with `/m/data` routes, online only; their Filament URLs map to `/m`. |
| **Tasks** (member list, respond, complete, comments) | Done for member and assignee flows — see [Task screen](#task-screen). The list defaults to assignments and can show all in-scope tasks. Related bookings are on the task screen. Manager create/edit/assign stay on the full site. A task attached to a warmed booking can be opened offline; `/m/tasks` still needs a connection. |
| **After MVP** (agenda filter, calendar, profile, team directory, rollcall / debrief) | Rollcall and debrief are online on `/m`; their offline write outbox remains future work. See [After MVP](#after-mvp) and [Beyond MVP](#beyond-mvp--tiered-cache-and-write-outbox). |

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

| Layer              | Choice                                                                                                                                                                                                              | Why                                                                                                     |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------- |
| **URL**            | `/m/`* same origin (`auth` middleware)                                                                                                                                                                              | Short; same session as Filament; not a subdomain for MVP                                                |
| **Auth**           | Existing session cookie                                                                                                                                                                                             | No Sanctum/token app for MVP                                                                            |
| **UI**             | Blade layouts + Vite Tailwind                                                                                                                                                                                       | Same visual system; no second CSS stack                                                                 |
| **Appearance**     | More → Settings: **System / Light / Dark** (`localStorage` `mobile.appearance`; Tailwind `dark:` via `.dark` class)                                                                                                 | Default System still follows the device; override is in-app only                                        |
| **Directions app** | More → Settings: **Ask every time** or one of the map apps this device can open (`localStorage` `mobile.directions`)                                                                                                | A device preference, kept when the viewer changes; a remembered app the device cannot open asks again   |
| **Behaviour**      | Alpine.js + small `resources/js/mobile/`* modules                                                                                                                                                                   | Push screens, offline banner, cache reads                                                               |
| **Motion**         | In-place swaps use same-document **View Transitions** when the browser supports them; full-document fallbacks still use cross-document transitions. `prefers-reduced-motion` disables both                          | Tab / push / back directions via `data-mobile-nav`; header + tab bar stay named so content moves        |
| **Data**           | Session-authenticated JSON under `/m/data/…` (e.g. `/m/data/bookings`)                                                                                                                                              | Warm IndexedDB; same payloads online/offline; soft pull-to-refresh. Tiny probes may stay at `/m/api/ok` |
| **Offline**        | [`public/sw.js`](../public/sw.js) precaches the `/m/offline` shell and its build assets; navigate miss → shell or fallback; IndexedDB (`resources/js/mobile/cache/`*) for booking, person and warmed task snapshots | See Slice 4                                                                                             |
| **Not for** `/m`   | Filament panels, Livewire as the offline path, a separate Node BFF                                                                                                                                                  | Offline Livewire is the trap already rejected                                                           |

**Shell shape:** online screens stay server-rendered Blade on the shared `/m` layout. In-app GET navigation keeps that shell mounted: a top progress bar and a Loading state in `main` appear immediately, the next Blade document is fetched, and the header and main content are swapped in place. The tab bar sits after `main` in the document and stays fixed to the bottom. A failed fetch, an HTTP error, or a redirect that leaves `/m` falls back to a full document load. Menu screens (More, Account, Teams, Settings) are prefetched in the background and kept in page memory for a few minutes so they open instantly; other links start fetching when touched. Fetched HTML is never stored by the service worker or on disk, and GETs with side effects, such as opening an inbox notice, are never fetched early. The offline shell still swaps booking, person and warmed task screens client-side so offline navigation never depends on fetching new HTML. This is not a SPA: the server still renders each screen, and there is no client router or second UI stack.

**Manifest:** `start_url` → `/m`; `scope: "/m"` so View full site opens Filament in the **browser** (intentional).

**Why not subdomain for MVP:** shared login and View full site; Sail/dev stays boring. Revisit subdomain only for a hard install boundary or separate deploy.

**Stack headroom:** thin `/m` shell over Actions + outbox-shaped client is enough for online writes and later offline outbox. Growing **server** domain PHP is expected. What fails the stack: Livewire as the offline write path; auth-only in the browser; forking Filament vs PWA write shapes; treating “more domain PHP” as failure.

**Deferred:** prettier brand path than `/m`; subdomain; Alpine as a direct npm dep.

## Equivalence map and routing

**Equivalence map:** one shared resolver, `App\Support\Mobile\MobileUrl`, maps Filament (and other internal) URLs ↔ `/m` routes. Expand as each screen ships. Same map for inbound redirects, outbound links, markdown rewrite, and later mail/inbox deep links. Do not invent one-off redirects per feature.

### Phone browser (map + sticky full-site)

Behind config flag `mobile.auto_switch` (`MOBILE_AUTO_SWITCH`) — **off until rollout**:

1. On a phone Filament request, if **not** sticky: resolve `/m` equivalent. Mapped → redirect. Unmapped → stay on Filament.
2. **View full site** → Filament + session sticky flag.
3. While sticky: no auto Filament → `/m` redirects.
4. **Open app** / explicit `/m` clears sticky.
5. Installed standalone: Filament is out of scope → browser; sticky applies there as a normal mobile session.

Built as `App\Http\Middleware\RedirectPhonesToMobile` on the member and Teams panels (after profile confirmation; Admin never switches). A phone is a user agent with `Mobi` that is not an iPad (`PhoneUserAgent`); tablets keep the full site. Mapped today: member Dashboard → `/m` (so a phone sign-in lands on Home), member and team Bookings lists → `/m/bookings`, team booking view → `/m/bookings/{id}`, Inbox and Inbox notices → `/m/inbox…`, member News → `/m/news`, team news post view → `/m/news/{team}/{post}`, Qualifications (list and view) → `/m/qualifications`, My keys → `/m/keys` and member key view → `/m/keys/{key}`, member Tasks → `/m/tasks` and team task view → `/m/tasks/{id}` (keeping `?comment=`). Team task list, create and edit stay on Filament. Everything else stays on Filament.

On a phone, member and Teams pages that have an `/m` equivalent also show **Open on mobile site** in the panel footer (`OpenOnMobileLink`, a `FOOTER` render hook). It reads the same map, so new mappings get the link without page changes. It matters most while View full site is sticky or the flag is off.

### Outbound from `/m` — no accidental Filament

- In-app navigation, lists, buttons, and inbox opens target `/m` **URLs** (or non-app externals), never Filament panel paths by default.
- **Intentional** escapes only: **View full site**, or explicit “Open on full site” when there is no `/m` equivalent yet.
- **Markdown / stored HTML** rendered in `/m`: run hrefs through the map — rewrite mapped internal links to `/m`; unmapped internals become explicit full-site affordances (not silent `/teams/…` exits).
- Same map eventually powers mail/ICS/`inboxUrl()` (phased; Filament URLs remain valid for desktop).

### Cross-client icons

| Affordance                 | Icon                        | Direction       |
| ---------------------------| ----------------------------| --------------- |
| **Open app**               | `device-phone-mobile`       | Filament → `/m` |
| Footer: **Open full site** | `computer-desktop`          | `/m` → Filament |
| Chevron links to full site | `arrow-top-right-on-square` | `/m` → Filament |

Also on More stubs / unmapped “open on full site”. Internal `/m` destinations use neither. Copy: British/member-safe (do not mention system admin on member surfaces).

## MVP (member phone core)

**MVP test (met):** a member can land on `/m`, see what’s relevant, open a booking, respond to an invite, dig into on-the-day people/contacts when online — and, after one online visit to Bookings, still read today’s and tomorrow’s bookings, guest lists and permitted people (contacts behind local US-58, quals, keys) when offline — without needing Filament for that loop. Everything else → **View full site**.

### In MVP

1. **Shell:** `/m` chrome, `start_url` `/m`, scope `/m`, View full site → browser Filament.
2. **Equivalence map** stub + first mappings; outbound/`/m` link discipline; markdown rewrite helper. Auto-switch still off until slices pass.
3. **Home** + **Bookings** rota list + **Inbox** + **booking** detail + **respond** + **person/contact/roster read**.
4. **Offline read (today and tomorrow)** of warmed bookings and permitted guest-list people, including contacts and roster enrichment where warmed and authorised.
5. Visual continuity; install optional.

### After MVP

Today-anchored Bookings agenda with a my-rota / all filter (sticky app preference), comments read and write (done on bookings and tasks), member/assignee tasks (done), optional month grid under Bookings, profile/logbook/keys, team directory, rollcall/debrief (+ outbox), oversight directory-if-easy, then the Filament-only tail.

**Rich searchable select (**`select.ts`**):** shipped. `<x-mobile.select>` keeps the native field as the submitted value and no-JS fallback. `resources/js/mobile/select.ts` reads the option JSON, hides the native select, shows a trigger, and opens a picker sheet with avatars, icons, tones and descriptions. Search appears when the field is `searchable` or there are more than three options. Pass key is the first form consumer.

**Merchandise:** not part of `/m` MVP. After this MVP lands, merch on `/m` is a separate product call; if pursued, build it in the **merch feature area**, not as an ad-hoc More stub here.

Admin density, kit ops, documents setup — **View full site**.

### UI patterns (shipped)

Surfaces, chips, type, booking rows, dark mode and the component and CSS entry points live in the `mobile-pwa` agent skill (`.ai/skills/mobile-pwa/SKILL.md`), with the engineering rules for routing, `/m/data`, offline warming and tests. Update the skill when a pattern changes.

### Booking screen parity (data)

High data parity for key reads; not a Filament widget clone. Push screens OK.

**Include in MVP:** booking facts, including the lead instructor with their avatar; guest list; Contact PII (gated); lead quals/keys; respond online; offline read (today and tomorrow) of the same snapshot where warmed, including permitted people; comments/related/tasks read as practical.

**Defer:** whole-team directory; live weather/maps; offline writes; desktop-only density.

**Since MVP:** guest rows show Under 18 and Parent as Filament does (Parent only when not qualified), and a completed debrief shows as a `<details>` section after the guest list, closed by default, with the summary "Debrief: completed by {name}, {date}". Completed by shows that person's avatar. It uses the same gate as the Filament booking view (team Debrief feature on and a debrief exists) and is part of the detail payload, so it renders offline too. `/m` starts without manager-only features, such as the original activity behind a custom label. Those stay on the full site until the product owner decides to add one to `/m`. A manager still sees at least what the lead sees ([role order](stories/README.md#role-order-on-a-booking)): the guest list shows Qualified and Key holder to the lead or a team manager.

**Directions:** the whole Where block is the trigger (a quiet map icon at the end, like calendar apps; no button) when the venue has a map pin or an address (`App\Support\Mobile\Directions`; the pin wins, and a country alone is not an address because venues default to one). The payload carries a link per app: Google Maps and Waze everywhere, Apple Maps on Apple devices, and a `geo:` link ("Choose on this phone") on Android, which hands over to the phone's own app chooser. `resources/js/mobile/directions.ts` decides on the device: with no remembered choice it opens a sheet (a `<dialog>` cloned from a layout `<template>`, so it works offline) with "Remember my choice"; with one, the venue link itself becomes that app's link so the tap hands off to the app. A long press always opens the sheet, with Copy address, replacing the system link menu (which would offer the Google link, not the venue). The links need no network to build, so Directions works from the offline copy too.

**Sheets:** bottom sheets are `x-mobile.sheet` templates (rows are `x-mobile.sheet-item`) in `mobile/partials/sheets.blade.php`, included in the layout body outside `main`, and opened by `resources/js/mobile/sheet.ts`. Only one is open at a time. Shared pieces: a Copy row (`data-sheet-copy`) that confirms and closes, and rows marked `data-needs-connection` that are disabled offline with the sheet's note shown. Keep triggers quiet: a row or a grey header icon, not a filled button. Page-specific sheets are rendered complete in `main` and opened with `data-mobile-sheet-open="name"`. On a submit button that attribute asks first instead of submitting, and from inside a sheet it replaces that sheet. A nested sheet can send Cancel back to its parent with `cancelSheet`.

**List filters:** the first filtered `/m` list is Tasks. A quiet funnel button on the right of the header opens a filters sheet. Choices are GET links so the URL stays shareable. The button is marked when the filter is not the default. Scope is a vertical option group. Team is hidden for one current tasks-enabled membership, a vertical group for two or three, and a picker row into a searchable sheet for four or more. Later lists such as Bookings my-rota / all should reuse this, not chips on the list.

**Toasts:** short messages float just above the tab bar (`resources/js/mobile/toast.ts`). The layout puts `session('status')` in `main` as `[data-mobile-flash]`, so it also works after an in-place screen swap; it becomes a toast that fades out after a few seconds or when tapped. Errors stay inline next to what failed (`[data-mobile-flash-error]`). If one is off-screen when the page loads, it also toasts, stays until tapped, and tapping scrolls to it. Confirmations inside a sheet, such as Link copied, stay in the sheet.

**Your response:** the first response stays as inline buttons. Once answered, the coloured card opens a Change your response sheet with the other options. For the lead, choosing Maybe or Cannot make it opens a Step down as lead instructor? sheet with the warning before anything is posted. The respond route's own confirmation remains the fallback without script.

**Comments:** a collapsed section after the guest list, summary "Comments (5), latest from {name}", omitted when there is nothing to show and the viewer cannot post. Opening the section shortens that summary to "Comments (5)" until it is closed again. Edit and remove act on the comment itself: Edit opens the form in place, and Remove asks in a sheet that shows the comment. Cancel leaves the section open. Same visibility as the full site: live comments for anyone who can view the booking; deleted comments stay ghosted for the author and team managers. Lead and Manager labels match Filament. The thread is in the detail payload, so it reads offline; posting, editing and removing need a connection. `?comment=` opens the section on that row and hides older comments until **Show older comments**. Inbox comment notices keep that query through `MobileUrl`. Writes go through `PostCommentAction`, `UpdateCommentAction` and `RemoveCommentAction` with `CommentPolicy`. Edit and remove are comment-scoped (`/m/comments/{comment}`). Posting is nested under the booking or the task. Restore stays on the full site.

**Related lists:** after comments, collapsed **Tasks** ("Tasks (3), 1 overdue") and **Related bookings** ("Related bookings (2)"). Empty sections are omitted. Tasks open by default when an overdue task is assigned to the viewer. Each task row keeps a leading circle: complete when the viewer may act, the assignee's avatar when they may not, or a hollow circle when there is no assignee. Priority is the icon before the title, matching Filament. Rows stay in `/m`. Linking, unlinking and creating stay on the full site. A booking guest who is not a current member of a tasks-enabled team sees no Tasks section. Related bookings follow `BookingPolicy::view`.

### Task screen

`/m/tasks` defaults to the signed-in person's active assignments, grouped Overdue, Needs your response, then Assigned, matching the member panel Assigned tab. Assigned includes needs-action. Overdue includes unanswered invites whose due time has passed. Each row shows priority as the icon before the title, matching Filament, and In process as an icon after the title when work has started. A header filter sheet can switch to All in-scope open tasks (Overdue, Needs your response, then Open) and, when the member has more than one current tasks-enabled team, filter by team. An unknown team id yields an empty list and keeps the filter controls. `/m/tasks/{task}` opens any task the viewer can `view` (current member of a tasks-enabled team), including a teammate's task from Inbox. Back from a task opened from a booking returns to that booking. Otherwise Back opens Assigned when that list would show the task, or All when only All would show it. Facts, notes, venue with Directions, priority, status, started/due/completed, assignee with their avatar, and the viewer's response. Priority is the icon before the title; status and response chips use those enum icons. The assignee can Accept, Maybe or Decline. The first response stays as inline buttons with those icons. Once answered, the coloured card opens a Change your response sheet whose other options use the same icons and colours as booking responses. Complete, Start and Reopen follow `TaskPolicy::complete`. Comments reuse the booking thread. Share copies the canonical Filament task URL; the assignee can add it to their calendar or have the invite emailed, same rule as `TaskCalendarEligibility`. Create, edit, assign, cancel, delete and attach bookings stay on the full site (one **Open on full site**). Writes stay online. Related bookings sit after comments: upcoming and not cancelled by default, with Show past using rows already on the snapshot. `/m/tasks` still needs a connection. A task attached to a warmed booking is warmed with that booking and can be opened offline from it.

The detail payload is a self-contained snapshot keyed by task id, with `url` and `data_url`, comments, share, directions, related bookings and the viewer's allowed actions. Blade does not add fields the JSON omits. Comment highlighting stays a view concern so the snapshot holds every comment the viewer may read.

**Tap-through from a warmed booking:** the booking snapshot lists only task rows the viewer can `view`, each with `id`, summary chips, `/m` `url`, `data_url` (`/m/data/tasks/{id}`) and `can_warm`. While warming that booking, fetch each warmable task from `data_url` and store the snapshot by task id. Keep a warmed task while any parent booking is still in the today/tomorrow horizon; prune it when the last such booking drops. `can_warm` follows `TaskPolicy::view`. Retention comes from the parent booking's `warm_from` / `retain_until`, not from the task due date. Offline `/m/tasks/{id}` is a shell route. Writes stay disabled. The task list itself is not a shell route.

**Share:** the installed app has no address bar, so the booking header has a Share icon (`data-mobile-share`; the layout's `share` prop, or set by the offline shell from the cached payload). Its sheet offers Copy link and Send to someone (`navigator.share`, only where supported), both offline too. The shared link is the canonical full-site booking URL, which phones open in `/m`; it still needs sign-in and `BookingPolicy::view`. For someone invited who has not declined (`App\Support\BookingCalendarEligibility`, the same rule as the Filament guest list), it also offers Add to calendar and Email me the invite. Add to calendar is a real link to `booking.show.ics`. Where the phone can share files, the `.ics` is fetched when the sheet opens, and the tap hands it to the share sheet, because iOS refuses a share started after waiting on the network. The server-built `.ics` keeps the feed's UID, so it doesn't duplicate. Email me the invite posts to `mobile.booking.email-invite` (`ResendBookingIcsAction`, forced). Both calendar rows need a connection. Cancelling the phone's share sheet is not an error.

**Weather:** a compact line inside Facts, after Where: an icon and temperature per day, from the cached `App\Support\Weather\BookingForecast`. `/m` does not fetch live weather; a cache miss or an ineligible booking (no coordinates, past, or outside the forecast window) leaves the line out. Open-Meteo attribution stays with the forecast. The line is in the detail payload, so it reads offline.

**Keys today:** under the guest list, a Key holders group for the lead or a team manager when the booking needs keys. It looks like the other guest-list groups, closed by default: the label on the left, the count of attending key holders on the right. Each row matches an attendance row, with avatar, name, and a single truncated line of the attendance words and the keys that person holds. It lists people on Can help who hold a key that opens a required lock, or a covering key, and the name opens their person screen. Maybe key holders stay findable through the guest list Key holder label. When nobody attending holds a key, the group shows 0 and warns "No key holder attending". The invited, cupboard and other groups stay on the Filament Keys modal, reached by the booking's existing Open on full site link. The group is in the detail payload, so it reads offline.

**Recent activity:** last collapsed section, summary "Recent activity (N)". It uses the member-audience filter in `App\Support\BookingTimelineFilter`, the same rules as the Filament member feed: no invite, removal or roll-call confirmation events, and lead instructor notes hidden unless the viewer is the lead. `/m` has no manager audience, so a team manager is treated like the lead for those notes. Names stay as text. The feed is in the detail payload, so it reads offline.

Product bar: offline = same mobile PWA with fewer actions — not a bare utility page.

**Guest list manage:** bulk stays Filament; **Later** `/m` may do single-person add/remove/invite.

## Mobile action map by role

Timing: **MVP** · **Soon** · **Later** · **Filament-only**. Roles follow [stories/README](stories/README.md) glossary.

### User / Member / Attendee

| Action | Notes | When |
| --- | --- | --- |
| Auth (login / session) | Shared with Filament | **Done** |
| Home | Today, upcoming, needs response, led-next | **Done** |
| Booking list / detail | Facts, guest list as policy allows | **Done** |
| Respond (accept / maybe / decline) | Incl. lead step-down confirm | **Done** |
| Person / contact (US-19) | Lead (+ attending manager phone); local US-58 | **Done** |
| Offline read (today and tomorrow) | Same booking/person UI from cache; writes disabled | **Done** |
| View full site | Escape to Filament in browser | **Done** |
| Inbox (list / open) | Deep links into `/m` bookings when migrated | **Done** |
| Comments read | Collapsed section on the booking; same visibility and Lead / Manager labels as the full site; `?comment=` opens that row | **Done** |
| Comments post | Online; edit and remove own comments (and a manager can remove). Restore stays on the full site | **Done** |
| Related bookings / booking tasks | Read; open in `/m`; complete from a booking task row | **Done** |
| Weather forecast | Cached forecast in Facts; no live lookup on `/m` | **Done** |
| Recent activity | Member-audience timeline, collapsed last on the booking | **Done** |
| Tasks list / respond / complete | Member assignments; teammate can open a task they can `view`; comments, share and assignee calendar | **Done** |
| Calendar | Month/list under Bookings | **Soon** |
| Team overview | Light | **Soon** |
| Profile / emergency (edit) | Annual confirm banner sooner | **Soon** / **Later** |
| Logbook | Quick “log from booking” sooner | **Soon** / **Later** |
| Own quals | Self list at `/m/qualifications` | **Done** |
| My keys | Self list and key screen at `/m/keys` | **Done** |
| Pass a key | Holder only, on the key screen; online; same `PassKeyAction` as Filament. Managers pass from the full site | **Done** |
| News read and share | `/m/news`; Home teaser and inbox deep links open here. Post headers share the canonical full-site URL through the shared Copy link / Send to someone sheet | **Done** |
| Report incident | Reliably reachable on most member/teams screens; `/m` and Filament | **Done** (More always; prefer durable overflow). Native form can follow; Filament OK initially |
| Notification prefs | | **Later** |
| Feeds / Security / Your data | Sensitive or rare | **Filament-only** (rows may still appear under More → Account) |
| Help / tours | Only if `/m`-specific tours | **Omit** until then |

### Lead instructor (per booking, on top of member)

| Action | Notes | When |
| --- | --- | --- |
| Next led / debriefs due | Home affordances | **Done** |
| Roster + quals/keys ([US-52](stories/US-52-lead-instructor-session-roster.md)) | Guest list enrichment | **Done** |
| Participant contact ([US-18](stories/US-18-lead-instructor-contact-access.md)) | Phone/emergency + [US-58](stories/US-58-personal-data-viewing-acknowledgement.md) | **Done** |
| Who has the keys today | Key holders group under the guest list for the lead or a team manager: attending key holders with the keys they hold, or a warning when none. Names open the person screen. The full Keys breakdown stays on the full site | **Done** |
| Lead notes read | | **Done** |
| Weather forecast | Same cached line as the attendee; lead notes changes appear on Recent activity | **Done** |
| Confirm attendees (rollcall) | Standalone online form; shared rollcall form is also used in debrief | Online **Done** · offline outbox **Soon** |
| Complete debrief | Online form with operating hours, participant numbers, weather, notes, eligible equipment and embedded rollcall; no overnight offline compose | Online **Done** · offline outbox **Soon** |

### Manager (`manages($team)`)

| Action | Notes | When |
| --- | --- | --- |
| Same on-the-day as lead | Rollcall and debrief online; roster / contact | Actions online **Done** · offline outbox **Soon** |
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
| View full site → Admin | Default for almost all admin | **Done** |
| Global user directory (read) | Maybe later on same primitives as team directory | **Later** or **Filament-only** |
| Break-glass / catalog / mail | | **Filament-only** |
| Booking/rollcall/debrief as admin-only | Still needs `manages` / lead — do not special-case in `/m` | N/A |

**Directory note:** manager **team directory** (Soon) is the natural primitive. Oversight “see all users” can reuse that shape later; do not build Admin Users into `/m` first.

## End-state UX / navigation

Target IA once the action map is largely on `/m` — detect nav behaviour now, before screens multiply.

### Chrome

- **Appearance:** More → Settings **System / Light / Dark** (default System). Stored in `localStorage` as `mobile.appearance`; Tailwind `dark:` follows the `.dark` class on `<html>`. Design and review screens in both light and dark.
- **Motion:** soft page enter + View Transitions between `/m` screens (push/back/tab). Honour `prefers-reduced-motion`. Filament exits stay hard navigations (no fake slide).
- **In-app navigation:** tab, push and back keep the header and tab bar mounted, show the same progress bar and Loading state, and swap the header and `main`. Browser Back uses the same path. New screens inherit this by using the shared layout and ordinary `/m` links.
- **Pull-to-refresh:** shell-wide. Default reloads the page; **Bookings** soft-refreshes via `GET /m/data/bookings` and re-renders the list. Extend the same pattern as other `/m/data/`* reads land.
- `/m/data/*`**:** light read contracts for the phone client (session auth). Start with bookings rota; expand per screen rather than inventing parallel Blade-only shapes.
- **Settings (**`/m/settings`**):** More → Settings — appearance and other phone-client prefs, offline warm status, and app diagnostics. Not a Filament surface; no out icon.
- **Top bar:** Back (when stack depth > 0), title; quiet **Offline** pill when disconnected / serving cache. Prefer **pull-to-refresh** over a Reload button. Explicit retry only on dead-end offline fallback if pull isn’t available.
- **Offline fallback:** listen for `online` / `visibilitychange`, and/or periodically probe `/m/api/ok` (or `/up`-style); on success, auto-navigate back to `/m` (or last intended URL). Prefer a real request over `navigator.onLine` alone. `/m/api/ok` returns the signed-in viewer id (and a CSRF token for audit sync) so a reconnect can confirm it is still the same person.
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
  Account --> AccountSignOut[Sign out]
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

## Member panel → `/m` nav

Rule: anything in today’s Member panel nav (or Account user-menu cluster) appears in the `/m` IA. **Tab roots are always** `/m` **screens**; a landing may offer a link to the matching Filament area (out icon), but the tab itself never redirects there. **More menu rows** (and nested Account/Teams rows) may Filament-exit until native. Only omit when **explicitly justified**. No silent drops.

| Member surface | Filament | `/m` | Notes |
| --- | --- | --- | --- |
| **Home** | Sidebar | Home tab root — member dashboard sections (Slice 5) | Never a Filament tab hop |
| **Calendar** | Sidebar | Under Bookings (agenda first; month later) | Not a fifth tab |
| **Bookings** | Sidebar | Bookings tab root → rota list (agenda later) | Stay on `/m` |
| **News** | Sidebar | More → News (`/m/news`, post at `/m/news/{team}/{post}`) | Native read and share: live posts for the member's teams, Home teaser and news inbox notices open here; post headers share the canonical full-site URL; drafts leave for the full site |
| **Tasks** | Sidebar | More → Tasks (`/m/tasks`, task at `/m/tasks/{task}`); Home rows and All tasks; task inbox notices | Native for a member or assignee: assigned list by default, All in-scope filter, respond, complete, comments, share, calendar and related bookings. Hidden on More when `TaskPolicy::viewAny` is false |
| **Inbox** | Personal | Inbox tab root only; tab shows the unread count | Optional Filament link on landing |
| **My keys** | Personal | More → My keys (`/m/keys`, key at `/m/keys/{key}`) | Native for the holder: name, what it unlocks, and Pass key (to a member or the cupboard); key inbox notices open here |
| **Logbook** | Personal | More → Logbook | Stub OK |
| **Qualifications** | Personal | More → Qualifications (`/m/qualifications`) | Native read: own quals, Current then Expired, cards as on the person screen; Open on full site at the foot |
| **Report an incident** | Personal | Always in More (+ prefer durable shortcut) | Safety > polish; Filament OK initially |
| **Account (cluster)** | User menu / `/account/` | More → Account → option list | App cluster even when rows Filament-exit. **Sign out** sits in its own panel at the foot (member logout, then sign-in, where the viewer guard clears private offline data); uninstalling the app does not sign out. Later: avatar/name summary header |
| **Help** | Resource + user menu | **Omit** unless app-only tours exist | Filament tours don’t help from `/m` |
| **Teams** (cross-panel) | Sidebar | More → Teams → light team menu | Not a Filament panel hop. Later: team switcher + Everything |
| **Settings** (app-only) | — | More → Settings (`/m/settings`) | In-app only: appearance, offline status, device/app stats; never Filament-exit |
| **Admin** (cross-panel) | Sidebar | More → View full site / Admin (out icon) | Filament-only by design |

**Chrome:** tabs Home · Bookings · Inbox · More, each an in-app `/m` screen. More lists every row above; rows may exit to Filament until native.

## MVP slices (shipped)

| Slice | What shipped | Done when |
| --- | --- | --- |
| 0 — Shell | Top bar, pull-to-refresh, tabs Home · Bookings · Inbox · More; manifest `start_url` and scope `/m`; offline page with `/m/api/ok` probe | Phone lands in `/m`; all four tab roots are `/m`; can hop to Filament and back |
| 1 — Bookings | Rota list (`GET /m/data/bookings`), booking detail (`GET /m/data/bookings/{id}`), respond online with lead step-down confirm, first `MobileUrl` mappings | Bookings → booking → respond without Filament |
| 2 — Inbox | `/m/inbox` list and open via `MobileUrl::preferMobile()`; cog to notification settings; Inbox tab unread count | Notification → `/m` booking (or explicit full site if unmapped) |
| 3 — Person / contact / roster | `/m/bookings/{booking}/people/{user}`; US-18/19 contact behind US-58; lead/manager quals and keys | On-the-day contact and roster work online |
| 4 — Offline read | See [Offline read design](#offline-read-design-today-and-tomorrow) | After one online warm, Bookings → booking → permitted person → Back works offline; a booking warmed tonight is readable tomorrow |
| 5 — Home | Member dashboard sections via `MobileHomePresenter`; non-`/m` destinations exit through `MobileUrl::fullSite()` | Home is useful triage |

**Deferred from the slices:** today-anchored continuous agenda and the my-rota / all filter (Slice 1).

## Offline read design (today and tomorrow)

- **Shell:** `GET /m/offline` is a non-personalised document (chrome, empty mount, copy, production Vite entries; no session, CSRF or user data). The service worker is registered as `sw.js?v={manifest hash}-{names hash}` (`APP_NAME` and the installed app names), so a rename re-caches its pages, precaches that document plus the `mobile.css` / `shell.ts` asset graph from `build/manifest.json`, and keeps a runtime cache of `/build/`* files. Same-origin navigations go to the network first; only a **transport failure** on `/m`, `/m/bookings`, a booking, a booking person or a warmed task serves the shell (`/m` opens the cached agenda). Everything else falls back to `/offline.html`. That page and `/site.webmanifest` are rendered by Laravel without a session, so they use the installed app name from `MOBILE_APP_NAME` / `MOBILE_APP_SHORT_NAME`. HTTP responses (login, 401/403/404/5xx) are never replaced. `/m/data/`*, `/m/api/ok`, authenticated HTML and avatars are never cached.
- **Horizon:** a booking is warmed while its local start date ≤ tomorrow and its local end date ≥ today, in the booking’s timezone. The agenda row carries server-computed `warm_from` (local midnight the day before it starts) and `retain_until` (local midnight after the last day); the client compares instants only and rechecks on every read.
- **Warm:** on Bookings load, pull-to-refresh, booking/person visits and reconnect: agenda → booking detail → each guest row with `can_warm` → `GET /m/data/bookings/{booking}/people/{user}` → each booking task row with `can_warm` → `GET /m/data/tasks/{id}`. Bounded concurrency; an authoritative refresh replaces (never merges) snapshots and drops missing bookings, people and revoked sections. 403/404 evicts that branch; a transport failure is not an empty agenda. Status is `complete` or `partial` (shown in More → Settings).
- **Warm now, display later:** the server decides who may be downloaded (`BookingAttendancePolicy::warmPhone` / `warmEmergencyContact`, `BookingPersonAccess::mayWarm`). A lead and an eligible attendee may warm each other’s emergency contact the evening before; an attendee may warm an attending non-lead manager’s phone, not their emergency details. Each contact section carries `visible_from` / `visible_until`, and the offline UI withholds values (no checkbox, no `tel:` link) outside them — emergency opens at local midnight on the start date without reconnecting. Online display windows and team-manager rules are unchanged; managers have no start gate but still expire at the end of the last day.
- **Local US-58:** per viewer, person and section, 30 minutes from the device acknowledgement. Confirming offline stores the grant and a minimal audit event (no contact values) in one transaction before revealing. Events sync to `POST /m/data/acknowledgements` with their own id, device time and device `now`; the server stores them idempotently at the adjusted original time, so a late sync never becomes a fresh grant. Online form acknowledgements are mirrored locally with their real expiry; server grants are never prefetched.
- **Viewer isolation:** every page stamps the signed-in viewer into `localStorage` (`mobile.viewer`, blank when signed out) via `partials.browser-icons`. A change — including signing out on the full site or losing the session — clears private snapshots and grants and tells other tabs. Unsent audit events survive and flush only when the same person signs in again on this device.
- **Writes:** none offline. Respond and acknowledgement forms are disabled when an online screen loses its connection; on reconnect a real `/m/api/ok` probe for the same viewer reconciles data and reloads the screen before actions return.
- **Limits:** a safeguard against accidental early or late viewing, not a GDPR guarantee. Anyone with access to browser storage can read warmed values, and an offline device clock is not authoritative. Remote revocation is only seen on reconnect.

## Rollout

Auto-switch is built behind `mobile.auto_switch` and stays off until the product owner releases it with `MOBILE_AUTO_SWITCH=true` in production. Until then members reach `/m` deliberately (URL, bookmark, Open app). The equivalence map, Open on mobile site and More full-site exits work either way.

## Local phone testing

| Approach | When it works | Limits |
| --- | --- | --- |
| **LAN HTTP** (`http://$(ipconfig getifaddr en0)/…`) | Layout, tabs, Filament hops, most online `/m` UI | Not a secure context — SW / install / offline usually won’t register on a phone |
| **HTTPS tunnel** (e.g. cloudflared) | Full PWA: SW, install, offline slice | Point `APP_URL` / trust proxies / Vite at the public URL when assets break |
| **mkcert + LAN HTTPS** | Same as tunnel without Cloudflare | Local CA on the phone is fiddly |

**Practical split:** en0 for online screens; cloudflared (or equivalent) for offline, Add to Home Screen and the service worker. Production deploy is optional for product-owner iteration.

## Beyond MVP — tiered cache and write outbox

Design kept from the earlier Filament-layer note so on-the-day work does not paint us into a corner. Schedule with rollcall/debrief / directory slices, not MVP.

### Priority surfaces (on the day)

**Read:** today’s bookings; attendees + contacts ([US-18](stories/US-18-lead-instructor-contact-access.md) / [US-19](stories/US-19-participant-lead-contact-access.md) + [US-58](stories/US-58-personal-data-viewing-acknowledgement.md)); quals and keys ([US-52](stories/US-52-lead-instructor-session-roster.md)); tasks, related bookings, comments ([US-22](stories/US-22-task-management.md), [US-37](stories/US-37-related-bookings-multi-day.md), [US-40](stories/US-40-booking-commenting-threads.md)). Tap-through from a warmed booking fetches `/m/data/tasks/{id}` from each booking task row’s `data_url` and stores the task snapshot by id, kept while a parent booking is still in the today/tomorrow horizon. See [Task screen](#task-screen).

**Online write:** rollcall (`ConfirmAttendanceAction`) and debrief (`CompleteDebriefAction`) are available on `/m`. **Offline write:** delayed flush and consolidation of differing pending PATCHes remain future work.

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

**US-58 offline:** built for guest-list people — see [Offline read design](#offline-read-design-today-and-tomorrow). Do **not** prefetch acknowledgement rows. Record acknowledgements **locally** (per-person / per-section / 30 minutes), gate Contact PII on that local record, and **sync acknowledgements out** when signal returns. If offline with no local ack (or expired), acknowledge again.

### Snapshot retention

- Offline read warms guest-list people for bookings in the **today and tomorrow** horizon (booking timezone), and holds values back until each section’s display window opens. The whole-team directory below still waits for a booking **spanning today**.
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

- **Prefer existing phone-fit Filament UX on** `/m`**:** when building mobile screens, check Member widgets, booking rows, badges, and palette colours first; reuse or extract rather than inventing a second look. Do not port Filament resource tables into `/m` — use stacked lists / push screens instead.
- **Client time is a sync norm:** offline-originated events that order, expire, or conflict should carry device event time **and** send device `now` on each sync/flush for a device–server delta.
- Prefer invokable Actions (or similar domain services) for attendance, debrief, and other on-the-day mutations; avoid Filament-only side effects a sync path cannot reuse.
- Prefer merge-friendly write shapes (per-attendee marks with client timestamps) over “replace entire form state” where possible.
- Avoid baking critical on-the-day data only into Livewire ephemeral state.
- Keep Contact PII behind US-58 and calendar-day windows. Keep directory / roster / contact tiers separable.
- Prefer progressive enhancement on booking / today’s schedule surfaces rather than desktop-only dense tables for the same jobs.
- When changing rollcall “add person” search or team-member listing, prefer shapes that could back a prefetchable directory snapshot (stable ids, name, avatar, team scope).
- Prefer snapshot-friendly Support builders; expect ongoing domain extraction so Filament and `/m` stay thin over shared domain.

## Formal stories

The MVP is [US-98 Mobile Phone App (PWA)](stories/US-98-mobile-phone-app.md) (done). [US-99 Lead Instructor on the Day](stories/US-99-lead-instructor-on-the-day.md) tracks the lead's journey across both clients. Add new stories for After MVP work as it is scheduled.
