/**
 * Hand-written `/m/data` and IndexedDB shapes, matching `App\Support\Mobile` presenters.
 * Parse `unknown` at fetch and storage boundaries; do not assert JSON bodies.
 */

export type ChipTone = Record<string, string>;

export interface Viewer {
    id: string;
}

export interface Directions {
    google?: string;
    apple?: string;
    waze?: string;
}

export interface SharePayload {
    title?: string;
    url?: string;
    calendar_url?: string | null;
    email_invite_url?: string | null;
}

export interface AgendaRow {
    id: string;
    title?: string;
    context?: string | null;
    start_at?: string;
    end_at?: string;
    timezone?: string | null;
    warm_from?: unknown;
    retain_until?: unknown;
    data_url: string;
    url?: string;
    filament_url?: string;
    day_key?: string;
    day_label?: string;
    time_label?: string;
    venue_name?: string | null;
    team_name?: string | null;
    team_chip?: ChipTone | null;
    status?: string;
    status_label?: string;
    status_chip?: ChipTone | null;
    is_tentative?: boolean;
    is_lead?: boolean;
    lead_chip?: ChipTone | null;
    attendance?: string | null;
    attendance_label?: string | null;
    attendance_chip?: ChipTone | null;
    attendance_bar?: string | null;
}

export interface GuestRow {
    id: string;
    name?: string;
    avatar_url?: string | null;
    status?: string | null;
    status_label?: string | null;
    guest?: boolean;
    under_18?: boolean;
    is_parent?: boolean;
    qualified?: boolean;
    key_badge?: unknown;
    can_open?: boolean;
    can_warm?: boolean;
    url?: string;
    snapshot_url?: string;
}

export interface GuestGroup {
    key?: string;
    label?: string;
    open?: boolean;
    people?: GuestRow[];
}

export interface GuestList {
    groups?: GuestGroup[];
    show_qualified?: boolean;
    show_keys?: boolean;
}

export interface BookingTaskRow {
    id: string;
    summary?: string;
    overdue?: boolean;
    overdue_tone?: ChipTone | null;
    priority?: number | string;
    priority_label?: string;
    priority_icon?: unknown;
    priority_color?: unknown;
    priority_tone?: ChipTone | null;
    assignee_name?: string | null;
    assignee_avatar_url?: string | null;
    assigned_to_viewer?: boolean;
    can_complete?: boolean;
    complete_url?: string;
    url?: string;
    data_url: string;
    can_warm?: boolean;
}

export interface BookingTasks {
    summary?: string;
    open?: boolean;
    items?: BookingTaskRow[];
}

export interface RelatedBookings {
    summary?: string;
    hidden_past_count?: number;
    items?: { id?: string, label?: string, url?: string, past?: boolean }[];
}

export interface KeysToday {
    summary?: string;
    missing?: boolean;
    count?: number;
    people?: {
        id?: string;
        name?: string;
        avatar_url?: string | null;
        url?: string | null;
        can_open?: boolean;
        can_warm?: boolean;
        status?: string;
        status_label?: string;
        keys_label?: string;
    }[];
}

export interface WeatherDay {
    condition?: string;
    condition_label?: string;
    tone?: ChipTone | null;
    date?: string;
    day_label?: string | null;
    temperature?: string;
}

export interface WeatherPayload {
    days?: WeatherDay[];
    attribution_url?: string;
    attribution_label?: string;
}

export interface TimelinePayload {
    summary?: string;
    items?: { id?: string, when_label?: string, html?: string }[];
}

export interface DebriefPayload {
    summary?: string;
    hours?: string;
    participant_count?: number | string;
    weather_label?: string | null;
    notes?: string | null;
    equipment?: string[];
    completed_at_label?: string;
    completed_by_name?: string | null;
    completed_by_avatar_url?: string | null;
    completed_by_role?: string | null;
}

export interface CommentItem {
    id?: string;
    author?: string;
    avatar_url?: string | null;
    body_html?: string;
    when?: string;
    when_iso?: string;
    when_full?: string;
    state?: string;
    trashed?: boolean;
    is_manager?: boolean;
    is_lead?: boolean;
    is_assignee?: boolean;
    manager_tone?: ChipTone | null;
    lead_tone?: ChipTone | null;
    assignee_tone?: ChipTone | null;
}

export interface CommentThread {
    summary?: string;
    summary_short?: string;
    can_post?: boolean;
    page_url?: string;
    post_url?: string;
    items?: CommentItem[];
}

export interface OwnResponse {
    status?: string;
    sentence?: string;
}

export type BookingDetail = AgendaRow & {
    when_label?: string;
    audience_name?: string | null;
    group_name?: string | null;
    location_name?: string | null;
    address_lines?: string[];
    directions?: Directions | null;
    notes_html?: string | null;
    lead_instructor_name?: string | null;
    lead_instructor_avatar_url?: string | null;
    lead_instructor_notes_html?: string | null;
    status_tone?: ChipTone | null;
    can_see_guest_list?: boolean;
    guest_list?: GuestList | null;
    is_past?: boolean;
    can_respond?: boolean;
    responses?: { value?: string, label?: string }[];
    own_response?: OwnResponse | null;
    keys_today?: KeysToday | null;
    debrief?: DebriefPayload | null;
    share?: SharePayload | null;
    comments?: CommentThread | null;
    tasks?: BookingTasks | null;
    related_bookings?: RelatedBookings | null;
    weather?: WeatherPayload | null;
    timeline?: TimelinePayload | null;
    saved_at?: number;
};

export interface ContactSection {
    visible_from?: unknown;
    visible_until?: unknown;
    value?: string | null;
    on_file?: boolean;
    name?: string | null;
    phone?: string | null;
}

export interface PersonContact {
    phone?: ContactSection | null;
    emergency?: ContactSection | null;
    is_manager?: boolean;
    leaders_url?: string | null;
}

export interface QualificationCard {
    type?: string;
    summary?: string;
    expires?: string | null;
    expires_label?: string;
    expires_class?: string;
    fields?: { label?: string, value?: string }[];
}

export interface PersonQualifications {
    relevant?: QualificationCard[];
    other?: QualificationCard[];
}

export interface PersonKeys {
    rings?: { name?: string, keys?: string[] }[];
}

export interface PersonSnapshot {
    booking_id: string;
    id: string;
    key?: string;
    name?: string;
    avatar_url?: string | null;
    status?: string | null;
    status_label?: string | null;
    status_tone?: ChipTone | null;
    lead_tone?: ChipTone | null;
    guest?: boolean;
    under_18?: boolean;
    is_parent?: boolean;
    is_lead?: boolean;
    retain_until?: unknown;
    qualifications?: PersonQualifications | null;
    keys?: PersonKeys | null;
    contact?: PersonContact | null;
    saved_at?: number;
}

export type StoredPerson = PersonSnapshot & {
    key: string;
};

export interface TaskSnapshot {
    id: string;
    url?: string;
    data_url?: string;
    summary?: string;
    notes_html?: string | null;
    status?: string;
    status_label?: string;
    status_tone?: ChipTone | null;
    priority?: number | string;
    priority_label?: string;
    priority_tone?: ChipTone | null;
    overdue?: boolean;
    due_label?: string | null;
    started_label?: string | null;
    completed_label?: string | null;
    location_name?: string | null;
    address_lines?: string[];
    directions?: Directions | null;
    team_name?: string | null;
    team_chip?: ChipTone | null;
    assignee_name?: string | null;
    assignee_avatar_url?: string | null;
    own_response?: string | null;
    own_response_label?: string | null;
    own_response_tone?: ChipTone | null;
    can_respond?: boolean;
    can_complete?: boolean;
    share?: SharePayload | null;
    comments?: CommentThread | null;
    related_bookings?: RelatedBookings | null;
    parent_booking_ids?: string[];
    saved_at?: number;
}

export interface MetaRecord {
    key: string;
    value: unknown;
}

export interface WarmMeta {
    status?: string;
    at?: number;
    bookings?: number;
    people?: number;
}

export interface GrantRecord {
    key: string;
    viewer: string;
    subject_id: string;
    section: string;
    granted_at: number;
    expires_at: number;
}

export interface AuditEvent {
    id: string;
    viewer: string;
    booking_id: string;
    subject_id: string;
    section: string;
    acknowledged_at: string;
}

export interface InboxNotification {
    id: string;
    title?: string;
    context?: string | null;
    body?: string | null;
    unread?: boolean;
    created_at?: string | null;
    when_label?: string | null;
    open_url?: string;
    destination_url?: string | null;
    resolved_url?: string | null;
    opens_on_mobile?: boolean;
}

export interface InboxPayload {
    notifications: InboxNotification[];
    unread_count: number;
    unread_label: string | null;
}

export interface AgendaPayload {
    viewer: Viewer;
    generated_at?: string;
    bookings: AgendaRow[];
}

export interface BookingPayload {
    viewer: Viewer;
    generated_at?: string;
    booking: BookingDetail;
}

export interface PersonPayload {
    viewer: Viewer;
    generated_at?: string;
    person: PersonSnapshot;
}

export interface TaskPayload {
    viewer: Viewer;
    generated_at?: string;
    task: TaskSnapshot;
}

export interface ProbePayload {
    viewer: Viewer;
    csrf_token: string;
}

export interface SyncResult {
    id: string;
    status?: string;
}

export interface SyncPayload {
    results: SyncResult[];
}

export function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

export function asString(value: unknown): string | null {
    if (typeof value === 'string' && value !== '') {
        return value;
    }

    if (typeof value === 'number' && Number.isFinite(value)) {
        return String(value);
    }

    return null;
}

function optionalString(value: unknown): string | undefined {
    return typeof value === 'string' ? value : undefined;
}

function optionalNullableString(value: unknown): string | null | undefined {
    if (value === null) {
        return null;
    }

    return typeof value === 'string' ? value : undefined;
}

function optionalBoolean(value: unknown): boolean | undefined {
    return typeof value === 'boolean' ? value : undefined;
}

function optionalNumber(value: unknown): number | undefined {
    return typeof value === 'number' && Number.isFinite(value) ? value : undefined;
}

function stringList(value: unknown): string[] | undefined {
    if (!Array.isArray(value)) {
        return undefined;
    }

    return value.filter((item): item is string => typeof item === 'string');
}

export function parseChipTone(value: unknown): ChipTone | null | undefined {
    if (value === null) {
        return null;
    }

    if (!isRecord(value)) {
        return undefined;
    }

    const tone: ChipTone = {};

    for (const [key, item] of Object.entries(value)) {
        if (typeof item === 'string') {
            tone[key] = item;
        }
    }

    return tone;
}

function viewerOf(value: unknown): Viewer | null {
    if (!isRecord(value)) {
        return null;
    }

    const id = asString(value.id);

    return id === null ? null : { id };
}

export function viewerIdOf(payload: unknown): string {
    if (!isRecord(payload)) {
        return '';
    }

    return viewerOf(payload.viewer)?.id ?? '';
}

function parseDirections(value: unknown): Directions | null | undefined {
    if (value === null) {
        return null;
    }

    if (!isRecord(value)) {
        return undefined;
    }

    return {
        google: optionalString(value.google),
        apple: optionalString(value.apple),
        waze: optionalString(value.waze),
    };
}

function parseShare(value: unknown): SharePayload | null | undefined {
    if (value === null) {
        return null;
    }

    if (!isRecord(value)) {
        return undefined;
    }

    return {
        title: optionalString(value.title),
        url: optionalString(value.url),
        calendar_url: optionalNullableString(value.calendar_url),
        email_invite_url: optionalNullableString(value.email_invite_url),
    };
}

function parseGuestRow(value: unknown): GuestRow | null {
    if (!isRecord(value)) {
        return null;
    }

    const id = asString(value.id);

    if (id === null) {
        return null;
    }

    return {
        id,
        name: optionalString(value.name),
        avatar_url: optionalNullableString(value.avatar_url),
        status: optionalNullableString(value.status),
        status_label: optionalNullableString(value.status_label),
        guest: optionalBoolean(value.guest),
        under_18: optionalBoolean(value.under_18),
        is_parent: optionalBoolean(value.is_parent),
        qualified: optionalBoolean(value.qualified),
        key_badge: value.key_badge,
        can_open: optionalBoolean(value.can_open),
        can_warm: optionalBoolean(value.can_warm),
        url: optionalString(value.url),
        snapshot_url: optionalString(value.snapshot_url),
    };
}

function parseGuestList(value: unknown): GuestList | null | undefined {
    if (value === null) {
        return null;
    }

    if (!isRecord(value)) {
        return undefined;
    }

    const groups = Array.isArray(value.groups)
        ? value.groups.flatMap((group) => {
            if (!isRecord(group)) {
                return [];
            }

            const people = Array.isArray(group.people)
                ? group.people.map(parseGuestRow).filter((row): row is GuestRow => row !== null)
                : undefined;

            return [{
                key: optionalString(group.key),
                label: optionalString(group.label),
                open: optionalBoolean(group.open),
                people,
            }];
        })
        : undefined;

    return {
        groups,
        show_qualified: optionalBoolean(value.show_qualified),
        show_keys: optionalBoolean(value.show_keys),
    };
}

function parseBookingTaskRow(value: unknown): BookingTaskRow | null {
    if (!isRecord(value)) {
        return null;
    }

    const id = asString(value.id);
    const dataUrl = typeof value.data_url === 'string' ? value.data_url : '';

    if (id === null) {
        return null;
    }

    return {
        id,
        summary: optionalString(value.summary),
        overdue: optionalBoolean(value.overdue),
        overdue_tone: parseChipTone(value.overdue_tone),
        priority: typeof value.priority === 'number' || typeof value.priority === 'string' ? value.priority : undefined,
        priority_label: optionalString(value.priority_label),
        priority_icon: value.priority_icon,
        priority_color: value.priority_color,
        priority_tone: parseChipTone(value.priority_tone),
        assignee_name: optionalNullableString(value.assignee_name),
        assignee_avatar_url: optionalNullableString(value.assignee_avatar_url),
        assigned_to_viewer: optionalBoolean(value.assigned_to_viewer),
        can_complete: optionalBoolean(value.can_complete),
        complete_url: optionalString(value.complete_url),
        url: optionalString(value.url),
        data_url: dataUrl,
        can_warm: optionalBoolean(value.can_warm),
    };
}

function parseBookingTasks(value: unknown): BookingTasks | null | undefined {
    if (value === null) {
        return null;
    }

    if (!isRecord(value)) {
        return undefined;
    }

    return {
        summary: optionalString(value.summary),
        open: optionalBoolean(value.open),
        items: Array.isArray(value.items)
            ? value.items.map(parseBookingTaskRow).filter((row): row is BookingTaskRow => row !== null)
            : undefined,
    };
}

function parseRelatedBookings(value: unknown): RelatedBookings | null | undefined {
    if (value === null) {
        return null;
    }

    if (!isRecord(value)) {
        return undefined;
    }

    return {
        summary: optionalString(value.summary),
        hidden_past_count: optionalNumber(value.hidden_past_count),
        items: Array.isArray(value.items)
            ? value.items.flatMap((item) => {
                if (!isRecord(item)) {
                    return [];
                }

                return [{
                    id: asString(item.id) ?? undefined,
                    label: optionalString(item.label),
                    url: optionalString(item.url),
                    past: optionalBoolean(item.past),
                }];
            })
            : undefined,
    };
}

function parseKeysToday(value: unknown): KeysToday | null | undefined {
    if (value === null) {
        return null;
    }

    if (!isRecord(value)) {
        return undefined;
    }

    return {
        summary: optionalString(value.summary),
        missing: optionalBoolean(value.missing),
        count: optionalNumber(value.count),
        people: Array.isArray(value.people)
            ? value.people.flatMap((person) => {
                if (!isRecord(person)) {
                    return [];
                }

                return [{
                    id: asString(person.id) ?? undefined,
                    name: optionalString(person.name),
                    avatar_url: optionalNullableString(person.avatar_url),
                    url: optionalNullableString(person.url),
                    can_open: optionalBoolean(person.can_open),
                    can_warm: optionalBoolean(person.can_warm),
                    status: optionalString(person.status),
                    status_label: optionalString(person.status_label),
                    keys_label: optionalString(person.keys_label),
                }];
            })
            : undefined,
    };
}

function parseWeather(value: unknown): WeatherPayload | null | undefined {
    if (value === null) {
        return null;
    }

    if (!isRecord(value)) {
        return undefined;
    }

    return {
        days: Array.isArray(value.days)
            ? value.days.flatMap((day) => {
                if (!isRecord(day)) {
                    return [];
                }

                return [{
                    condition: optionalString(day.condition),
                    condition_label: optionalString(day.condition_label),
                    tone: parseChipTone(day.tone),
                    date: optionalString(day.date),
                    day_label: optionalNullableString(day.day_label),
                    temperature: optionalString(day.temperature),
                }];
            })
            : undefined,
        attribution_url: optionalString(value.attribution_url),
        attribution_label: optionalString(value.attribution_label),
    };
}

function parseTimeline(value: unknown): TimelinePayload | null | undefined {
    if (value === null) {
        return null;
    }

    if (!isRecord(value)) {
        return undefined;
    }

    return {
        summary: optionalString(value.summary),
        items: Array.isArray(value.items)
            ? value.items.flatMap((item) => {
                if (!isRecord(item)) {
                    return [];
                }

                return [{
                    id: asString(item.id) ?? undefined,
                    when_label: optionalString(item.when_label),
                    html: optionalString(item.html),
                }];
            })
            : undefined,
    };
}

function parseDebrief(value: unknown): DebriefPayload | null | undefined {
    if (value === null) {
        return null;
    }

    if (!isRecord(value)) {
        return undefined;
    }

    return {
        summary: optionalString(value.summary),
        hours: optionalString(value.hours),
        participant_count: typeof value.participant_count === 'number' || typeof value.participant_count === 'string'
            ? value.participant_count
            : undefined,
        weather_label: optionalNullableString(value.weather_label),
        notes: optionalNullableString(value.notes),
        equipment: stringList(value.equipment),
        completed_at_label: optionalString(value.completed_at_label),
        completed_by_name: optionalNullableString(value.completed_by_name),
        completed_by_avatar_url: optionalNullableString(value.completed_by_avatar_url),
        completed_by_role: optionalNullableString(value.completed_by_role),
    };
}

function parseCommentItem(value: unknown): CommentItem | null {
    if (!isRecord(value)) {
        return null;
    }

    return {
        id: asString(value.id) ?? undefined,
        author: optionalString(value.author),
        avatar_url: optionalNullableString(value.avatar_url),
        body_html: optionalString(value.body_html),
        when: optionalString(value.when),
        when_iso: optionalString(value.when_iso),
        when_full: optionalString(value.when_full),
        state: optionalString(value.state),
        trashed: optionalBoolean(value.trashed),
        is_manager: optionalBoolean(value.is_manager),
        is_lead: optionalBoolean(value.is_lead),
        is_assignee: optionalBoolean(value.is_assignee),
        manager_tone: parseChipTone(value.manager_tone),
        lead_tone: parseChipTone(value.lead_tone),
        assignee_tone: parseChipTone(value.assignee_tone),
    };
}

function parseComments(value: unknown): CommentThread | null | undefined {
    if (value === null) {
        return null;
    }

    if (!isRecord(value)) {
        return undefined;
    }

    return {
        summary: optionalString(value.summary),
        summary_short: optionalString(value.summary_short),
        can_post: optionalBoolean(value.can_post),
        page_url: optionalString(value.page_url),
        post_url: optionalString(value.post_url),
        items: Array.isArray(value.items)
            ? value.items.map(parseCommentItem).filter((item): item is CommentItem => item !== null)
            : undefined,
    };
}

function parseOwnResponse(value: unknown): OwnResponse | null | undefined {
    if (value === null) {
        return null;
    }

    if (!isRecord(value)) {
        return undefined;
    }

    return {
        status: optionalString(value.status),
        sentence: optionalString(value.sentence),
    };
}

function parseContactSection(value: unknown): ContactSection | null | undefined {
    if (value === null) {
        return null;
    }

    if (!isRecord(value)) {
        return undefined;
    }

    return {
        visible_from: value.visible_from,
        visible_until: value.visible_until,
        value: optionalNullableString(value.value),
        on_file: optionalBoolean(value.on_file),
        name: optionalNullableString(value.name),
        phone: optionalNullableString(value.phone),
    };
}

function parsePersonContact(value: unknown): PersonContact | null | undefined {
    if (value === null) {
        return null;
    }

    if (!isRecord(value)) {
        return undefined;
    }

    return {
        phone: parseContactSection(value.phone),
        emergency: parseContactSection(value.emergency),
        is_manager: optionalBoolean(value.is_manager),
        leaders_url: optionalNullableString(value.leaders_url),
    };
}

function parseQualificationCard(value: unknown): QualificationCard | null {
    if (!isRecord(value)) {
        return null;
    }

    return {
        type: optionalString(value.type),
        summary: optionalString(value.summary),
        expires: optionalNullableString(value.expires),
        expires_label: optionalString(value.expires_label),
        expires_class: optionalString(value.expires_class),
        fields: Array.isArray(value.fields)
            ? value.fields.flatMap((field) => {
                if (!isRecord(field)) {
                    return [];
                }

                return [{
                    label: optionalString(field.label),
                    value: optionalString(field.value),
                }];
            })
            : undefined,
    };
}

function parseQualifications(value: unknown): PersonQualifications | null | undefined {
    if (value === null) {
        return null;
    }

    if (!isRecord(value)) {
        return undefined;
    }

    return {
        relevant: Array.isArray(value.relevant)
            ? value.relevant.map(parseQualificationCard).filter((item): item is QualificationCard => item !== null)
            : undefined,
        other: Array.isArray(value.other)
            ? value.other.map(parseQualificationCard).filter((item): item is QualificationCard => item !== null)
            : undefined,
    };
}

function parsePersonKeys(value: unknown): PersonKeys | null | undefined {
    if (value === null) {
        return null;
    }

    if (!isRecord(value)) {
        return undefined;
    }

    return {
        rings: Array.isArray(value.rings)
            ? value.rings.flatMap((ring) => {
                if (!isRecord(ring)) {
                    return [];
                }

                return [{
                    name: optionalString(ring.name),
                    keys: stringList(ring.keys),
                }];
            })
            : undefined,
    };
}

export function parseAgendaRow(value: unknown): AgendaRow | null {
    if (!isRecord(value)) {
        return null;
    }

    const id = asString(value.id);
    const dataUrl = typeof value.data_url === 'string' ? value.data_url : '';

    if (id === null) {
        return null;
    }

    return {
        id,
        title: optionalString(value.title),
        context: optionalNullableString(value.context),
        start_at: optionalString(value.start_at),
        end_at: optionalString(value.end_at),
        timezone: optionalNullableString(value.timezone),
        warm_from: value.warm_from,
        retain_until: value.retain_until,
        data_url: dataUrl,
        url: optionalString(value.url),
        filament_url: optionalString(value.filament_url),
        day_key: optionalString(value.day_key),
        day_label: optionalString(value.day_label),
        time_label: optionalString(value.time_label),
        venue_name: optionalNullableString(value.venue_name),
        team_name: optionalNullableString(value.team_name),
        team_chip: parseChipTone(value.team_chip),
        status: optionalString(value.status),
        status_label: optionalString(value.status_label),
        status_chip: parseChipTone(value.status_chip),
        is_tentative: optionalBoolean(value.is_tentative),
        is_lead: optionalBoolean(value.is_lead),
        lead_chip: parseChipTone(value.lead_chip),
        attendance: optionalNullableString(value.attendance),
        attendance_label: optionalNullableString(value.attendance_label),
        attendance_chip: parseChipTone(value.attendance_chip),
        attendance_bar: optionalNullableString(value.attendance_bar),
    };
}

export function parseBookingDetail(value: unknown): BookingDetail | null {
    const row = parseAgendaRow(value);

    if (row === null || !isRecord(value)) {
        return null;
    }

    return {
        ...row,
        when_label: optionalString(value.when_label),
        audience_name: optionalNullableString(value.audience_name),
        group_name: optionalNullableString(value.group_name),
        location_name: optionalNullableString(value.location_name),
        address_lines: stringList(value.address_lines),
        directions: parseDirections(value.directions),
        notes_html: optionalNullableString(value.notes_html),
        lead_instructor_name: optionalNullableString(value.lead_instructor_name),
        lead_instructor_avatar_url: optionalNullableString(value.lead_instructor_avatar_url),
        lead_instructor_notes_html: optionalNullableString(value.lead_instructor_notes_html),
        status_tone: parseChipTone(value.status_tone),
        can_see_guest_list: optionalBoolean(value.can_see_guest_list),
        guest_list: parseGuestList(value.guest_list),
        is_past: optionalBoolean(value.is_past),
        can_respond: optionalBoolean(value.can_respond),
        responses: Array.isArray(value.responses)
            ? value.responses.flatMap((item) => {
                if (!isRecord(item)) {
                    return [];
                }

                return [{
                    value: optionalString(item.value),
                    label: optionalString(item.label),
                }];
            })
            : undefined,
        own_response: parseOwnResponse(value.own_response),
        keys_today: parseKeysToday(value.keys_today),
        debrief: parseDebrief(value.debrief),
        share: parseShare(value.share),
        comments: parseComments(value.comments),
        tasks: parseBookingTasks(value.tasks),
        related_bookings: parseRelatedBookings(value.related_bookings),
        weather: parseWeather(value.weather),
        timeline: parseTimeline(value.timeline),
        saved_at: optionalNumber(value.saved_at),
    };
}

export function parsePersonSnapshot(value: unknown): PersonSnapshot | null {
    if (!isRecord(value)) {
        return null;
    }

    const id = asString(value.id);
    const bookingId = asString(value.booking_id);

    if (id === null || bookingId === null) {
        return null;
    }

    return {
        booking_id: bookingId,
        id,
        key: optionalString(value.key),
        name: optionalString(value.name),
        avatar_url: optionalNullableString(value.avatar_url),
        status: optionalNullableString(value.status),
        status_label: optionalNullableString(value.status_label),
        status_tone: parseChipTone(value.status_tone),
        lead_tone: parseChipTone(value.lead_tone),
        guest: optionalBoolean(value.guest),
        under_18: optionalBoolean(value.under_18),
        is_parent: optionalBoolean(value.is_parent),
        is_lead: optionalBoolean(value.is_lead),
        retain_until: value.retain_until,
        qualifications: parseQualifications(value.qualifications),
        keys: parsePersonKeys(value.keys),
        contact: parsePersonContact(value.contact),
        saved_at: optionalNumber(value.saved_at),
    };
}

export function parseStoredPerson(value: unknown): StoredPerson | null {
    const person = parsePersonSnapshot(value);

    if (person === null || typeof person.key !== 'string' || person.key === '') {
        return null;
    }

    return { ...person, key: person.key };
}

export function parseTaskSnapshot(value: unknown): TaskSnapshot | null {
    if (!isRecord(value)) {
        return null;
    }

    const id = asString(value.id);

    if (id === null) {
        return null;
    }

    return {
        id,
        url: optionalString(value.url),
        data_url: optionalString(value.data_url),
        summary: optionalString(value.summary),
        notes_html: optionalNullableString(value.notes_html),
        status: optionalString(value.status),
        status_label: optionalString(value.status_label),
        status_tone: parseChipTone(value.status_tone),
        priority: typeof value.priority === 'number' || typeof value.priority === 'string' ? value.priority : undefined,
        priority_label: optionalString(value.priority_label),
        priority_tone: parseChipTone(value.priority_tone),
        overdue: optionalBoolean(value.overdue),
        due_label: optionalNullableString(value.due_label),
        started_label: optionalNullableString(value.started_label),
        completed_label: optionalNullableString(value.completed_label),
        location_name: optionalNullableString(value.location_name),
        address_lines: stringList(value.address_lines),
        directions: parseDirections(value.directions),
        team_name: optionalNullableString(value.team_name),
        team_chip: parseChipTone(value.team_chip),
        assignee_name: optionalNullableString(value.assignee_name),
        assignee_avatar_url: optionalNullableString(value.assignee_avatar_url),
        own_response: optionalNullableString(value.own_response),
        own_response_label: optionalNullableString(value.own_response_label),
        own_response_tone: parseChipTone(value.own_response_tone),
        can_respond: optionalBoolean(value.can_respond),
        can_complete: optionalBoolean(value.can_complete),
        share: parseShare(value.share),
        comments: parseComments(value.comments),
        related_bookings: parseRelatedBookings(value.related_bookings),
        parent_booking_ids: Array.isArray(value.parent_booking_ids)
            ? value.parent_booking_ids.map((item) => String(item))
            : undefined,
        saved_at: optionalNumber(value.saved_at),
    };
}

function parseInboxNotification(value: unknown): InboxNotification | null {
    if (!isRecord(value)) {
        return null;
    }

    const id = asString(value.id);

    if (id === null) {
        return null;
    }

    return {
        id,
        title: optionalString(value.title),
        context: optionalNullableString(value.context),
        body: optionalNullableString(value.body),
        unread: optionalBoolean(value.unread),
        created_at: optionalNullableString(value.created_at),
        when_label: optionalNullableString(value.when_label),
        open_url: optionalString(value.open_url),
        destination_url: optionalNullableString(value.destination_url),
        resolved_url: optionalNullableString(value.resolved_url),
        opens_on_mobile: optionalBoolean(value.opens_on_mobile),
    };
}

export function parseInboxPayload(value: unknown): InboxPayload | null {
    if (!isRecord(value) || !Array.isArray(value.notifications)) {
        return null;
    }

    const unreadCount = optionalNumber(value.unread_count);

    if (unreadCount === undefined) {
        return null;
    }

    return {
        notifications: value.notifications.map(parseInboxNotification).filter((row): row is InboxNotification => row !== null),
        unread_count: unreadCount,
        unread_label: optionalNullableString(value.unread_label) ?? null,
    };
}

export function parseAgendaPayload(value: unknown): AgendaPayload | null {
    if (!isRecord(value)) {
        return null;
    }

    const viewer = viewerOf(value.viewer);

    if (viewer === null || !Array.isArray(value.bookings)) {
        return null;
    }

    return {
        viewer,
        generated_at: optionalString(value.generated_at),
        bookings: value.bookings.map(parseAgendaRow).filter((row): row is AgendaRow => row !== null),
    };
}

export function parseBookingPayload(value: unknown): BookingPayload | null {
    if (!isRecord(value)) {
        return null;
    }

    const viewer = viewerOf(value.viewer);
    const booking = parseBookingDetail(value.booking);

    if (viewer === null || booking === null) {
        return null;
    }

    return {
        viewer,
        generated_at: optionalString(value.generated_at),
        booking,
    };
}

export function parsePersonPayload(value: unknown): PersonPayload | null {
    if (!isRecord(value)) {
        return null;
    }

    const viewer = viewerOf(value.viewer);
    const person = parsePersonSnapshot(value.person);

    if (viewer === null || person === null) {
        return null;
    }

    return {
        viewer,
        generated_at: optionalString(value.generated_at),
        person,
    };
}

export function parseTaskPayload(value: unknown): TaskPayload | null {
    if (!isRecord(value)) {
        return null;
    }

    const viewer = viewerOf(value.viewer);
    const task = parseTaskSnapshot(value.task);

    if (viewer === null || task === null) {
        return null;
    }

    return {
        viewer,
        generated_at: optionalString(value.generated_at),
        task,
    };
}

export function parseProbePayload(value: unknown): ProbePayload | null {
    if (!isRecord(value)) {
        return null;
    }

    const viewer = viewerOf(value.viewer);

    if (viewer === null || typeof value.csrf_token !== 'string') {
        return null;
    }

    return { viewer, csrf_token: value.csrf_token };
}

export function parseSyncPayload(value: unknown): SyncPayload {
    if (!isRecord(value) || !Array.isArray(value.results)) {
        return { results: [] };
    }

    return {
        results: value.results.flatMap((item) => {
            if (!isRecord(item)) {
                return [];
            }

            const id = asString(item.id);

            return id === null ? [] : [{ id, status: optionalString(item.status) }];
        }),
    };
}

export function parseMetaRecord(value: unknown): MetaRecord | null {
    if (!isRecord(value) || typeof value.key !== 'string') {
        return null;
    }

    return { key: value.key, value: value.value };
}

export function parseWarmMeta(value: unknown): WarmMeta | null {
    if (!isRecord(value)) {
        return null;
    }

    return {
        status: optionalString(value.status),
        at: optionalNumber(value.at),
        bookings: optionalNumber(value.bookings),
        people: optionalNumber(value.people),
    };
}

export function parseGrantRecord(value: unknown): GrantRecord | null {
    if (!isRecord(value) || typeof value.key !== 'string') {
        return null;
    }

    const viewer = asString(value.viewer);
    const subjectId = asString(value.subject_id);

    if (viewer === null || subjectId === null || typeof value.section !== 'string') {
        return null;
    }

    if (typeof value.granted_at !== 'number' || typeof value.expires_at !== 'number') {
        return null;
    }

    return {
        key: value.key,
        viewer,
        subject_id: subjectId,
        section: value.section,
        granted_at: value.granted_at,
        expires_at: value.expires_at,
    };
}

export function parseAuditEvent(value: unknown): AuditEvent | null {
    if (!isRecord(value)) {
        return null;
    }

    const id = asString(value.id);
    const viewer = asString(value.viewer);
    const bookingId = asString(value.booking_id);
    const subjectId = asString(value.subject_id);

    if (id === null || viewer === null || bookingId === null || subjectId === null) {
        return null;
    }

    if (typeof value.section !== 'string' || typeof value.acknowledged_at !== 'string') {
        return null;
    }

    return {
        id,
        viewer,
        booking_id: bookingId,
        subject_id: subjectId,
        section: value.section,
        acknowledged_at: value.acknowledged_at,
    };
}

