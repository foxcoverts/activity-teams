# Project Filament conventions

These rules are specific to this application and take precedence over the general Filament guidance in `SKILL.md`.

## Filament actions on Livewire components

On Livewire components that use `InteractsWithActions`, Filament resolves mounted actions by method name after each request. `Action::make('assign')` must be returned from `assignAction()` (or a method literally named `assign`). Nested actions in an `ActionGroup` follow the same rule. A mismatch (for example `Action::make('assignTask')` on `assignAction()`) renders the trigger but clicks do nothing. Prefer `BookingTasks` / `TaskAssigneePanel` as the naming pattern, and cover new panel actions with `callAction` / `mountAction` tests.

## Application Palette

Use `App\Support\Palette` for semantic colors in Filament components and status enums instead of hard-coded Filament color names or `Color` constants:

- `Palette::positive()` for affirmative or confirmed states (green).
- `Palette::destructive()` for negative, cancellation, or removal states (red).
- `Palette::uncertain()` for tentative or undecided states (amber).
- `Palette::neutral()` for present but undecided or informational states (gray).
- `Palette::manager()` for team-manager identity (sky).

Use the palette method that matches the meaning of the UI, not merely its appearance. If a reusable semantic color is needed and none fits, extend `Palette` with a clearly named method rather than adding a one-off color. The panel's primary color is configured separately.

## Filament icons

Prefer icons in this order:

1. **Heroicon** (`Filament\Support\Icons\Heroicon`) whenever a suitable glyph exists. Use outlined vs solid the way neighbouring Filament code already does.
2. **Lucide** (`mallardduck/blade-lucide-icons`, Blade name `lucide-{name}`) only when Heroicons has no suitable glyph. Pass that string to `->icon()` / `HasIcon::getIcon()`.
3. Do not add further icon packages without approval. Do not migrate existing Heroicons to Lucide, and do not replace Filament chrome icons.

## Filament UI Conventions

- **Navigation within a group:** keep items alphabetical by navigation label. When adding or renaming an item, renumber that group's `navigationSort` values densely from 1 so the order stays alphabetical (e.g. Teams **Setup**: Activities, Equipment sets, Venues). Nested items under a parent (e.g. Debriefs under Bookings) stay with their parent and do not reshuffle siblings in the parent group. Ungrouped items such as dashboards keep their existing negative sorts outside this rule. Ungrouped Teams top nav: **Overview** (team dashboard), then **Manager** (managers only), then cross-panel **Home**. Teams **Manage** is alphabetical (Keys, Members, Reports). Teams group order is feature-gated **Merchandise** (Shop flag; hubs **Items**→**Suppliers**, **Orders**→**Backorders**/**Goods-in**/**History**/**Picking**, **Shop**→**Basket**), then **Manage**, then **Setup**, then **Admin**.
- When an enum is shown in Filament, implement `HasLabel`; add `HasColor` and `HasIcon` when they help distinguish values. Return translated labels, semantic colors from `App\Support\Palette`, and icons following the Filament icons hierarchy. Apply this when the enum is in scope rather than restyling unrelated enums. `BookingStatus` is the pattern: confirmed is green with a check circle, tentative is yellow with a question-mark circle, and cancelled is red with an x circle. Accreditation, membership role, attendee status, and the permit, qualification, and task enums from [climbing-team pull 303](https://github.com/foxcoverts/climbing-team/pull/303) are the reference.
- **Form select options:** for backed enums with meaningful icons, use `App\Filament\Support\Forms\EnumSelect` as in `EnumSelect::make('weather')->options(WeatherCondition::class)`. Pass the enum class directly, not a closure or a second mapping. `HasLabel`, `HasIcon` and optional `HasColor` provide the text, icon and semantic icon colour in both the dropdown and selected value. Never rely on colour or icons alone. Keep plain selects where icons add nothing. Enum options load with the form; enabling label search on icon options uses Livewire so searches match text, not SVG markup.
- **Team colour:** use `App\Filament\Support\Forms\BrandColorSelect`. Options show the rounded ui-avatars swatch and colour name; search matches the colour name, not the image markup.
- **Table filters:** use `App\Filament\Support\Tables\EnumSelectFilter::make('status')->options(BookingStatus::class)` for the same enums. Use `onlyCases([...])` to limit the choices. Keep pills in Filament’s **Active filters** row: one removable indicator per filter, with individually coloured icons for multiple selections.
- **Person table filters:** use `App\Filament\Support\Tables\PersonFilter` for relationship filters that pick a person. Options reuse `PersonSelect` avatar + name labels; the active-filter pill shows the person’s name.
- **Team pickers:** use `App\Filament\Support\Forms\TeamSelect` and `App\Filament\Support\Tables\TeamFilter`. Options show a rounded team mark and name; search matches the team name, not the image markup. The active-filter pill shows the team name. Static `id => name` options still render the mark.
- **Team identity:** Filament tables, infolists, and news team links use `TeamColumn` / `TeamEntry` (rounded mark + name) rather than brand-colour badges. Member bookings and tasks lists use `TeamColumn` with `->heading(false)` so the mark stands alone and the team name is the tooltip. A person who belongs to several teams uses `TeamStackedColumn`. Widget and `/m` chip rows stay chips.
- **Grouped enum options:** both components accept `->groupedOptions(['__empty' => __('None'), __('Team') => MembershipRole::class, __('System') => AccountRole::class])` (Admin Users → Roles). Keep backing values and standalone option keys unique across groups. Grouped fields submit scalar values, not enum cases.
- Use **Remove**, **Remove selected**, and **Removed** in user-facing actions that take related records off a parent. Keep Filament's detach/dissociate action types and existing localized wording overrides; do not restore relationship jargon in labels, modal copy, or notifications.
- **Forms and infolists:** on resource pages, multi-section layouts, and other bare form surfaces, every field lives in a `Section` with `->icon(…)->columns(1)->columnSpanFull()`. Do not leave fields on Filament’s default multi-column schema. **More than one root section is allowed** when the groups are distinct; do not collapse everything into a single wrap. Pattern: Member (one section), User (**User** and **Access** as siblings), and the booking **form and infolist** (`BookingResource`; the member booking view uses the same infolist section). Booking sections also set `iconColor` from the status enum. **Short or simple action modals** skip the section chrome when a section would only wrap the whole form without adding useful grouping, and put the icon on the modal header via `->modalIcon(…)` instead — equipment set create/edit group and set modals are the pattern. Keep sections when the modal has distinct groups that benefit from them.
- **Repeaters / grouped fields:** stack inner fields unless a true side-by-side pair is required. The booking form’s fused start/end schedule groups are the example of that exception; Keys and Locks have no such pair.
- **Empty values:** prefer hiding blank infolist entries over `->placeholder('-')`. Use `->hidden(...)` or `->visible(...)` with a positive statement of intent in the closure (e.g. `->hidden(fn (Venue $record): bool => empty($record->location->addressArray()))`), not a negated condition on the other helper.
- **`hidden` / `visible`:** pick the helper whose closure reads as an affirmative reason — hide when empty, show when the user may edit, and so on. Avoid `->visible(fn (…) => ! …)` / `->hidden(fn (…) => ! …)` when the other helper would state the same rule positively.
- **Selects that mix a special destination with people:** keep the special option visually separate (ungrouped or its own group) and wrap the people in an optgroup, as Pass does for cupboard vs Members.
- **Required selects with a default:** use `->selectablePlaceholder(false)` so the empty “Select an option” row is not shown. Booking activity/venue selects and merchandise availability / VAT are the pattern. Keep the placeholder when the field is optional or has no default (the member must choose).
- **Dashboard widget meta:** item rows on member/team dashboard widgets use **chips only** for due time, priority, team, venue, and similar meta. Do not mix Filament badges into that chip row. Colour a chip with `get_color_css_variables(...)` and the palette/`HasColor` colour when it needs semantic colour (priority, team brand). Filament badges stay on tables, forms, infolists, and section chrome — not in widget chip rows.
- **`recordTitleAttribute`:** prefer `protected static ?string $recordTitleAttribute` on the resource. Filament’s `configureTable()` already applies it, so do not repeat the same attribute on `table()` / `*Table::configure`. Relation managers keep their own title-attribute wiring. When already editing a resource table that restates the resource attribute, drop the redundant table call — do not open files only to strip these.
- **Shared schemas:** when splitting or editing resource form / infolist / table classes, check whether another panel already has the same schema. If the fields and layout match (or should), prefer one shared class under a neutral namespace such as `App\Filament\Venues` (`VenueLocationSchema`, `VenueInfolist`) over parallel panel copies. Keep panel-only differences in the resource or a thin wrapper; do not share when behaviour meaningfully diverges.
- **Shared resource tables:** when Admin and Teams (or other panels) would otherwise duplicate the same columns and row shape, prefer one shared table class and keep panel-specific filters, record actions, and toolbar actions on each resource’s `table()` (compose after `SomeTable::configure($table)`). Do not force a share when the columns or row behaviour already diverge — separate `*Table` classes are fine then (Venues is the example).
- **Boy scout:** when already working in an area, bring nearby code up to the standards that apply there; do not open unrelated files only to clean them. Known cases: Filament forms/infolists already being changed → this layout and required-select placeholders; resource tables already being changed → drop a redundant `->recordTitleAttribute(...)` that matches the resource; test files already being changed → drop discarded-copy `assertDontSee` scaffolding (see [`testing.md`](testing.md)) and replace deprecated Filament test helpers (e.g. `*InfolistAction*` / `*TableAction*` → `TestAction::make(...)`) flagged by IDE diagnostics.
- **Setup catalog tables:** put model `description` / `notes` on the primary name/title column via `->description(...)`, not as a sibling column. Documents and Tasks are the reference; Admin Activities and Venues follow the same pattern. Keep operational notes (e.g. Logbook) as their own column when they are the row’s content, not setup metadata.
- **Textarea submit shortcut:** when a Filament action modal (or similar panel form) includes a `Textarea` where submitting from the keyboard is useful, wire `App\Filament\Support\SubmitsOnModEnter::attributes()` via `extraAlpineAttributes` so Cmd/Ctrl+Enter submits the enclosing form while plain Enter keeps newlines. Prefer that helper over one-off Alpine. Do not use it where Enter already means send (booking comments use Enter / Shift+Enter).

## Public form pages

Pages that use `layouts.filament-form` (mail-preference links from email and similar token or signed-out forms) are not Filament panel schemas. That layout loads CDN Tailwind without `@tailwindcss/forms`, so a class like `border-slate-300` with no `border` or padding renders as a naked native control. Invitation create-account uses Filament `SimplePage` with `ContactFields` like profile and annual confirm.

Style those controls with the shared Blade components, not ad-hoc input classes:

- `x-form.input` for text, email, and password fields (`rounded border`, `px-3 py-2`)
- `x-form.select` for selects (`appearance-none`, `pl-3 pr-10`, chevron)

Labels are `block text-sm font-medium`. Helper copy is `text-sm` or `text-xs font-normal` and does not replace a visible field border. When adding a public form on this layout, reuse the components. Do not invent a third set of input classes. Filament panel pages keep using Filament fields.
