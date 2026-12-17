export type GroupStatusValue =
    | 'not_started'
    | 'cooldown'
    | 'ready'
    | 'completed';

export interface SrsRules {
    stage_unstarted: number;
    stage_mastered: number;
    pass_threshold_default: number;
    pass_threshold_mastered: number;
    stage_cooldown_hours: Readonly<Record<number, number | null>>;
    stage_failure_cooldown_hours: Readonly<Record<number, number | null>>;
}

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

export interface LevelItem {
    id: number;
    name: string;
    description: string;
    vocabularies_count?: number;
    groups_count: number;
}

export interface GroupSummary {
    id: number;
    sequence: number;
    vocabularies_count: number;
}

export interface GroupDetail extends GroupSummary {
    level_id: number;
    level_name: string;
    prev_group_id?: number | null;
    next_group_id?: number | null;
}
