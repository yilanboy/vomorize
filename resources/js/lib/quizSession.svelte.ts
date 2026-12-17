import { audioPlayer } from '@/lib/audioPlayer.svelte';
import type {
    MistakeReviewItem,
    QuizOptionPayload,
    QuizQuestionPayload,
    SessionStep,
    SpellingQuestionPayload,
    VocabularyPayload,
} from '@/types/quiz';

export type SessionQuizPayload = QuizQuestionPayload | SpellingQuestionPayload;

export interface QuizSessionSource<
    TQuiz extends SessionQuizPayload = SessionQuizPayload,
> {
    vocabularies: Record<number, VocabularyPayload>;
    steps: SessionStep<TQuiz>[];
    correct_audio_url?: string;
    wrong_audio_url?: string;
}

export interface QuizSessionResult {
    correctCount: number;
    quizStepCount: number;
    score: number;
    mistakes: MistakeReviewItem[];
}

export interface CreateQuizSessionOptions<
    TQuiz extends SessionQuizPayload = SessionQuizPayload,
> {
    getSource: () => QuizSessionSource<TQuiz> | null | undefined;
    fallbackTotalSteps?: number | (() => number);
    canDisableListening?: () => boolean;
    onComplete?: (result: QuizSessionResult) => void | Promise<void>;
    onAdvance?: (nextIndex: number) => void;
    playSfx?: (url: string, id: 'sfx-correct' | 'sfx-wrong') => void;
    stopAudio?: () => void;
}

export interface QuizSessionController<
    TQuiz extends SessionQuizPayload = SessionQuizPayload,
> {
    readonly currentIndex: number;
    readonly selectedOptionId: number | null;
    readonly spellingAnswered: boolean;
    readonly listeningDisabled: boolean;
    readonly correctAnswersCount: number;
    readonly mistakes: MistakeReviewItem[];
    readonly completed: boolean;
    readonly finalScore: number;
    readonly retryGeneration: number;
    readonly totalSteps: number;
    readonly quizStepCount: number;
    readonly currentStep: SessionStep<TQuiz> | null;
    readonly currentVocabulary: VocabularyPayload | null;
    readonly activeQuiz: TQuiz | QuizQuestionPayload | null;
    readonly hasAnswered: boolean;
    readonly isIntroStep: boolean;
    readonly isIntroAutoPlayPending: boolean;
    readonly canAdvance: boolean;
    readonly isLastStep: boolean;
    readonly displayStep: number;
    readonly progressPercent: number;
    readonly showListeningToggle: boolean;
    readonly showFooter: boolean;
    selectOption: (option: QuizOptionPayload) => void;
    submitSpellingResult: (isCorrect: boolean) => void;
    markIntroAutoPlayComplete: (stepId: string) => void;
    disableListening: () => void;
    advance: () => boolean;
    reset: () => void;
}

const DEFAULT_PRELOAD_WINDOW = 6;

function defaultPlaySfx(url: string, id: 'sfx-correct' | 'sfx-wrong'): void {
    void audioPlayer.play(url, id);
}

function defaultStopAudio(): void {
    audioPlayer.stop();
}

/**
 * Collect deduplicated audio URLs for a sliding window starting at `startIndex`.
 * Prioritizes word audio over sentence audio to avoid a mount-time preload storm.
 */
export function collectPreloadUrls<TQuiz extends SessionQuizPayload>(
    source: QuizSessionSource<TQuiz> | null | undefined,
    startIndex: number,
    windowSize = DEFAULT_PRELOAD_WINDOW,
    includeSfx = false,
): string[] {
    if (!source) {
        return [];
    }

    const urls = new Set<string>();

    if (includeSfx) {
        if (source.correct_audio_url) {
            urls.add(source.correct_audio_url);
        }
        if (source.wrong_audio_url) {
            urls.add(source.wrong_audio_url);
        }
    }

    const from = Math.max(0, startIndex);
    const to = Math.min(source.steps.length, from + Math.max(0, windowSize));

    for (let index = from; index < to; index++) {
        const step = source.steps[index];
        const wordAudioUrl = step
            ? source.vocabularies[step.vocabulary_id]?.word_audio_url
            : undefined;
        if (wordAudioUrl) {
            urls.add(wordAudioUrl);
        }
    }

    return [...urls];
}

export function createQuizSession<
    TQuiz extends SessionQuizPayload = SessionQuizPayload,
>(options: CreateQuizSessionOptions<TQuiz>): QuizSessionController<TQuiz> {
    const playSfx = options.playSfx ?? defaultPlaySfx;
    const stopAudio = options.stopAudio ?? defaultStopAudio;

    let currentIndex = $state(0);
    let selectedOptionId = $state<number | null>(null);
    let spellingAnswered = $state(false);
    let answeredWithFallback = $state<boolean | null>(null);
    let unlockedIntroStepId = $state<string | null>(null);
    let listeningDisabled = $state(false);
    let correctAnswersCount = $state(0);
    let mistakes = $state<MistakeReviewItem[]>([]);
    let completed = $state(false);
    let finalScore = $state(0);
    let retryGeneration = $state(0);

    const vocabularies = $derived(options.getSource()?.vocabularies ?? {});
    const steps = $derived(options.getSource()?.steps ?? []);
    const totalSteps = $derived.by(() => {
        if (steps.length > 0) {
            return steps.length;
        }
        if (typeof options.fallbackTotalSteps === 'function') {
            return options.fallbackTotalSteps();
        }
        return options.fallbackTotalSteps ?? 0;
    });
    const quizStepCount = $derived(
        steps.filter((step) => step.kind === 'quiz').length,
    );
    const currentStep = $derived(steps[currentIndex] ?? null);
    const currentVocabulary = $derived(
        currentStep ? (vocabularies[currentStep.vocabulary_id] ?? null) : null,
    );
    const hasAnswered = $derived(selectedOptionId !== null || spellingAnswered);
    const shouldUseFallback = $derived(
        answeredWithFallback !== null
            ? answeredWithFallback
            : listeningDisabled && Boolean(currentStep?.fallback_quiz),
    );
    const activeQuiz = $derived(
        shouldUseFallback && currentStep?.fallback_quiz
            ? currentStep.fallback_quiz
            : (currentStep?.quiz ?? null),
    );
    const isIntroStep = $derived(currentStep?.kind === 'intro');
    const isIntroAutoPlayPending = $derived(
        isIntroStep &&
            !listeningDisabled &&
            Boolean(currentVocabulary?.word_audio_url) &&
            unlockedIntroStepId !== currentStep?.id,
    );
    const canAdvance = $derived(
        !completed &&
            currentStep !== null &&
            (isIntroStep ? !isIntroAutoPlayPending : hasAnswered),
    );
    const isLastStep = $derived(
        totalSteps > 0 && currentIndex + 1 >= totalSteps,
    );
    const displayStep = $derived(
        totalSteps > 0 ? Math.min(currentIndex + 1, totalSteps) : 0,
    );
    const progressPercent = $derived(
        totalSteps > 0
            ? Math.min(100, Math.round((displayStep / totalSteps) * 100))
            : 0,
    );
    const showListeningToggle = $derived(
        !completed && (options.canDisableListening?.() ?? true),
    );
    const showFooter = $derived(!completed && currentStep !== null);

    function computeScore(): number {
        const denominator = Math.max(1, quizStepCount);

        return Math.min(
            100,
            Math.max(0, Math.round((correctAnswersCount / denominator) * 100)),
        );
    }

    function recordAnswer(isCorrect: boolean): void {
        if (!currentStep) {
            return;
        }

        const source = options.getSource();
        if (isCorrect) {
            correctAnswersCount += 1;
            if (!listeningDisabled && source?.correct_audio_url) {
                playSfx(source.correct_audio_url, 'sfx-correct');
            }
            return;
        }

        if (!listeningDisabled && source?.wrong_audio_url) {
            playSfx(source.wrong_audio_url, 'sfx-wrong');
        }

        const target = currentVocabulary;
        if (target && !mistakes.some((mistake) => mistake.id === target.id)) {
            mistakes = [...mistakes, target];
        }
    }

    function selectOption(option: QuizOptionPayload): void {
        if (
            completed ||
            hasAnswered ||
            !currentStep ||
            currentStep.kind !== 'quiz' ||
            !activeQuiz ||
            !('correct_option_id' in activeQuiz)
        ) {
            return;
        }

        answeredWithFallback =
            listeningDisabled && Boolean(currentStep.fallback_quiz);
        selectedOptionId = option.id;
        recordAnswer(option.id === activeQuiz.correct_option_id);
    }

    function submitSpellingResult(isCorrect: boolean): void {
        if (
            completed ||
            hasAnswered ||
            !currentStep ||
            currentStep.kind !== 'quiz'
        ) {
            return;
        }

        answeredWithFallback =
            listeningDisabled && Boolean(currentStep.fallback_quiz);
        spellingAnswered = true;
        recordAnswer(isCorrect);
    }

    function markIntroAutoPlayComplete(stepId: string): void {
        if (currentStep?.kind === 'intro' && currentStep.id === stepId) {
            unlockedIntroStepId = stepId;
        }
    }

    function disableListening(): void {
        if (completed || !(options.canDisableListening?.() ?? true)) {
            return;
        }

        stopAudio();
        listeningDisabled = true;
    }

    function advance(): boolean {
        if (!canAdvance) {
            return false;
        }

        stopAudio();
        selectedOptionId = null;
        spellingAnswered = false;
        answeredWithFallback = null;
        unlockedIntroStepId = null;

        if (currentIndex + 1 >= totalSteps) {
            const score = computeScore();
            finalScore = score;
            completed = true;
            void options.onComplete?.({
                correctCount: correctAnswersCount,
                quizStepCount,
                score,
                mistakes: [...mistakes],
            });
            return true;
        }

        currentIndex += 1;
        options.onAdvance?.(currentIndex);
        return true;
    }

    function reset(): void {
        stopAudio();
        listeningDisabled = false;
        currentIndex = 0;
        selectedOptionId = null;
        spellingAnswered = false;
        answeredWithFallback = null;
        unlockedIntroStepId = null;
        correctAnswersCount = 0;
        mistakes = [];
        completed = false;
        finalScore = 0;
        retryGeneration += 1;
    }

    return {
        get currentIndex() {
            return currentIndex;
        },
        get selectedOptionId() {
            return selectedOptionId;
        },
        get spellingAnswered() {
            return spellingAnswered;
        },
        get listeningDisabled() {
            return listeningDisabled;
        },
        get correctAnswersCount() {
            return correctAnswersCount;
        },
        get mistakes() {
            return mistakes;
        },
        get completed() {
            return completed;
        },
        get finalScore() {
            return finalScore;
        },
        get retryGeneration() {
            return retryGeneration;
        },
        get totalSteps() {
            return totalSteps;
        },
        get quizStepCount() {
            return quizStepCount;
        },
        get currentStep() {
            return currentStep;
        },
        get currentVocabulary() {
            return currentVocabulary;
        },
        get activeQuiz() {
            return activeQuiz;
        },
        get hasAnswered() {
            return hasAnswered;
        },
        get isIntroStep() {
            return isIntroStep;
        },
        get isIntroAutoPlayPending() {
            return isIntroAutoPlayPending;
        },
        get canAdvance() {
            return canAdvance;
        },
        get isLastStep() {
            return isLastStep;
        },
        get displayStep() {
            return displayStep;
        },
        get progressPercent() {
            return progressPercent;
        },
        get showListeningToggle() {
            return showListeningToggle;
        },
        get showFooter() {
            return showFooter;
        },
        selectOption,
        submitSpellingResult,
        markIntroAutoPlayComplete,
        disableListening,
        advance,
        reset,
    };
}
