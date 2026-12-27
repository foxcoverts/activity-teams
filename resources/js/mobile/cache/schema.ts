/**
 * IndexedDB layout for offline `/m` data. `audit` holds unsent US-58 acknowledgement
 * events and is the only store that survives a viewer change; the rest are private to
 * the current viewer. Keep the inline guard in `partials/browser-icons` in step.
 */
import type {
    AgendaRow,
    AuditEvent,
    BookingDetail,
    GrantRecord,
    MetaRecord,
    StoredPerson,
    TaskSnapshot,
} from './payloads.js';

export const DB_NAME = 'activity-teams-mobile';
export const DB_VERSION = 2;

export const STORES = ({
    meta: 'key',
    agenda: 'id',
    bookings: 'id',
    people: 'key',
    tasks: 'id',
    grants: 'key',
    audit: 'id',
}) as const;

export type StoreName = keyof typeof STORES;

export const PRIVATE_STORES: StoreName[] = ['meta', 'agenda', 'bookings', 'people', 'tasks', 'grants'];

export interface StoreRecords {
    meta: MetaRecord;
    agenda: AgendaRow;
    bookings: BookingDetail;
    people: StoredPerson;
    tasks: TaskSnapshot;
    grants: GrantRecord;
    audit: AuditEvent;
}

export type StoredRecord = StoreRecords[StoreName];

export type StoreOp = {
    [K in StoreName]:
        | { type: 'put', store: K, value: StoreRecords[K] }
        | { type: 'delete', store: K, key: string }
        | { type: 'clear', store: K };
}[StoreName];

export interface StoreGuard { generation?: number, requires?: { store: StoreName, key: string }[] }

export interface Store {
    get<K extends StoreName>(store: K, key: string): Promise<StoreRecords[K] | undefined>;
    getAll<K extends StoreName>(store: K): Promise<StoreRecords[K][]>;
    batch(ops: StoreOp[], guard?: StoreGuard | null): Promise<boolean>;
}
