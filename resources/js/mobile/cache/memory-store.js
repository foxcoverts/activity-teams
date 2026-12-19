import { STORES } from './schema.js';

/**
 * In-memory Store with the same guarded, all-or-nothing batch semantics as the IndexedDB
 * adapter. Used by tests (happy-dom has no IndexedDB).
 *
 * @param {{ failBatches?: boolean }} options
 * @returns {import('./schema.js').Store & { dump(store: string): any[], failBatches: boolean }}
 */
export function createMemoryStore(options = {}) {
    const data = new Map(Object.keys(STORES).map((name) => [name, new Map()]));
    const clone = (value) => (value === undefined ? undefined : structuredClone(value));

    return {
        failBatches: options.failBatches ?? false,
        async get(store, key) {
            return clone(data.get(store).get(key));
        },
        async getAll(store) {
            return [...data.get(store).values()].map(clone);
        },
        async batch(ops, guard = null) {
            if (this.failBatches) {
                throw new Error('Storage failure');
            }

            if (guard?.generation !== undefined && (data.get('meta').get('generation')?.value ?? 0) !== guard.generation) {
                return false;
            }

            for (const required of guard?.requires ?? []) {
                if (!data.get(required.store).has(required.key)) {
                    return false;
                }
            }

            for (const op of ops) {
                const store = data.get(op.store);

                if (op.type === 'put') {
                    store.set(op.value[STORES[op.store]], clone(op.value));
                } else if (op.type === 'delete') {
                    store.delete(op.key);
                } else {
                    store.clear();
                }
            }

            return true;
        },
        dump(store) {
            return [...data.get(store).values()].map(clone);
        },
    };
}
