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

export type MultipleChoiceQuizType =
    | 'word_to_definition'
    | 'definition_to_word'
    | 'audio_to_definition';

export type QuizMode = 'standard' | 'listening' | 'sentence_cloze' | 'spelling';

export interface SentenceSegment {
    type: 'text' | 'blank';
    text: string;
}

export interface MultipleChoiceQuestionPayload {
    quiz_type: MultipleChoiceQuizType;
    options: QuizOptionPayload[];
}

export interface SentenceClozeQuestionPayload {
    quiz_type: 'sentence_cloze';
    options: QuizOptionPayload[];
    sentence_segments: SentenceSegment[];
    sentence_translation?: string | null;
}

export interface SpellingQuestionPayload {
    quiz_type: 'spelling';
    blank_start: number;
    blank_length: number;
}

export type SessionQuizPayload =
    | MultipleChoiceQuestionPayload
    | SentenceClozeQuestionPayload
    | SpellingQuestionPayload;

export interface SessionStep<TQuiz = SessionQuizPayload> {
    id: string;
    kind: 'intro' | 'quiz';
    vocabulary_id: number;
    quiz: TQuiz | null;
    fallback_quiz?: MultipleChoiceQuestionPayload | null;
}

export interface QuizSessionData<TQuiz = SessionQuizPayload> {
    vocabularies: Record<number, VocabularyPayload>;
    steps: SessionStep<TQuiz>[];
    correct_audio_url: string;
    wrong_audio_url: string;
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
