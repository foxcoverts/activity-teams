/**
 * IndexedDB layout for offline `/m` data. `audit` holds unsent US-58 acknowledgement
 * events and is the only store that survives a viewer change; the rest are private to
 * the current viewer. Keep the inline guard in `partials/browser-icons` in step.
 */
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

export const PRIVATE_STORES = ['meta', 'agenda', 'bookings', 'people', 'tasks', 'grants'];

export type StoreOp = { type: 'put', store: string, value: Record<string, any> } | { type: 'delete', store: string, key: string } | { type: 'clear', store: string };
export type StoreGuard = { generation?: number, requires?: Array<{ store: string, key: string }> };
export type Store = { get(store: string, key: string): Promise<any>, getAll(store: string): Promise<any[]>, batch(ops: StoreOp[], guard?: StoreGuard | null): Promise<boolean>, };
