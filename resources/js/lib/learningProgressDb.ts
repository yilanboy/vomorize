import {
    calculateNextQuizProgress,
    computeLevelProgressData,
    computeLevelsProgressMap,
    determineLocalGroupStatus,
    findNextReadyReviewGroup,
    type NextReadyReviewGroupMatch,
    type QuizResultInput,
} from '@/lib/srsProgress';
import type {
    GroupProgressSummary,
    LevelGroupsProgressData,
    LevelProgressSummaryItem,
    LocalLearningProgress,
} from '@/types/learning';

const DB_NAME = 'vomorize';
const STORE_NAME = 'learning_progress';

type CacheMap = Map<number, LocalLearningProgress>;

let dbPromise: Promise<IDBDatabase | null> | null = null;
let cache: CacheMap | null = null;
let hydratePromise: Promise<CacheMap | null> | null = null;
let cacheGen = 0;
let pendingWrites = 0;

function invalidateCache(): void {
    cache = null;
    hydratePromise = null;
    cacheGen++;
}

function openDatabase(): Promise<IDBDatabase | null> {
    if (typeof window === 'undefined' || !window.indexedDB) {
        return Promise.resolve(null);
    }
    if (dbPromise) {
        return dbPromise;
    }

    let req: IDBOpenDBRequest;
    try {
        req = window.indexedDB.open(DB_NAME, 1);
    } catch {
        return Promise.resolve(null);
    }

    const promise = new Promise<IDBDatabase | null>((resolve) => {
        const reset = () => {
            if (dbPromise === promise) {
                dbPromise = null;
                invalidateCache();
            }
        };
        const fail = () => {
            reset();
            resolve(null);
        };
        req.onupgradeneeded = () => {
            const db = req.result;
            if (!db.objectStoreNames.contains(STORE_NAME)) {
                db.createObjectStore(STORE_NAME, { keyPath: 'group_id' });
            }
        };
        req.onsuccess = () => {
            const db = req.result;
            db.onclose = reset;
            db.onversionchange = () => {
                db.close();
                reset();
            };
            resolve(db);
        };
        req.onerror = fail;
        req.onblocked = fail;
    });

    return (dbPromise = promise);
}

async function withStore<T>(
    mode: IDBTransactionMode,
    fallback: T,
    run: (
        store: IDBObjectStore,
        tx: IDBTransaction,
        resolve: (value: T) => void,
    ) => void,
): Promise<T> {
    const db = await openDatabase();
    if (!db) {
        return fallback;
    }

    const isWrite = mode === 'readwrite';
    if (isWrite) {
        pendingWrites++;
    }

    return new Promise<T>((resolve) => {
        let done = false;
        const finish = (value: T, failed = false) => {
            if (done) {
                return;
            }
            done = true;
            if (isWrite) {
                pendingWrites--;
                cacheGen++;
                if (failed) {
                    invalidateCache();
                }
            }
            resolve(value);
        };
        try {
            const tx = db.transaction(STORE_NAME, mode);
            tx.onerror = () => finish(fallback, true);
            tx.onabort = () => finish(fallback, true);
            run(tx.objectStore(STORE_NAME), tx, (v) => finish(v, false));
        } catch {
            dbPromise = null;
            invalidateCache();
            finish(fallback, true);
        }
    });
}

function hydrateCache(): Promise<CacheMap | null> {
    if (cache) {
        return Promise.resolve(cache);
    }
    if (hydratePromise) {
        return hydratePromise;
    }

    const startGen = cacheGen;
    const promise = withStore<LocalLearningProgress[] | null>(
        'readonly',
        null,
        (store, _tx, resolve) => {
            const req = store.getAll();
            req.onsuccess = () =>
                resolve(
                    (req.result as LocalLearningProgress[] | undefined) ?? [],
                );
            req.onerror = () => resolve(null);
        },
    ).then((records) => {
        if (hydratePromise === promise) {
            hydratePromise = null;
        }
        if (!records) {
            return null;
        }
        const next: CacheMap = new Map();
        for (const r of records) {
            next.set(r.group_id, { ...r });
        }
        if (startGen === cacheGen && pendingWrites === 0) {
            cache = next;
        }
        return next;
    });

    return (hydratePromise = promise);
}

export const learningProgressDb = {
    async getGroupSummary(
        groupId: number,
        now: Date = new Date(),
    ): Promise<GroupProgressSummary> {
        const record = (await hydrateCache())?.get(groupId);
        return determineLocalGroupStatus(record, now);
    },

    async getLevelsSummary(
        levels: { id: number; groups_count: number }[],
    ): Promise<Record<number, LevelProgressSummaryItem> | null> {
        const state = await hydrateCache();
        if (!state || state.size === 0) {
            return null;
        }
        return computeLevelsProgressMap(Array.from(state.values()), levels);
    },

    async getLevelSummary(
        levelId: number,
        groupsCount: number,
        now: Date = new Date(),
    ): Promise<LevelGroupsProgressData | null> {
        const state = await hydrateCache();
        if (!state) {
            return null;
        }
        const records: LocalLearningProgress[] = [];
        for (const r of state.values()) {
            if (r.level_id === levelId) {
                records.push(r);
            }
        }
        return records.length > 0
            ? computeLevelProgressData(records, groupsCount, now)
            : null;
    },

    async getPassedGroupIds(): Promise<number[]> {
        const state = await hydrateCache();
        if (!state) {
            return [];
        }
        const ids: number[] = [];
        for (const r of state.values()) {
            if (r.stage >= 1) {
                ids.push(r.group_id);
            }
        }
        return ids;
    },

    async getNextReadyReviewGroup(
        excludeGroupId: number,
        now: Date = new Date(),
    ): Promise<NextReadyReviewGroupMatch | null> {
        const state = await hydrateCache();
        if (!state || state.size === 0) {
            return null;
        }
        return findNextReadyReviewGroup(
            Array.from(state.values()),
            excludeGroupId,
            now,
        );
    },

    async recordQuizResult(
        input: QuizResultInput,
    ): Promise<GroupProgressSummary> {
        const now = input.now ?? new Date();
        const normalized = { ...input, now };
        const fallback = calculateNextQuizProgress(null, normalized);
        const saved = await withStore(
            'readwrite',
            fallback,
            (store, tx, resolve) => {
                let updated = fallback;
                const req = store.get(normalized.groupId);
                req.onsuccess = () => {
                    try {
                        updated = calculateNextQuizProgress(
                            req.result as LocalLearningProgress | undefined,
                            normalized,
                        );
                        store.put(updated);
                    } catch {
                        tx.abort();
                    }
                };
                tx.oncomplete = () => {
                    if (cache) {
                        cache.set(updated.group_id, { ...updated });
                    }
                    resolve({ ...updated });
                };
            },
        );
        return determineLocalGroupStatus(saved, now);
    },

    async getGroupProgress(
        groupId: number,
    ): Promise<LocalLearningProgress | null> {
        const rec = (await hydrateCache())?.get(groupId);
        return rec ? { ...rec } : null;
    },

    async getAllProgress(): Promise<LocalLearningProgress[]> {
        const state = await hydrateCache();
        return state ? Array.from(state.values(), (r) => ({ ...r })) : [];
    },

    async count(): Promise<number> {
        return (await hydrateCache())?.size ?? 0;
    },

    async saveMany(records: LocalLearningProgress[]): Promise<number> {
        if (records.length === 0) {
            return 0;
        }
        const copies = records.map((r) => ({ ...r }));
        return withStore('readwrite', 0, (store, tx, resolve) => {
            for (const r of copies) {
                store.put(r);
            }
            tx.oncomplete = () => {
                if (cache) {
                    for (const r of copies) {
                        cache.set(r.group_id, { ...r });
                    }
                }
                resolve(copies.length);
            };
        });
    },

    async clearAllProgress(): Promise<void> {
        return withStore('readwrite', undefined, (store, tx, resolve) => {
            store.clear();
            tx.oncomplete = () => {
                cache?.clear();
                resolve(undefined);
            };
        });
    },
};
