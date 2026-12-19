import { DB_NAME, DB_VERSION, STORES } from './schema.js';

/**
 * @param {IDBRequest} request
 */
function settle(request) {
    return new Promise((resolve, reject) => {
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

/**
 * Open the offline database. Rejects when IndexedDB is unavailable (private mode, old
 * browsers); callers keep the online UI working without it.
 *
 * @param {IDBFactory | undefined} factory
 * @returns {Promise<import('./schema.js').Store>}
 */
export function openStore(factory = globalThis.indexedDB) {
    return new Promise((resolve, reject) => {
        if (!factory) {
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
        request.onblocked = () => reject(new Error('IndexedDB upgrade blocked'));
        request.onerror = () => reject(request.error);
        request.onsuccess = () => {
            const db = request.result;
            db.onversionchange = () => db.close();
            resolve(wrap(db));
        };
    });
}

/**
 * @param {IDBDatabase} db
 * @returns {import('./schema.js').Store}
 */
function wrap(db) {
    return {
        get: (store, key) => settle(db.transaction(store).objectStore(store).get(key)),
        getAll: (store) => settle(db.transaction(store).objectStore(store).getAll()),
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

                tx.oncomplete = () => resolve(!refused);
                tx.onabort = () => (refused ? resolve(false) : reject(tx.error));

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

                const checks = [];

                if (guard?.generation !== undefined) {
                    checks.push({ store: 'meta', key: 'generation', test: (row) => (row?.value ?? 0) === guard.generation });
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
