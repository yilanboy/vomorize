import { beforeEach, describe, expect, it } from 'vite-plus/test';
import {
    calculateNextQuizProgress,
    computeLevelProgressData,
    computeLevelsProgressMap,
    configureSrsRules,
    determineLocalGroupStatus,
    findNextReadyReviewGroup,
    getPassThreshold,
    getStageCooldownHours,
    getStageFailureCooldownHours,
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

beforeEach(() => {
    configureSrsRules(TEST_SRS_RULES);
});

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

describe('getPassThreshold', () => {
    it('returns 80 for stages up to 5 and 90 for stage 6 and above', () => {
        expect(getPassThreshold(-1)).toBe(80);
        expect(getPassThreshold(0)).toBe(80);
        expect(getPassThreshold(1)).toBe(80);
        expect(getPassThreshold(5)).toBe(80);
        expect(getPassThreshold(6)).toBe(90);
        expect(getPassThreshold(7)).toBe(90);
        expect(getPassThreshold(Number.NaN)).toBe(80);
    });
});

describe('determineLocalGroupStatus', () => {
    it('returns not_started when record is null or undefined', () => {
        expect(determineLocalGroupStatus(null, NOW)).toEqual({
            status: 'not_started',
            stage: 0,
            next_review_at: null,
            cooldown_remaining_seconds: null,
        });

        expect(determineLocalGroupStatus(undefined, NOW)).toEqual({
            status: 'not_started',
            stage: 0,
            next_review_at: null,
            cooldown_remaining_seconds: null,
        });
    });

    it('returns not_started when stage is 0', () => {
        const record = makeRecord({ stage: 0, next_review_at: null });

        expect(determineLocalGroupStatus(record, NOW)).toEqual({
            status: 'not_started',
            stage: 0,
            next_review_at: null,
            cooldown_remaining_seconds: null,
        });
    });

    it('returns completed when stage is 6 or greater', () => {
        const record = makeRecord({
            stage: 6,
            next_review_at: '2026-11-20T12:00:00.000Z',
        });

        expect(determineLocalGroupStatus(record, NOW)).toEqual({
            status: 'completed',
            stage: 6,
            next_review_at: '2026-11-20T12:00:00.000Z',
            cooldown_remaining_seconds: null,
        });
    });

    it('returns cooldown with remaining seconds when next_review_at is in the future', () => {
        const record = makeRecord({
            stage: 2,
            next_review_at: '2026-11-19T12:01:30.900Z',
        });

        expect(determineLocalGroupStatus(record, NOW)).toEqual({
            status: 'cooldown',
            stage: 2,
            next_review_at: '2026-11-19T12:01:30.900Z',
            cooldown_remaining_seconds: 90,
        });
    });

    it('returns ready at exact cooldown expiry and when next_review_at is in the past', () => {
        const exactExpiry = makeRecord({
            stage: 1,
            next_review_at: NOW.toISOString(),
        });
        const expired = makeRecord({
            stage: 3,
            next_review_at: '2026-11-19T11:59:59.000Z',
        });

        expect(determineLocalGroupStatus(exactExpiry, NOW)).toEqual({
            status: 'ready',
            stage: 1,
            next_review_at: NOW.toISOString(),
            cooldown_remaining_seconds: null,
        });

        expect(determineLocalGroupStatus(expired, NOW)).toEqual({
            status: 'ready',
            stage: 3,
            next_review_at: '2026-11-19T11:59:59.000Z',
            cooldown_remaining_seconds: null,
        });
    });

    it('returns ready when stage is 1..5 and next_review_at is null or invalid', () => {
        const noCooldown = makeRecord({ stage: 4, next_review_at: null });
        const invalidDate = makeRecord({
            stage: 4,
            next_review_at: 'not-a-date',
        });

        expect(determineLocalGroupStatus(noCooldown, NOW).status).toBe('ready');
        expect(determineLocalGroupStatus(invalidDate, NOW).status).toBe(
            'ready',
        );
    });
});

describe('calculateNextQuizProgress', () => {
    it('advances from stage 0 to stage 1 with 24h cooldown at exact threshold 80', () => {
        const result = calculateNextQuizProgress(null, {
            groupId: 10,
            levelId: 2,
            score: 80,
            now: NOW,
        });

        expect(result).toEqual({
            group_id: 10,
            level_id: 2,
            stage: 1,
            last_score: 80,
            last_reviewed_at: NOW.toISOString(),
            next_review_at: '2026-11-20T12:00:00.000Z',
        });
    });

    it('retains stage 0 with null cooldown when failing stage 1 at 79', () => {
        const result = calculateNextQuizProgress(null, {
            groupId: 10,
            levelId: 2,
            score: 79,
            now: NOW,
        });

        expect(result).toEqual({
            group_id: 10,
            level_id: 2,
            stage: 0,
            last_score: 79,
            last_reviewed_at: NOW.toISOString(),
            next_review_at: null,
        });
    });

    it.each([
        { fromStage: 1, toStage: 2, cooldownHours: 48 },
        { fromStage: 2, toStage: 3, cooldownHours: 96 },
        { fromStage: 3, toStage: 4, cooldownHours: 192 },
        { fromStage: 4, toStage: 5, cooldownHours: 384 },
    ])(
        'advances from stage $fromStage to stage $toStage with $cooldownHours h cooldown at score 80',
        ({ fromStage, toStage, cooldownHours }) => {
            const current = makeRecord({ stage: fromStage });
            const result = calculateNextQuizProgress(current, {
                groupId: 1,
                levelId: 1,
                score: 80,
                now: NOW,
            });

            const expectedNextReview = new Date(
                NOW.getTime() + cooldownHours * 3_600_000,
            ).toISOString();

            expect(result.stage).toBe(toStage);
            expect(result.last_score).toBe(80);
            expect(result.next_review_at).toBe(expectedNextReview);
        },
    );

    it.each([
        { currentStage: 1, targetStage: 2, cooldownHours: 24 },
        { currentStage: 2, targetStage: 3, cooldownHours: 24 },
        { currentStage: 3, targetStage: 4, cooldownHours: 48 },
        { currentStage: 4, targetStage: 5, cooldownHours: 48 },
    ])(
        'retains stage $currentStage with $cooldownHours h stepped cooldown when failing target stage $targetStage',
        ({ currentStage, cooldownHours }) => {
            const current = makeRecord({
                stage: currentStage,
                next_review_at: '2026-11-19T10:00:00.000Z',
            });

            const result = calculateNextQuizProgress(current, {
                groupId: 1,
                levelId: 1,
                score: 79,
                now: NOW,
            });

            expect(result).toEqual({
                group_id: 1,
                level_id: 1,
                stage: currentStage,
                last_score: 79,
                last_reviewed_at: NOW.toISOString(),
                next_review_at: new Date(
                    NOW.getTime() + cooldownHours * 3_600_000,
                ).toISOString(),
            });
        },
    );

    it('requires 90 points to advance from stage 5 to stage 6 and applies 96h cooldown on failure', () => {
        const current = makeRecord({ stage: 5, last_score: 90 });

        const failed = calculateNextQuizProgress(current, {
            groupId: 1,
            levelId: 1,
            score: 89,
            now: NOW,
        });
        expect(failed).toEqual({
            group_id: 1,
            level_id: 1,
            stage: 5,
            last_score: 89,
            last_reviewed_at: NOW.toISOString(),
            next_review_at: new Date(
                NOW.getTime() + 96 * 3_600_000,
            ).toISOString(),
        });

        const passed = calculateNextQuizProgress(current, {
            groupId: 1,
            levelId: 1,
            score: 90,
            now: NOW,
        });
        expect(passed).toEqual({
            group_id: 1,
            level_id: 1,
            stage: 6,
            last_score: 90,
            last_reviewed_at: NOW.toISOString(),
            next_review_at: null,
        });
    });

    it('retains stage 6 permanently and preserves the higher score on self-test retakes', () => {
        const mastered = makeRecord({ stage: 6, last_score: 95 });

        const lowerScore = calculateNextQuizProgress(mastered, {
            groupId: 1,
            levelId: 1,
            score: 70,
            now: NOW,
        });
        expect(lowerScore).toEqual({
            group_id: 1,
            level_id: 1,
            stage: 6,
            last_score: 95,
            last_reviewed_at: NOW.toISOString(),
            next_review_at: null,
        });

        const higherScore = calculateNextQuizProgress(mastered, {
            groupId: 1,
            levelId: 1,
            score: 100,
            now: NOW,
        });
        expect(higherScore).toEqual({
            group_id: 1,
            level_id: 1,
            stage: 6,
            last_score: 100,
            last_reviewed_at: NOW.toISOString(),
            next_review_at: null,
        });
    });
});

describe('computeLevelsProgressMap', () => {
    it('computes total stages, max stages, and rounded mastery percentage per level', () => {
        const records = [
            makeRecord({ group_id: 1, level_id: 1, stage: 1 }),
            makeRecord({ group_id: 2, level_id: 1, stage: 6 }),
        ];

        const map = computeLevelsProgressMap(records, [
            { id: 1, groups_count: 100 },
            { id: 2, groups_count: 50 },
        ]);

        expect(map).toEqual({
            1: {
                total_stages: 7,
                max_stages: 600,
                mastery_percentage: 1.17,
            },
            2: {
                total_stages: 0,
                max_stages: 300,
                mastery_percentage: 0,
            },
        });
    });

    it('clamps out-of-range stages and handles zero-group levels safely', () => {
        const records = [
            makeRecord({ group_id: 1, level_id: 1, stage: 99 }),
            makeRecord({ group_id: 2, level_id: 1, stage: -3 }),
        ];

        const map = computeLevelsProgressMap(records, [
            { id: 1, groups_count: 1 },
            { id: 2, groups_count: 0 },
        ]);

        expect(map[1]).toEqual({
            total_stages: 6,
            max_stages: 6,
            mastery_percentage: 100,
        });
        expect(map[2]).toEqual({
            total_stages: 0,
            max_stages: 0,
            mastery_percentage: 0,
        });
    });
});

describe('computeLevelProgressData', () => {
    it('categorizes group statuses and counts unrecorded groups as not_started', () => {
        const records = [
            makeRecord({
                group_id: 1,
                stage: 1,
                next_review_at: '2026-11-19T18:00:00.000Z',
            }),
            makeRecord({
                group_id: 2,
                stage: 2,
                next_review_at: '2026-11-19T11:00:00.000Z',
            }),
            makeRecord({ group_id: 3, stage: 6, next_review_at: null }),
            makeRecord({ group_id: 4, stage: 0, next_review_at: null }),
        ];

        const result = computeLevelProgressData(records, 10, NOW);

        expect(result.groups[1]?.status).toBe('cooldown');
        expect(result.groups[2]?.status).toBe('ready');
        expect(result.groups[3]?.status).toBe('completed');
        expect(result.groups[4]?.status).toBe('not_started');
        expect(result.counts).toEqual({
            all: 10,
            ready: 1,
            cooldown: 1,
            completed: 1,
            not_started: 7,
        });
    });

    it('never produces negative not_started when records exceed groupsCount', () => {
        const records = [
            makeRecord({ group_id: 1, stage: 6 }),
            makeRecord({ group_id: 2, stage: 6 }),
        ];

        const result = computeLevelProgressData(records, 1, NOW);

        expect(result.counts).toEqual({
            all: 1,
            ready: 0,
            cooldown: 0,
            completed: 2,
            not_started: 0,
        });
    });
});

describe('SRS historical bug regression property tests', () => {
    it('9a9512b: preserves stage 6 permanently with monotonic last_score high-water mark', () => {
        for (let seed = 1; seed <= 100; seed++) {
            const rand = createRng(seed * 7919);
            let record: LocalLearningProgress = makeRecord({
                stage: 6 + Math.floor(rand() * 3),
                last_score: 90 + Math.floor(rand() * 11),
                next_review_at: null,
            });
            let maxScore = record.last_score;

            for (let step = 0; step < 10; step++) {
                const score = Math.floor(rand() * 101);
                const now = new Date(
                    NOW.getTime() +
                        step * 86_400_000 +
                        Math.floor(rand() * 5000),
                );
                maxScore = Math.max(maxScore, score);
                record = calculateNextQuizProgress(record, {
                    groupId: 1,
                    levelId: 1,
                    score,
                    now,
                });

                expect(record.stage).toBe(6);
                expect(record.next_review_at).toBeNull();
                expect(record.last_score).toBe(maxScore);
                expect(determineLocalGroupStatus(record, now)).toEqual({
                    status: 'completed',
                    stage: 6,
                    next_review_at: null,
                    cooldown_remaining_seconds: null,
                });
            }
        }
    });

    it('e03c25e (ALL-29): enforces 31-day pass intervals, stepped failure cooldowns, and exact thresholds', () => {
        const passHours = [1, 2, 3, 4, 5].map((s) => getStageCooldownHours(s)!);
        expect(passHours.reduce((a, b) => a + b, 0)).toBe(744);
        for (let i = 1; i < passHours.length; i++) {
            expect(passHours[i]).toBeGreaterThan(passHours[i - 1]);
        }
        for (let target = 2; target <= 5; target++) {
            expect(getStageFailureCooldownHours(target)!).toBeLessThan(
                getStageCooldownHours(target)!,
            );
        }

        for (let seed = 1; seed <= 200; seed++) {
            const rand = createRng(seed * 104729);
            const currentStage = Math.floor(rand() * 6);
            const current =
                currentStage === 0 ? null : makeRecord({ stage: currentStage });
            const score = Math.floor(rand() * 101);
            const now = new Date(
                NOW.getTime() + Math.floor(rand() * 10_000_000),
            );

            const next = calculateNextQuizProgress(current, {
                groupId: 5,
                levelId: 2,
                score,
                now,
            });
            const target = currentStage + 1;
            const passed = score >= getPassThreshold(target);

            expect(next.stage).toBe(passed ? target : currentStage);
            const expectedHours = passed
                ? getStageCooldownHours(next.stage)
                : getStageFailureCooldownHours(target);

            if (expectedHours === null) {
                expect(next.next_review_at).toBeNull();
            } else {
                expect(Date.parse(next.next_review_at!)).toBe(
                    now.getTime() + expectedHours * 3_600_000,
                );
            }
        }
    });

    it('3b58829 & duplicate group_id counterexample: deduplicates last-write-wins across compute functions', () => {
        for (let seed = 1; seed <= 200; seed++) {
            const rand = createRng(seed * 31337);
            const len = Math.floor(rand() * 25);
            const records: LocalLearningProgress[] = [];

            for (let i = 0; i < len; i++) {
                const groupId = 1 + Math.floor(rand() * 8);
                const levelId = 1 + Math.floor(rand() * 3);
                const stage = Math.floor(rand() * 7);
                const offsetMs = Math.floor((rand() - 0.5) * 200_000);
                records.push(
                    makeRecord({
                        group_id: groupId,
                        level_id: levelId,
                        stage,
                        next_review_at:
                            stage >= 1 && stage <= 5 && rand() < 0.7
                                ? new Date(
                                      NOW.getTime() + offsetMs,
                                  ).toISOString()
                                : null,
                    }),
                );
            }

            const refMap = new Map<number, LocalLearningProgress>();
            for (const r of records) {
                refMap.set(r.group_id, r);
            }

            const levels = [
                { id: 1, groups_count: 10 },
                { id: 2, groups_count: 10 },
                { id: 3, groups_count: 10 },
            ];
            const levelsMap = computeLevelsProgressMap(records, levels);
            for (const lvl of levels) {
                const expectedTotal = Array.from(refMap.values())
                    .filter((r) => r.level_id === lvl.id)
                    .reduce((acc, r) => acc + r.stage, 0);
                expect(levelsMap[lvl.id].total_stages).toBe(expectedTotal);
            }

            const groupsCount = Math.floor(rand() * 12);
            const levelData = computeLevelProgressData(
                records,
                groupsCount,
                NOW,
            );
            expect(Object.keys(levelData.groups)).toHaveLength(refMap.size);
            expect(
                levelData.counts.ready +
                    levelData.counts.cooldown +
                    levelData.counts.completed +
                    levelData.counts.not_started,
            ).toBe(Math.max(groupsCount, refMap.size));

            for (const [gid, rec] of refMap) {
                expect(levelData.groups[gid]).toEqual(
                    determineLocalGroupStatus(rec, NOW),
                );
            }
        }
    });

    it('8c288ac & corrupt input counterexamples: never propagates NaN or negative counts', () => {
        const weirdStages = [
            -100,
            -1,
            0,
            0.7,
            1.5,
            5,
            6,
            99,
            Number.NaN,
            Infinity,
        ];
        const weirdScores = [-10, 0, 79, 80, 89, 90, 100, Number.NaN, Infinity];
        const weirdCounts = [-5, 0, 1, 100, Number.NaN];
        const weirdDates: Array<string | null> = [
            null,
            'not-a-date',
            '',
            new Date(NOW.getTime() + 500).toISOString(),
            new Date(NOW.getTime() - 500).toISOString(),
        ];

        for (let seed = 1; seed <= 200; seed++) {
            const rand = createRng(seed * 65537);
            const stage = weirdStages[Math.floor(rand() * weirdStages.length)];
            const score = weirdScores[Math.floor(rand() * weirdScores.length)];
            const count = weirdCounts[Math.floor(rand() * weirdCounts.length)];
            const nextAt = weirdDates[Math.floor(rand() * weirdDates.length)];

            const badRecord = makeRecord({
                group_id: 1 + Math.floor(rand() * 4),
                level_id: 1,
                stage,
                last_score: score,
                next_review_at: nextAt,
            });

            const status = determineLocalGroupStatus(badRecord, NOW);
            expect(Number.isNaN(status.stage)).toBe(false);
            if (status.cooldown_remaining_seconds !== null) {
                expect(
                    status.cooldown_remaining_seconds,
                ).toBeGreaterThanOrEqual(0);
                expect(
                    Number.isInteger(status.cooldown_remaining_seconds),
                ).toBe(true);
            }

            const next = calculateNextQuizProgress(badRecord, {
                groupId: 1,
                levelId: 1,
                score,
                now: NOW,
            });
            expect(Number.isInteger(next.stage)).toBe(true);
            expect(next.stage).toBeGreaterThanOrEqual(0);
            expect(next.stage).toBeLessThanOrEqual(6);
            expect(Number.isNaN(next.last_score)).toBe(false);

            const lvlMap = computeLevelsProgressMap(
                [badRecord],
                [{ id: 1, groups_count: count }],
            );
            expect(Number.isNaN(lvlMap[1].total_stages)).toBe(false);
            expect(Number.isNaN(lvlMap[1].mastery_percentage)).toBe(false);
            expect(lvlMap[1].max_stages).toBeGreaterThanOrEqual(0);
            expect(lvlMap[1].mastery_percentage).toBeGreaterThanOrEqual(0);
            expect(lvlMap[1].mastery_percentage).toBeLessThanOrEqual(100);

            const lvlData = computeLevelProgressData([badRecord], count, NOW);
            expect(lvlData.counts.all).toBeGreaterThanOrEqual(0);
            expect(lvlData.counts.not_started).toBeGreaterThanOrEqual(0);
        }
    });
});

describe('formal pure SRS state-machine invariants', () => {
    it('satisfies cooldown biconditional, sub-second floor, and time monotonicity', () => {
        for (let seed = 1; seed <= 200; seed++) {
            const rand = createRng(seed * 9973);
            const stage = Math.floor(rand() * 7);
            const deltaMs = Math.floor((rand() - 0.5) * 10_000);
            const nextReviewAt =
                rand() < 0.8
                    ? new Date(NOW.getTime() + deltaMs).toISOString()
                    : null;
            const rec = makeRecord({ stage, next_review_at: nextReviewAt });

            const summary = determineLocalGroupStatus(rec, NOW);
            expect(['not_started', 'cooldown', 'ready', 'completed']).toContain(
                summary.status,
            );

            const hasFutureReview =
                nextReviewAt !== null &&
                Date.parse(nextReviewAt) > NOW.getTime();
            const expectedCooldown =
                stage >= 1 && stage <= 5 && hasFutureReview;
            expect(summary.status === 'cooldown').toBe(expectedCooldown);

            if (summary.status === 'cooldown') {
                expect(
                    summary.cooldown_remaining_seconds,
                ).toBeGreaterThanOrEqual(0);
                expect(
                    Number.isInteger(summary.cooldown_remaining_seconds),
                ).toBe(true);
            } else {
                expect(summary.cooldown_remaining_seconds).toBeNull();
            }

            const t2 = new Date(NOW.getTime() + Math.floor(rand() * 20_000));
            const later = determineLocalGroupStatus(rec, t2);
            if (summary.status === 'ready') {
                expect(later.status).toBe('ready');
            }
            if (summary.status === 'cooldown' && later.status === 'cooldown') {
                expect(later.cooldown_remaining_seconds!).toBeLessThanOrEqual(
                    summary.cooldown_remaining_seconds!,
                );
            }
        }

        const subSecond = makeRecord({
            stage: 2,
            next_review_at: new Date(NOW.getTime() + 450).toISOString(),
        });
        expect(determineLocalGroupStatus(subSecond, NOW)).toEqual({
            status: 'cooldown',
            stage: 2,
            next_review_at: subSecond.next_review_at,
            cooldown_remaining_seconds: 0,
        });
    });
});

describe('findNextReadyReviewGroup', () => {
    it('excludes current, cooldown, completed, and stage-0 records and prioritizes failed then earliest due', () => {
        const records: LocalLearningProgress[] = [
            // Excluded: current group
            makeRecord({
                group_id: 1,
                stage: 2,
                next_review_at: '2026-11-19T10:00:00.000Z',
            }),
            // Excluded: cooldown
            makeRecord({
                group_id: 2,
                stage: 2,
                next_review_at: '2026-11-19T14:00:00.000Z',
            }),
            // Excluded: completed
            makeRecord({
                group_id: 3,
                stage: 6,
                last_score: 95,
                next_review_at: null,
            }),
            // Excluded: stage 0
            makeRecord({
                group_id: 4,
                stage: 0,
                last_score: 60,
                next_review_at: null,
            }),
            // Eligible: passed earlier
            makeRecord({
                group_id: 5,
                stage: 3,
                last_score: 90,
                next_review_at: '2026-11-19T09:00:00.000Z',
            }),
            // Eligible: failed Stage 2 (due later, but failed sorts first)
            makeRecord({
                group_id: 6,
                stage: 1,
                last_score: 75,
                next_review_at: '2026-11-19T11:30:00.000Z',
            }),
        ];

        expect(findNextReadyReviewGroup(records, 1, NOW)).toEqual({
            groupId: 6,
            targetStage: 2,
            remainingCount: 2,
        });
    });

    it('treats Stage 6 failure within 96h window as failed priority and deduplicates last-write-wins', () => {
        const records: LocalLearningProgress[] = [
            makeRecord({
                group_id: 10,
                stage: 5,
                last_score: 85,
                last_reviewed_at: '2026-11-15T10:00:00.000Z',
                next_review_at: '2026-11-19T10:00:00.000Z',
            }),
            makeRecord({
                group_id: 11,
                stage: 2,
                last_score: 95,
                next_review_at: '2026-11-19T08:00:00.000Z',
            }),
            // Duplicate group_id 10 overwritten as cooldown
            makeRecord({
                group_id: 10,
                stage: 5,
                last_score: 85,
                last_reviewed_at: '2026-11-19T11:00:00.000Z',
                next_review_at: '2026-11-23T11:00:00.000Z',
            }),
        ];

        expect(findNextReadyReviewGroup(records, 99, NOW)).toEqual({
            groupId: 11,
            targetStage: 3,
            remainingCount: 1,
        });
    });

    it('returns null when no other groups are ready', () => {
        const records: LocalLearningProgress[] = [
            makeRecord({
                group_id: 1,
                stage: 2,
                next_review_at: '2026-11-19T10:00:00.000Z',
            }),
            makeRecord({
                group_id: 2,
                stage: 2,
                next_review_at: '2026-11-19T15:00:00.000Z',
            }),
        ];

        expect(findNextReadyReviewGroup(records, 1, NOW)).toBeNull();
    });
});

describe('backend-injected SRS rules compliance', () => {
    it('throws when SRS rules have not been initialized', () => {
        configureSrsRules(null);
        expect(() => getPassThreshold(1)).toThrow(
            'SRS rules have not been initialized from backend props.',
        );
    });

    it('dynamically honors custom backend rules across thresholds, cooldowns, and mastered stage', () => {
        const customRules: SrsRules = {
            stage_unstarted: 0,
            stage_mastered: 4,
            pass_threshold_default: 75,
            pass_threshold_mastered: 95,
            stage_cooldown_hours: {
                1: 12,
                2: 24,
                3: 48,
                4: null,
            },
            stage_failure_cooldown_hours: {
                1: null,
                2: 6,
                3: 12,
                4: 24,
            },
        };

        expect(getPassThreshold(1, customRules)).toBe(75);
        expect(getPassThreshold(4, customRules)).toBe(95);

        const progressed = calculateNextQuizProgress(
            makeRecord({ stage: 1 }),
            { groupId: 1, levelId: 1, score: 75, now: NOW },
            customRules,
        );
        expect(progressed.stage).toBe(2);
        expect(Date.parse(progressed.next_review_at!)).toBe(
            NOW.getTime() + 24 * 3_600_000,
        );

        const mastered = calculateNextQuizProgress(
            makeRecord({ stage: 3 }),
            { groupId: 1, levelId: 1, score: 95, now: NOW },
            customRules,
        );
        expect(mastered.stage).toBe(4);
        expect(mastered.next_review_at).toBeNull();
        expect(
            determineLocalGroupStatus(mastered, NOW, customRules).status,
        ).toBe('completed');
    });
});
