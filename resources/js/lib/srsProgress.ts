import type {
    GroupProgressSummary,
    GroupStatusValue,
    LevelGroupsProgressData,
    LevelProgressSummaryItem,
    LevelStatusCounts,
    LocalLearningProgress,
} from '@/types/learning';

export interface QuizResultInput {
    groupId: number;
    levelId: number;
    score: number;
    now?: Date;
}

const HOUR_MS = 3_600_000;

export const STAGE_COOLDOWN_HOURS: Readonly<Record<number, number | null>> = {
    1: 24,
    2: 72,
    3: 168,
    4: 336,
    5: 720,
    6: null,
};

export const STAGE_FAILURE_COOLDOWN_HOURS: Readonly<
    Record<number, number | null>
> = {
    1: null,
    2: 24,
    3: 24,
    4: 72,
    5: 72,
    6: 168,
};

function clampStage(stage: number | undefined): number {
    return typeof stage === 'number' && Number.isFinite(stage)
        ? Math.min(6, Math.max(0, Math.trunc(stage)))
        : 0;
}

export function getPassThreshold(targetStage: number): number {
    return targetStage >= 6 ? 90 : 80;
}

/** Determine group learning status (mirrors App\Actions\DetermineGroupStatus). */
export function determineLocalGroupStatus(
    record: LocalLearningProgress | null | undefined,
    now: Date = new Date(),
): GroupProgressSummary {
    const raw = record?.stage ?? 0;
    const stage = raw > 0 ? raw : 0;
    const nextReviewAt = record?.next_review_at ?? null;
    const diffMs =
        stage > 0 && stage < 6 && nextReviewAt
            ? Date.parse(nextReviewAt) - now.getTime()
            : 0;

    let status: GroupStatusValue = 'not_started';
    if (stage >= 6) {
        status = 'completed';
    } else if (stage > 0) {
        status = diffMs > 0 ? 'cooldown' : 'ready';
    }

    return {
        status,
        stage,
        next_review_at: nextReviewAt,
        cooldown_remaining_seconds:
            status === 'cooldown' ? Math.floor(diffMs / 1000) : null,
    };
}

/** Compute per-level mastery percentages (mirrors App\Actions\GetLevelsProgress). */
export function computeLevelsProgressMap(
    records: LocalLearningProgress[],
    levels: { id: number; groups_count: number }[],
): Record<number, LevelProgressSummaryItem> {
    const stagesByLevel = new Map<number, number>();
    const seen = new Set<number>();

    for (let i = records.length - 1; i >= 0; i--) {
        const r = records[i];
        if (seen.has(r.group_id)) {
            continue;
        }
        seen.add(r.group_id);
        stagesByLevel.set(
            r.level_id,
            (stagesByLevel.get(r.level_id) ?? 0) + clampStage(r.stage),
        );
    }

    const result: Record<number, LevelProgressSummaryItem> = {};
    for (const level of levels) {
        const total = stagesByLevel.get(level.id) ?? 0;
        const rawCount = level.groups_count ?? 100;
        const max = (Number.isFinite(rawCount) ? Math.max(0, rawCount) : 0) * 6;
        result[level.id] = {
            total_stages: total,
            max_stages: max,
            mastery_percentage:
                max > 0
                    ? Math.min(100, Math.round((total / max) * 10000) / 100)
                    : 0,
        };
    }

    return result;
}

/** Compute group statuses and filter counts for a level (mirrors App\Actions\GetLevelProgress). */
export function computeLevelProgressData(
    records: LocalLearningProgress[],
    groupsCount: number,
    now: Date = new Date(),
): LevelGroupsProgressData {
    const all = Number.isFinite(groupsCount)
        ? Math.max(0, Math.trunc(groupsCount))
        : 0;
    const groups: Record<number, GroupProgressSummary> = {};
    const counts: LevelStatusCounts = {
        all,
        ready: 0,
        cooldown: 0,
        not_started: 0,
        completed: 0,
    };
    let unique = 0;

    for (const record of records) {
        const summary = determineLocalGroupStatus(record, now);
        if (Object.hasOwn(groups, record.group_id)) {
            counts[groups[record.group_id].status]--;
        } else {
            unique++;
        }
        groups[record.group_id] = summary;
        counts[summary.status]++;
    }

    counts.not_started += Math.max(0, all - unique);
    return { groups, counts };
}

/** Calculate the next SRS progress record after completing a quiz. */
export function calculateNextQuizProgress(
    currentRecord: LocalLearningProgress | null | undefined,
    input: QuizResultInput,
): LocalLearningProgress {
    const now = input.now ?? new Date();
    const currentStage = clampStage(currentRecord?.stage);
    const safeScore = Number.isFinite(input.score) ? input.score : 0;

    let stage = 6;
    let lastScore = safeScore;
    let hours: number | null = null;

    if (currentStage >= 6) {
        const prev = currentRecord?.last_score;
        const base =
            typeof prev === 'number' && Number.isFinite(prev) ? prev : 90;
        lastScore = Math.max(base, safeScore);
    } else {
        const target = currentStage + 1;
        const passed = safeScore >= getPassThreshold(target);
        stage = passed ? target : currentStage;
        hours = passed
            ? (STAGE_COOLDOWN_HOURS[stage] ?? null)
            : (STAGE_FAILURE_COOLDOWN_HOURS[target] ?? null);
    }

    return {
        group_id: input.groupId,
        level_id: input.levelId,
        stage,
        last_score: lastScore,
        last_reviewed_at: now.toISOString(),
        next_review_at:
            hours !== null
                ? new Date(now.getTime() + hours * HOUR_MS).toISOString()
                : null,
    };
}
