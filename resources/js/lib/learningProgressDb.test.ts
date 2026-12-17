import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import {
    calculateNextQuizProgress,
    computeLevelProgressData,
    computeLevelsProgressMap,
    configureSrsRules,
    determineLocalGroupStatus,
} from '@/lib/srsProgress';
import type { LocalLearningProgress, SrsRules } from '@/types/learning';

const TEST_SRS_RULES: SrsRules = {
    stage_unstarted: 0,
    stage_mastered: 6,
    pass_threshold_default: 80,
    pass_threshold_mastered: 90,
    stage_cooldown_hours: {
        1: 24,
        2: 48,
        3: 96,
        4: 192,
        5: 384,
        6: null,
    },
    stage_failure_cooldown_hours: {
        1: null,
        2: 24,
        3: 24,
        4: 48,
        5: 48,
        6: 96,
    },
};

async function loadLearningProgressDb() {
    const { configureSrsRules: configureFreshRules } =
        await import('@/lib/srsProgress');
    configureFreshRules(TEST_SRS_RULES);
    return import('@/lib/learningProgressDb');
}

const NOW = new Date('2026-11-19T12:00:00.000Z');

function makeRecord(
    overrides: Partial<LocalLearningProgress> = {},
): LocalLearningProgress {
    return {
        group_id: 1,
        level_id: 1,
        stage: 1,
        last_score: 90,
        last_reviewed_at: '2026-11-18T12:00:00.000Z',
        next_review_at: null,
        ...overrides,
    };
}

function createRng(seed: number): () => number {
    let state = seed >>> 0;

    return () => {
        state = (1664525 * state + 1013904223) >>> 0;
        return state / 0x100000000;
    };
}

interface MockDbInstance {
    objectStoreNames: { contains: (name: string) => boolean };
    onclose: (() => void) | null;
    onversionchange: (() => void) | null;
    closed: boolean;
    close: () => void;
    createObjectStore: (
        name: string,
        opts?: { keyPath?: string },
    ) => {
        createIndex: (name: string, keyPath: string, opts?: unknown) => void;
    };
    transaction: (storeName: string, mode: IDBTransactionMode) => unknown;
}

function createMockIndexedDb() {
    const storeData = new Map<number, LocalLearningProgress>();
    const activeDbs: MockDbInstance[] = [];

    let writeTail: Promise<void> = Promise.resolve();
    let heldCompleteResolver: (() => void) | null = null;

    const metrics = {
        openCount: 0,
        readTxCount: 0,
        writeTxCount: 0,
        get totalTxCount() {
            return this.readTxCount + this.writeTxCount;
        },
        reset() {
            this.openCount = 0;
            this.readTxCount = 0;
            this.writeTxCount = 0;
        },
    };

    const faults = {
        throwOnOpen: false,
        failNextOpen: false,
        blockNextOpen: false,
        abortNextWrite: false,
        errorNextWrite: false,
        throwOnTransaction: false,
        holdNextWriteComplete: false,
        ioDelayMs: 0,
    };

    const waitIo = (): Promise<void> =>
        faults.ioDelayMs > 0
            ? new Promise((r) => setTimeout(r, faults.ioDelayMs))
            : Promise.resolve();

    const clone = (r: LocalLearningProgress): LocalLearningProgress => ({
        ...r,
    });

    const indexedDB = {
        open(_name: string, _version: number) {
            metrics.openCount++;
            if (faults.throwOnOpen) {
                faults.throwOnOpen = false;
                throw new DOMException('Simulated open throw', 'SecurityError');
            }

            const req: Record<string, unknown> = {
                result: null,
                onupgradeneeded: null,
                onsuccess: null,
                onerror: null,
                onblocked: null,
            };

            queueMicrotask(() => {
                if (faults.blockNextOpen) {
                    faults.blockNextOpen = false;
                    (req.onblocked as (() => void) | null)?.();
                    return;
                }
                if (faults.failNextOpen) {
                    faults.failNextOpen = false;
                    (req.onerror as (() => void) | null)?.();
                    return;
                }

                const db: MockDbInstance = {
                    objectStoreNames: { contains: () => false },
                    onclose: null,
                    onversionchange: null,
                    closed: false,
                    close() {
                        this.closed = true;
                    },
                    createObjectStore() {
                        return { createIndex() {} };
                    },
                    transaction(_storeName: string, mode: IDBTransactionMode) {
                        if (db.closed || faults.throwOnTransaction) {
                            faults.throwOnTransaction = false;
                            throw new DOMException(
                                'Connection closed',
                                'InvalidStateError',
                            );
                        }

                        if (mode === 'readwrite') {
                            metrics.writeTxCount++;
                        } else {
                            metrics.readTxCount++;
                        }

                        const tx: Record<string, unknown> = {
                            oncomplete: null,
                            onerror: null,
                            onabort: null,
                            aborted: false,
                            abort() {
                                tx.aborted = true;
                            },
                            objectStore() {
                                return store;
                            },
                        };

                        const ops: Array<() => void> = [];
                        let snapshot: Map<
                            number,
                            LocalLearningProgress
                        > | null = null;

                        const store = {
                            get(key: number) {
                                const opReq: Record<string, unknown> = {
                                    result: undefined,
                                    onsuccess: null,
                                    onerror: null,
                                };
                                ops.push(() => {
                                    const found = storeData.get(key);
                                    opReq.result = found
                                        ? clone(found)
                                        : undefined;
                                    (
                                        opReq.onsuccess as (() => void) | null
                                    )?.();
                                });
                                return opReq;
                            },
                            getAll() {
                                const opReq: Record<string, unknown> = {
                                    result: undefined,
                                    onsuccess: null,
                                    onerror: null,
                                };
                                ops.push(() => {
                                    opReq.result = Array.from(
                                        storeData.values(),
                                        clone,
                                    );
                                    (
                                        opReq.onsuccess as (() => void) | null
                                    )?.();
                                });
                                return opReq;
                            },
                            put(record: LocalLearningProgress) {
                                const copy = clone(record);
                                ops.push(() => {
                                    storeData.set(copy.group_id, copy);
                                });
                            },
                            clear() {
                                ops.push(() => {
                                    storeData.clear();
                                });
                            },
                            count() {
                                const opReq: Record<string, unknown> = {
                                    result: 0,
                                    onsuccess: null,
                                    onerror: null,
                                };
                                ops.push(() => {
                                    opReq.result = storeData.size;
                                    (
                                        opReq.onsuccess as (() => void) | null
                                    )?.();
                                });
                                return opReq;
                            },
                        };

                        const runTx = async () => {
                            await waitIo();
                            if (mode === 'readwrite') {
                                snapshot = new Map(
                                    Array.from(
                                        storeData.entries(),
                                        ([k, v]) => [k, clone(v)],
                                    ),
                                );
                            }

                            for (let i = 0; i < ops.length; i++) {
                                if (tx.aborted) {
                                    break;
                                }
                                ops[i]();
                            }

                            const shouldAbort =
                                Boolean(tx.aborted) ||
                                (mode === 'readwrite' && faults.abortNextWrite);
                            const shouldError =
                                mode === 'readwrite' && faults.errorNextWrite;

                            if (mode === 'readwrite') {
                                faults.abortNextWrite = false;
                                faults.errorNextWrite = false;
                            }

                            if (shouldAbort || shouldError) {
                                if (snapshot) {
                                    storeData.clear();
                                    for (const [k, v] of snapshot) {
                                        storeData.set(k, v);
                                    }
                                }
                                await Promise.resolve();
                                if (shouldAbort) {
                                    (tx.onabort as (() => void) | null)?.();
                                } else {
                                    (tx.onerror as (() => void) | null)?.();
                                }
                                return;
                            }

                            await new Promise<void>((r) => setTimeout(r, 0));
                            if (
                                mode === 'readwrite' &&
                                faults.holdNextWriteComplete
                            ) {
                                faults.holdNextWriteComplete = false;
                                await new Promise<void>((r) => {
                                    heldCompleteResolver = r;
                                });
                            }
                            (tx.oncomplete as (() => void) | null)?.();
                        };

                        if (mode === 'readwrite') {
                            writeTail = writeTail.then(runTx, runTx);
                        } else {
                            void runTx();
                        }

                        return tx;
                    },
                };

                activeDbs.push(db);
                req.result = db;
                (req.onupgradeneeded as (() => void) | null)?.();
                (req.onsuccess as (() => void) | null)?.();
            });

            return req;
        },
    };

    return {
        indexedDB,
        storeData,
        metrics,
        faults,
        releaseHeldWriteComplete() {
            heldCompleteResolver?.();
            heldCompleteResolver = null;
        },
        triggerClose() {
            const latest = activeDbs[activeDbs.length - 1];
            if (latest) {
                latest.closed = true;
                latest.onclose?.();
            }
        },
        triggerVersionChange() {
            const latest = activeDbs[activeDbs.length - 1];
            latest?.onversionchange?.();
        },
    };
}

describe('learningProgressDb deep-module summary APIs, cache, concurrency, faults, and 100x speedup', () => {
    beforeEach(() => {
        vi.resetModules();
        configureSrsRules(TEST_SRS_RULES);
    });

    afterEach(() => {
        vi.clearAllMocks();
        vi.restoreAllMocks();
        vi.unstubAllGlobals();
    });

    it('provides high-level summary and passed-group APIs directly from cache', async () => {
        const mock = createMockIndexedDb();
        vi.stubGlobal('window', { indexedDB: mock.indexedDB });
        const { learningProgressDb } = await loadLearningProgressDb();

        expect(await learningProgressDb.getGroupSummary(1, NOW)).toEqual({
            status: 'not_started',
            stage: 0,
            next_review_at: null,
            cooldown_remaining_seconds: null,
        });
        expect(
            await learningProgressDb.getLevelsSummary([
                { id: 1, groups_count: 10 },
            ]),
        ).toBeNull();
        expect(await learningProgressDb.getLevelSummary(1, 10, NOW)).toBeNull();
        expect(await learningProgressDb.getPassedGroupIds()).toEqual([]);

        await learningProgressDb.saveMany([
            makeRecord({
                group_id: 1,
                level_id: 1,
                stage: 1,
                next_review_at: '2026-11-19T18:00:00.000Z',
            }),
            makeRecord({ group_id: 2, level_id: 1, stage: 6 }),
            makeRecord({ group_id: 3, level_id: 1, stage: 0 }),
            makeRecord({ group_id: 4, level_id: 2, stage: 3 }),
        ]);

        mock.metrics.reset();

        expect(await learningProgressDb.getGroupSummary(1, NOW)).toEqual({
            status: 'cooldown',
            stage: 1,
            next_review_at: '2026-11-19T18:00:00.000Z',
            cooldown_remaining_seconds: 21600,
        });

        expect(
            await learningProgressDb.getLevelsSummary([
                { id: 1, groups_count: 10 },
                { id: 2, groups_count: 10 },
            ]),
        ).toEqual(
            computeLevelsProgressMap(Array.from(mock.storeData.values()), [
                { id: 1, groups_count: 10 },
                { id: 2, groups_count: 10 },
            ]),
        );

        expect(await learningProgressDb.getLevelSummary(1, 10, NOW)).toEqual(
            computeLevelProgressData(
                [
                    mock.storeData.get(1)!,
                    mock.storeData.get(2)!,
                    mock.storeData.get(3)!,
                ],
                10,
                NOW,
            ),
        );
        expect(
            await learningProgressDb.getLevelSummary(999, 10, NOW),
        ).toBeNull();

        expect(await learningProgressDb.getPassedGroupIds()).toEqual([1, 2, 4]);
        expect(mock.metrics.totalTxCount).toBe(0);
    });

    it('79f4bd3: waits for transaction.oncomplete durability, skips empty saveMany, and rolls back aborts', async () => {
        const mock = createMockIndexedDb();
        vi.stubGlobal('window', { indexedDB: mock.indexedDB });
        const { learningProgressDb } = await loadLearningProgressDb();

        expect(await learningProgressDb.saveMany([])).toBe(0);
        expect(mock.metrics.totalTxCount).toBe(0);

        mock.faults.holdNextWriteComplete = true;
        let resolved = false;
        const savePromise = learningProgressDb
            .saveMany([makeRecord({ group_id: 1, stage: 2 })])
            .then(() => {
                resolved = true;
            });

        await new Promise((r) => setTimeout(r, 15));
        expect(resolved).toBe(false);

        mock.releaseHeldWriteComplete();
        await savePromise;
        expect(resolved).toBe(true);
        expect(await learningProgressDb.count()).toBe(1);

        mock.faults.abortNextWrite = true;
        const saved = await learningProgressDb.saveMany([
            makeRecord({ group_id: 1, stage: 5 }),
            makeRecord({ group_id: 2, stage: 3 }),
        ]);
        expect(saved).toBe(0);
        expect(await learningProgressDb.count()).toBe(1);
        expect((await learningProgressDb.getGroupProgress(1))?.stage).toBe(2);
    });

    it('I9 concurrency: serializes concurrent recordQuizResult calls without lost updates', async () => {
        for (let seed = 1; seed <= 30; seed++) {
            vi.resetModules();
            const mock = createMockIndexedDb();
            vi.stubGlobal('window', { indexedDB: mock.indexedDB });
            const { learningProgressDb } = await loadLearningProgressDb();

            const rand = createRng(seed * 4099);
            if (rand() < 0.5) {
                await learningProgressDb.count();
            }
            mock.metrics.reset();

            const n = 2 + Math.floor(rand() * 7);
            const calls: Array<{ score: number; now: Date }> = [];
            for (let i = 0; i < n; i++) {
                calls.push({
                    score: Math.floor(rand() * 101),
                    now: new Date(NOW.getTime() + i * 1000),
                });
            }

            const summaries = await Promise.all(
                calls.map((c) =>
                    learningProgressDb.recordQuizResult({
                        groupId: 10,
                        levelId: 2,
                        score: c.score,
                        now: c.now,
                    }),
                ),
            );

            let expected: LocalLearningProgress | null = null;
            for (let i = 0; i < calls.length; i++) {
                const c = calls[i];
                expected = calculateNextQuizProgress(expected, {
                    groupId: 10,
                    levelId: 2,
                    score: c.score,
                    now: c.now,
                });
                expect(summaries[i]).toEqual(
                    determineLocalGroupStatus(expected, c.now),
                );
            }

            expect(mock.metrics.writeTxCount).toBe(n);
            expect(mock.metrics.readTxCount).toBe(0);
            expect(mock.storeData.get(10)).toEqual(expected);
            expect(await learningProgressDb.getGroupProgress(10)).toEqual(
                expected,
            );
        }
    });

    it('I11 & I12: matches reference Map across random operations, high-level APIs, and injected faults', async () => {
        const levels = [
            { id: 1, groups_count: 10 },
            { id: 2, groups_count: 10 },
            { id: 3, groups_count: 10 },
        ];

        for (let seed = 1; seed <= 30; seed++) {
            vi.resetModules();
            const mock = createMockIndexedDb();
            vi.stubGlobal('window', { indexedDB: mock.indexedDB });
            const { learningProgressDb } = await loadLearningProgressDb();

            const rand = createRng(seed * 12347);
            const ref = new Map<number, LocalLearningProgress>();
            let warmVerified = false;

            const assertMatchesRef = async (now: Date) => {
                const txBefore = mock.metrics.totalTxCount;
                const all = await learningProgressDb.getAllProgress();
                const cnt = await learningProgressDb.count();

                const txMid = mock.metrics.totalTxCount;
                const allAgain = await learningProgressDb.getAllProgress();
                const lvl1Summary = await learningProgressDb.getLevelSummary(
                    1,
                    10,
                    now,
                );
                const lvlsSummary =
                    await learningProgressDb.getLevelsSummary(levels);
                const passedIds = await learningProgressDb.getPassedGroupIds();
                const g1Summary = await learningProgressDb.getGroupSummary(
                    1,
                    now,
                );
                if (mock.metrics.totalTxCount === txMid) {
                    warmVerified = true;
                }
                expect(mock.metrics.totalTxCount).toBe(txMid);
                expect(
                    mock.metrics.totalTxCount - txBefore,
                ).toBeLessThanOrEqual(1);

                expect(cnt).toBe(ref.size);
                expect(all).toHaveLength(ref.size);
                expect(allAgain).toHaveLength(ref.size);
                expect(g1Summary).toEqual(
                    determineLocalGroupStatus(ref.get(1), now),
                );

                const expectedLvl1Records = Array.from(ref.values()).filter(
                    (r) => r.level_id === 1,
                );
                expect(lvl1Summary).toEqual(
                    expectedLvl1Records.length > 0
                        ? computeLevelProgressData(expectedLvl1Records, 10, now)
                        : null,
                );
                expect(lvlsSummary).toEqual(
                    ref.size > 0
                        ? computeLevelsProgressMap(
                              Array.from(ref.values()),
                              levels,
                          )
                        : null,
                );
                expect(new Set(passedIds)).toEqual(
                    new Set(
                        Array.from(ref.values())
                            .filter((r) => r.stage >= 1)
                            .map((r) => r.group_id),
                    ),
                );

                for (const [gid, expected] of ref) {
                    expect(
                        await learningProgressDb.getGroupProgress(gid),
                    ).toEqual(expected);
                }
            };

            for (let step = 0; step < 60; step++) {
                const op = Math.floor(rand() * 11);
                const stepNow = new Date(NOW.getTime() + step * 5000);

                if (op <= 1) {
                    const gid = 1 + Math.floor(rand() * 12);
                    const lid = 1 + Math.floor(rand() * 3);
                    const rec = makeRecord({
                        group_id: gid,
                        level_id: lid,
                        stage: Math.floor(rand() * 7),
                    });
                    const p = learningProgressDb.saveMany([rec]);
                    rec.stage = 999;
                    await p;
                    const stored = mock.storeData.get(gid)!;
                    expect(stored.stage).not.toBe(999);
                    ref.set(gid, { ...stored });
                } else if (op === 2) {
                    const batchSize = 1 + Math.floor(rand() * 4);
                    const batch: LocalLearningProgress[] = [];
                    for (let i = 0; i < batchSize; i++) {
                        const gid = 1 + Math.floor(rand() * 12);
                        const lid = 1 + Math.floor(rand() * 3);
                        batch.push(
                            makeRecord({
                                group_id: gid,
                                level_id: lid,
                                stage: Math.floor(rand() * 7),
                            }),
                        );
                    }
                    await learningProgressDb.saveMany(batch);
                    for (const r of batch) {
                        ref.set(r.group_id, { ...r });
                    }
                } else if (op <= 4) {
                    const gid = 1 + Math.floor(rand() * 12);
                    const lid = 1 + Math.floor(rand() * 3);
                    const score = Math.floor(rand() * 101);
                    const summary = await learningProgressDb.recordQuizResult({
                        groupId: gid,
                        levelId: lid,
                        score,
                        now: stepNow,
                    });
                    const expectedRecord = calculateNextQuizProgress(
                        ref.get(gid),
                        {
                            groupId: gid,
                            levelId: lid,
                            score,
                            now: stepNow,
                        },
                    );
                    expect(summary).toEqual(
                        determineLocalGroupStatus(expectedRecord, stepNow),
                    );
                    summary.stage = -1;
                    ref.set(gid, expectedRecord);
                } else if (op === 5) {
                    await learningProgressDb.clearAllProgress();
                    ref.clear();
                } else if (op === 6) {
                    mock.triggerClose();
                    const gid = 1 + Math.floor(rand() * 12);
                    const lid = 1 + Math.floor(rand() * 3);
                    const score = Math.floor(rand() * 101);
                    const [, , summary] = await Promise.all([
                        learningProgressDb.getLevelSummary(lid, 10, stepNow),
                        learningProgressDb.getAllProgress(),
                        learningProgressDb.recordQuizResult({
                            groupId: gid,
                            levelId: lid,
                            score,
                            now: stepNow,
                        }),
                    ]);
                    const expectedRecord = calculateNextQuizProgress(
                        ref.get(gid),
                        {
                            groupId: gid,
                            levelId: lid,
                            score,
                            now: stepNow,
                        },
                    );
                    expect(summary).toEqual(
                        determineLocalGroupStatus(expectedRecord, stepNow),
                    );
                    ref.set(gid, expectedRecord);
                } else if (op === 7) {
                    mock.triggerVersionChange();
                } else if (op === 8) {
                    mock.faults.abortNextWrite = true;
                    expect(
                        await learningProgressDb.saveMany([
                            makeRecord({ group_id: 99, stage: 4 }),
                        ]),
                    ).toBe(0);
                } else if (op === 9) {
                    mock.triggerClose();
                    mock.faults.failNextOpen = rand() < 0.5;
                    mock.faults.blockNextOpen = !mock.faults.failNextOpen;
                    await learningProgressDb.getAllProgress();
                } else {
                    mock.faults.throwOnTransaction = true;
                    await learningProgressDb.saveMany([
                        makeRecord({ group_id: 98, stage: 1 }),
                    ]);
                }

                await assertMatchesRef(stepNow);
            }

            expect(warmVerified).toBe(true);
        }
    });

    it('degrades gracefully when window or indexedDB is unavailable', async () => {
        vi.stubGlobal('window', {});
        const { learningProgressDb } = await loadLearningProgressDb();

        expect(await learningProgressDb.getGroupSummary(1, NOW)).toEqual({
            status: 'not_started',
            stage: 0,
            next_review_at: null,
            cooldown_remaining_seconds: null,
        });
        expect(
            await learningProgressDb.getLevelsSummary([
                { id: 1, groups_count: 10 },
            ]),
        ).toBeNull();
        expect(await learningProgressDb.getLevelSummary(1, 10, NOW)).toBeNull();
        expect(await learningProgressDb.getPassedGroupIds()).toEqual([]);
        expect(await learningProgressDb.getGroupProgress(1)).toBeNull();
        expect(await learningProgressDb.getAllProgress()).toEqual([]);
        expect(await learningProgressDb.count()).toBe(0);
        expect(
            await learningProgressDb.saveMany([makeRecord({ group_id: 1 })]),
        ).toBe(0);
        await expect(
            learningProgressDb.clearAllProgress(),
        ).resolves.toBeUndefined();
        const quizSummary = await learningProgressDb.recordQuizResult({
            groupId: 1,
            levelId: 1,
            score: 85,
            now: NOW,
        });
        expect(quizSummary.stage).toBe(1);
    });

    it('delivers >= 100x warm-read speedup with 0 IndexedDB transactions', async () => {
        const mock = createMockIndexedDb();
        vi.stubGlobal('window', { indexedDB: mock.indexedDB });
        const { learningProgressDb } = await loadLearningProgressDb();

        const seedRecords: LocalLearningProgress[] = [];
        for (let i = 1; i <= 600; i++) {
            seedRecords.push(
                makeRecord({
                    group_id: i,
                    level_id: ((i - 1) % 6) + 1,
                    stage: i % 7,
                }),
            );
        }
        await learningProgressDb.saveMany(seedRecords);

        mock.faults.ioDelayMs = 4;

        const levels = [1, 2, 3, 4, 5, 6].map((id) => ({
            id,
            groups_count: 100,
        }));
        const runMix = async (i: number) => {
            const mod = i % 5;
            if (mod === 0) {
                await learningProgressDb.getGroupSummary((i % 600) + 1, NOW);
            } else if (mod === 1) {
                await learningProgressDb.getLevelSummary((i % 6) + 1, 100, NOW);
            } else if (mod === 2) {
                await learningProgressDb.getLevelsSummary(levels);
            } else if (mod === 3) {
                await learningProgressDb.getPassedGroupIds();
            } else {
                await learningProgressDb.count();
            }
        };

        const uncachedSamples = 15;
        const uncachedStart = performance.now();
        for (let i = 0; i < uncachedSamples; i++) {
            mock.triggerClose();
            await runMix(i);
        }
        const uncachedPerReadMs =
            (performance.now() - uncachedStart) / uncachedSamples;

        expect(await learningProgressDb.count()).toBe(600);
        for (let i = 0; i < 25; i++) {
            await runMix(i);
        }
        mock.metrics.reset();

        const warmReads = 400;
        const warmStart = performance.now();
        for (let i = 0; i < warmReads; i++) {
            await runMix(i);
        }
        const warmPerReadMs = (performance.now() - warmStart) / warmReads;

        expect(mock.metrics.totalTxCount).toBe(0);
        const speedup = uncachedPerReadMs / Math.max(warmPerReadMs, 1e-6);
        expect(speedup).toBeGreaterThanOrEqual(100);
    });
});
