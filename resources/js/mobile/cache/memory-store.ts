import { STORES } from './schema.js';
import type { Store, StoreName, StoreRecords } from './schema.js';

/**
 * In-memory Store with the same guarded, all-or-nothing batch semantics as the IndexedDB
 * adapter. Used by tests (happy-dom has no IndexedDB).
 */
export function createMemoryStore(options: { failBatches?: boolean } = {}): Store & {
    dump<K extends StoreName>(store: K): StoreRecords[K][];
    failBatches: boolean;
} {
    const data = new Map<StoreName, Map<string, StoreRecords[StoreName]>>(
        (Object.keys(STORES) as StoreName[]).map((name) => [name, new Map()]),
    );
    const clone = <T>(value: T): T => structuredClone(value);

    const records = (store: StoreName) => {
        const map = data.get(store);

        if (!map) {
            throw new Error(`Unknown store ${store}`);
        }

        return map;
    };

    return {
        failBatches: options.failBatches ?? false,
        get(store, key) {
            const value = records(store).get(key);

            return Promise.resolve(value === undefined ? undefined : clone(value) as StoreRecords[typeof store]);
        },
        getAll(store) {
            return Promise.resolve([...records(store).values()].map((value) => clone(value)) as StoreRecords[typeof store][]);
        },
        batch(ops, guard = null) {
            if (this.failBatches) {
                return Promise.reject(new Error('Storage failure'));
            }

            if (guard?.generation !== undefined) {
                const generation = records('meta').get('generation');
                const current = generation && 'value' in generation ? generation.value : 0;

                if ((current ?? 0) !== guard.generation) {
                    return Promise.resolve(false);
                }
            }

            for (const required of guard?.requires ?? []) {
                if (!records(required.store).has(required.key)) {
                    return Promise.resolve(false);
                }
            }

            for (const op of ops) {
                const store = records(op.store);

                if (op.type === 'put') {
                    const keyPath = STORES[op.store];
                    const key = op.value[keyPath as keyof typeof op.value];
                    store.set(String(key), clone(op.value));
                } else if (op.type === 'delete') {
                    store.delete(op.key);
                } else {
                    store.clear();
                }
            }

            return Promise.resolve(true);
        },
        dump(store) {
            return [...records(store).values()].map((value) => clone(value) as StoreRecords[typeof store]);
        },
    };
}
