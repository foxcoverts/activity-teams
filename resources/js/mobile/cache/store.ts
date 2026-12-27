import {
    parseAgendaRow,
    parseAuditEvent,
    parseBookingDetail,
    parseGrantRecord,
    parseMetaRecord,
    parseStoredPerson,
    parseTaskSnapshot,
} from './payloads.js';
import { DB_NAME, DB_VERSION, STORES } from './schema.js';
import type { Store, StoreName, StoreRecords } from './schema.js';

function parseStoreRow<K extends StoreName>(store: K, value: unknown): StoreRecords[K] | undefined;
function parseStoreRow(store: StoreName, value: unknown): StoreRecords[StoreName] | undefined {
    if (value === undefined) {
        return undefined;
    }

    switch (store) {
        case 'meta':
            return parseMetaRecord(value) ?? undefined;
        case 'agenda':
            return parseAgendaRow(value) ?? undefined;
        case 'bookings':
            return parseBookingDetail(value) ?? undefined;
        case 'people':
            return parseStoredPerson(value) ?? undefined;
        case 'tasks':
            return parseTaskSnapshot(value) ?? undefined;
        case 'grants':
            return parseGrantRecord(value) ?? undefined;
        case 'audit':
            return parseAuditEvent(value) ?? undefined;
        default:
            return undefined;
    }
}

function settle<T>(request: IDBRequest<T>): Promise<T> {
    return new Promise((resolve, reject) => {
        request.onsuccess = () => { resolve(request.result); };
        request.onerror = () => { reject(request.error ?? new Error('IndexedDB request failed')); };
    });
}

/**
 * Open the offline database. Rejects when IndexedDB is unavailable (private mode, old
 * browsers); callers keep the online UI working without it.
 */
export function openStore(factory: IDBFactory | null | undefined = globalThis.indexedDB): Promise<Store> {
    return new Promise((resolve, reject) => {
        if (factory == null) {
            reject(new Error('IndexedDB unavailable'));

            return;
        }

        const request = factory.open(DB_NAME, DB_VERSION);

        request.onupgradeneeded = () => {
            const db = request.result;

            for (const [name, keyPath] of Object.entries(STORES)) {
                if (!db.objectStoreNames.contains(name)) {
                    db.createObjectStore(name, { keyPath });
                }
            }
        };
        request.onblocked = () => { reject(new Error('IndexedDB upgrade blocked')); };
        request.onerror = () => { reject(request.error ?? new Error('IndexedDB open failed')); };
        request.onsuccess = () => {
            const db = request.result;
            db.onversionchange = () => { db.close(); };
            resolve(wrap(db));
        };
    });
}

function wrap(db: IDBDatabase): Store {
    return {
        async get<K extends StoreName>(store: K, key: string): Promise<StoreRecords[K] | undefined> {
            const row: unknown = await settle(db.transaction(store).objectStore(store).get(key));

            return parseStoreRow(store, row);
        },
        async getAll<K extends StoreName>(store: K): Promise<StoreRecords[K][]> {
            const rows: unknown = await settle(db.transaction(store).objectStore(store).getAll());

            if (!Array.isArray(rows)) {
                return [];
            }

            return rows.flatMap((row) => {
                const parsed = parseStoreRow(store, row);

                return parsed === undefined ? [] : [parsed];
            });
        },
        batch(ops, guard = null) {
            return new Promise((resolve, reject) => {
                const names = new Set(ops.map((op) => op.store));

                if (guard) {
                    if (guard.generation !== undefined) {
                        names.add('meta');
                    }
                    (guard.requires ?? []).forEach((required) => names.add(required.store));
                }

                if (names.size === 0) {
                    resolve(true);

                    return;
                }

                const tx = db.transaction([...names], 'readwrite');
                let refused = false;

                tx.oncomplete = () => { resolve(!refused); };
                tx.onabort = () => {
                    if (refused) {
                        resolve(false);

                        return;
                    }

                    reject(tx.error ?? new Error('IndexedDB transaction aborted'));
                };

                const apply = () => {
                    for (const op of ops) {
                        const store = tx.objectStore(op.store);

                        if (op.type === 'put') {
                            store.put(op.value);
                        } else if (op.type === 'delete') {
                            store.delete(op.key);
                        } else {
                            store.clear();
                        }
                    }
                };

                const checks: { store: StoreName, key: string, test: (row: unknown) => boolean }[] = [];

                if (guard?.generation !== undefined) {
                    checks.push({
                        store: 'meta',
                        key: 'generation',
                        test: (row) => (parseMetaRecord(row)?.value ?? 0) === guard.generation,
                    });
                }

                for (const required of guard?.requires ?? []) {
                    checks.push({ ...required, test: (row) => row !== undefined });
                }

                if (checks.length === 0) {
                    apply();

                    return;
                }

                let pending = checks.length;
                let passed = true;

                for (const check of checks) {
                    const request = tx.objectStore(check.store).get(check.key);

                    request.onsuccess = () => {
                        passed = passed && check.test(request.result);
                        pending -= 1;

                        if (pending > 0) {
                            return;
                        }

                        if (passed) {
                            apply();
                        } else {
                            refused = true;
                            tx.abort();
                        }
                    };
                }
            });
        },
    };
}
