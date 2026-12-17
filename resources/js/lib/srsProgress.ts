import type {
    GroupProgressSummary,
    GroupStatusValue,
    LevelGroupsProgressData,
    LevelProgressSummaryItem,
    LevelStatusCounts,
    LocalLearningProgress,
    SrsRules,
} from '@/types/learning';

export interface QuizResultInput {
    groupId: number;
    levelId: number;
    score: number;
    now?: Date;
}

export interface NextReadyReviewGroupMatch {
    groupId: number;
    targetStage: number;
    remainingCount: number;
}

const HOUR_MS = 3_600_000;

let configuredSrsRules: SrsRules | null = null;
let srsRulesResolver: (() => SrsRules | undefined) | null = null;

function clampStage(stage: number | undefined, rules: SrsRules): number {
    return typeof stage === 'number' && Number.isFinite(stage)
        ? Math.min(
              rules.stage_mastered,
              Math.max(rules.stage_unstarted, Math.trunc(stage)),
          )
        : rules.stage_unstarted;
}

export function configureSrsRules(rules: SrsRules | null): void {
    configuredSrsRules = rules;
}

export function registerSrsRulesResolver(
    resolver: () => SrsRules | undefined,
): void {
    srsRulesResolver = resolver;
}

export function getSrsRules(): SrsRules {
    const resolved = configuredSrsRules ?? srsRulesResolver?.();
    if (!resolved) {
        throw new Error(
            'SRS rules have not been initialized from backend props.',
        );
    }

    return resolved;
}

export function getPassThreshold(
    targetStage: number,
    rules: SrsRules = getSrsRules(),
): number {
    return targetStage >= rules.stage_mastered
        ? rules.pass_threshold_mastered
        : rules.pass_threshold_default;
}

export function getStageCooldownHours(
    stage: number,
    rules: SrsRules = getSrsRules(),
): number | null {
    return rules.stage_cooldown_hours[stage] ?? null;
}

export function getStageFailureCooldownHours(
    targetStage: number,
    rules: SrsRules = getSrsRules(),
): number | null {
    return rules.stage_failure_cooldown_hours[targetStage] ?? null;
}

/** Determine group learning status (mirrors App\Actions\DetermineGroupStatus). */
export function determineLocalGroupStatus(
    record: LocalLearningProgress | null | undefined,
    now: Date = new Date(),
    rules: SrsRules = getSrsRules(),
): GroupProgressSummary {
    const raw = record?.stage ?? rules.stage_unstarted;
    const stage = raw > rules.stage_unstarted ? raw : rules.stage_unstarted;
    const nextReviewAt = record?.next_review_at ?? null;
    const diffMs =
        stage > rules.stage_unstarted &&
        stage < rules.stage_mastered &&
        nextReviewAt
            ? Date.parse(nextReviewAt) - now.getTime()
            : 0;

    let status: GroupStatusValue = 'not_started';
    if (stage >= rules.stage_mastered) {
        status = 'completed';
    } else if (stage > rules.stage_unstarted) {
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
    rules: SrsRules = getSrsRules(),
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
            (stagesByLevel.get(r.level_id) ?? 0) + clampStage(r.stage, rules),
        );
    }

    const result: Record<number, LevelProgressSummaryItem> = {};
    for (const level of levels) {
        const total = stagesByLevel.get(level.id) ?? 0;
        const rawCount = level.groups_count ?? 0;
        const max =
            (Number.isFinite(rawCount) ? Math.max(0, rawCount) : 0) *
            rules.stage_mastered;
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
    rules: SrsRules = getSrsRules(),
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
        const summary = determineLocalGroupStatus(record, now, rules);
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
    rules: SrsRules = getSrsRules(),
): LocalLearningProgress {
    const now = input.now ?? new Date();
    const currentStage = clampStage(currentRecord?.stage, rules);
    const safeScore = Number.isFinite(input.score) ? input.score : 0;

    let stage = rules.stage_mastered;
    let lastScore = safeScore;
    let hours: number | null = null;

    if (currentStage >= rules.stage_mastered) {
        const prev = currentRecord?.last_score;
        const base =
            typeof prev === 'number' && Number.isFinite(prev)
                ? prev
                : rules.pass_threshold_mastered;
        lastScore = Math.max(base, safeScore);
    } else {
        const target = currentStage + 1;
        const passed = safeScore >= getPassThreshold(target, rules);
        stage = passed ? target : currentStage;
        hours = passed
            ? getStageCooldownHours(stage, rules)
            : getStageFailureCooldownHours(target, rules);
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

/** Find the highest-priority ready review group excluding the given group ID (mirrors App\Actions\GetNextReadyReviewGroup). */
export function findNextReadyReviewGroup(
    records: LocalLearningProgress[],
    excludeGroupId: number,
    now: Date = new Date(),
    rules: SrsRules = getSrsRules(),
): NextReadyReviewGroupMatch | null {
    const deduped = new Map<number, LocalLearningProgress>();
    for (const record of records) {
        deduped.set(record.group_id, record);
    }

    const masteredRetryHours =
        getStageFailureCooldownHours(rules.stage_mastered, rules) ?? 0;
    const ready: {
        groupId: number;
        stage: number;
        isFailed: boolean;
        nextReviewTimestamp: number;
    }[] = [];

    for (const record of deduped.values()) {
        if (record.group_id === excludeGroupId) {
            continue;
        }

        const stage = clampStage(record.stage, rules);
        if (stage <= rules.stage_unstarted || stage >= rules.stage_mastered) {
            continue;
        }

        if (determineLocalGroupStatus(record, now, rules).status !== 'ready') {
            continue;
        }

        const nextReviewMs = record.next_review_at
            ? Date.parse(record.next_review_at)
            : NaN;
        const lastReviewedMs = record.last_reviewed_at
            ? Date.parse(record.last_reviewed_at)
            : NaN;

        const isMasteredRetryWindow =
            record.next_review_at === null ||
            (Number.isFinite(nextReviewMs) &&
                Number.isFinite(lastReviewedMs) &&
                (nextReviewMs - lastReviewedMs) / HOUR_MS <=
                    masteredRetryHours);

        const isMasteredFailed =
            stage === rules.stage_mastered - 1 &&
            record.last_score < rules.pass_threshold_mastered &&
            isMasteredRetryWindow;
        const isFailed =
            record.last_score < rules.pass_threshold_default ||
            isMasteredFailed;

        ready.push({
            groupId: record.group_id,
            stage,
            isFailed,
            nextReviewTimestamp: Number.isFinite(nextReviewMs)
                ? nextReviewMs
                : 0,
        });
    }

    if (ready.length === 0) {
        return null;
    }

    ready.sort((a, b) => {
        if (a.isFailed !== b.isFailed) {
            return a.isFailed ? -1 : 1;
        }
        if (a.nextReviewTimestamp !== b.nextReviewTimestamp) {
            return a.nextReviewTimestamp - b.nextReviewTimestamp;
        }
        return a.groupId - b.groupId;
    });

    const first = ready[0];
    return {
        groupId: first.groupId,
        targetStage: Math.min(rules.stage_mastered, first.stage + 1),
        remainingCount: ready.length,
    };
}
