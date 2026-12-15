export type GroupStatusValue =
    | 'not_started'
    | 'cooldown'
    | 'ready'
    | 'completed';

export interface LocalLearningProgress {
    group_id: number;
    level_id: number;
    stage: number;
    last_score: number;
    last_reviewed_at: string;
    next_review_at: string | null;
}

export interface GroupProgressSummary {
    status: GroupStatusValue;
    stage: number;
    next_review_at: string | null;
    cooldown_remaining_seconds: number | null;
}

export interface LevelProgressSummaryItem {
    total_stages: number;
    max_stages: number;
    mastery_percentage: number;
}

export interface LevelStatusCounts {
    all: number;
    ready: number;
    cooldown: number;
    not_started: number;
    completed: number;
}

export interface LevelGroupsProgressData {
    groups: Record<number, GroupProgressSummary>;
    counts: LevelStatusCounts;
}
