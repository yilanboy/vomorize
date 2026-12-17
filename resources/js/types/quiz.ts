import type { GroupProgressSummary } from './learning';

export interface VocabularyPayload {
    id: number;
    group_id?: number;
    word: string;
    part_of_speech: string;
    pronunciation: string;
    definition: string;
    example_sentence: string;
    example_translation: string;
    word_audio_url: string;
    sentence_audio_url: string;
}

export interface QuizOptionPayload {
    id: number;
    text: string;
}

export type QuizType =
    | 'word_to_definition'
    | 'definition_to_word'
    | 'audio_to_definition'
    | 'sentence_cloze'
    | 'spelling';

export type QuizMode = 'standard' | 'listening' | 'sentence_cloze' | 'spelling';

export interface SentenceSegment {
    type: 'text' | 'blank';
    text: string;
}

export interface QuizQuestionPayload {
    quiz_type: QuizType;
    stem: string;
    audio_url: string;
    options: QuizOptionPayload[];
    correct_option_id: number;
    sentence_segments?: SentenceSegment[];
    sentence_translation?: string | null;
}

export interface SpellingSlot {
    is_blank: boolean;
    char: string;
}

export interface SpellingTile {
    slot_index: number;
    char: string;
}

export interface SpellingQuestionPayload {
    quiz_type: 'spelling';
    stem: string;
    audio_url: string;
    target_word: string;
    slots: SpellingSlot[];
    tiles: SpellingTile[];
}

export interface SessionStep<
    TQuiz = QuizQuestionPayload | SpellingQuestionPayload,
> {
    id: string;
    step_index: number;
    kind: 'intro' | 'quiz';
    vocabulary_id: number;
    quiz: TQuiz | null;
    fallback_quiz?: QuizQuestionPayload | null;
}

export interface Stage1SessionData {
    vocabularies: Record<number, VocabularyPayload>;
    steps: SessionStep<QuizQuestionPayload>[];
    correct_audio_url: string;
    wrong_audio_url: string;
}

export interface CustomQuizSessionData {
    vocabularies: Record<number, VocabularyPayload>;
    steps: SessionStep<QuizQuestionPayload | SpellingQuestionPayload>[];
    correct_audio_url: string;
    wrong_audio_url: string;
    question_count: number;
}

export type MistakeReviewItem = VocabularyPayload;

export interface NextReadyGroupItem {
    group_id: number;
    group_title?: string | null;
    target_stage: number;
    review_url: string;
    remaining_count: number;
}

export interface SaveGroupProgressResponse {
    progress: GroupProgressSummary;
    next_ready_group: NextReadyGroupItem | null;
}
