import { describe, expect, it, vi } from 'vite-plus/test';
import {
    collectPreloadUrls,
    createQuizSession,
    type QuizSessionSource,
    type SessionQuizPayload,
} from '@/lib/quizSession.svelte';
import type {
    MultipleChoiceQuestionPayload,
    MultipleChoiceQuizType,
    SentenceClozeQuestionPayload,
    SessionStep,
    SpellingQuestionPayload,
    VocabularyPayload,
} from '@/types/quiz';

function createRng(seed: number): () => number {
    let state = seed >>> 0;

    return () => {
        state = (1664525 * state + 1013904223) >>> 0;
        return state / 0x100000000;
    };
}

function makeVocabulary(id: number, withAudio = true): VocabularyPayload {
    return {
        id,
        word: `word-${id}`,
        part_of_speech: 'n.',
        pronunciation: `/w${id}/`,
        definition: `definition-${id}`,
        example_sentence: `Example ${id}.`,
        example_translation: `例句 ${id}。`,
        word_audio_url: withAudio
            ? `https://example.com/vocabulary/${id}/word.mp3`
            : '',
        sentence_audio_url: withAudio
            ? `https://example.com/vocabulary/${id}/sentence.mp3`
            : '',
    };
}

function makeChoiceQuiz(
    vocabId: number,
    quizType: MultipleChoiceQuizType,
    optionOffset = 0,
): MultipleChoiceQuestionPayload {
    const wrongBase = vocabId * 100 + optionOffset;

    return {
        quiz_type: quizType,
        options: [
            { id: vocabId, text: `correct-${vocabId}` },
            { id: wrongBase + 1, text: `wrong-a-${vocabId}` },
            { id: wrongBase + 2, text: `wrong-b-${vocabId}` },
            { id: wrongBase + 3, text: `wrong-c-${vocabId}` },
        ],
    };
}

function makeSentenceClozeQuiz(vocabId: number): SentenceClozeQuestionPayload {
    const wrongBase = vocabId * 100;

    return {
        quiz_type: 'sentence_cloze',
        sentence_segments: [
            { type: 'text', text: 'Example ' },
            { type: 'blank', text: `word-${vocabId}` },
            { type: 'text', text: '.' },
        ],
        options: [
            { id: vocabId, text: `word-${vocabId}` },
            { id: wrongBase + 1, text: `wrong-a-${vocabId}` },
            { id: wrongBase + 2, text: `wrong-b-${vocabId}` },
            { id: wrongBase + 3, text: `wrong-c-${vocabId}` },
        ],
    };
}

function makeSpellingQuiz(): SpellingQuestionPayload {
    return {
        quiz_type: 'spelling',
        blank_start: 0,
        blank_length: 1,
    };
}

function makeVocabMap(
    vocabs: VocabularyPayload[],
): Record<number, VocabularyPayload> {
    return Object.fromEntries(vocabs.map((vocab) => [vocab.id, vocab]));
}

function makeStep(
    index: number,
    kind: 'intro' | 'quiz',
    vocab: VocabularyPayload,
    quiz: SessionQuizPayload | null = null,
    fallbackQuiz: MultipleChoiceQuestionPayload | null = null,
): SessionStep<SessionQuizPayload> {
    return {
        id: `step-${index + 1}-${kind}-${vocab.id}`,
        kind,
        vocabulary_id: vocab.id,
        quiz,
        fallback_quiz: fallbackQuiz,
    };
}

describe('createQuizSession invariants & bug regressions', () => {
    it('computes Stage 1 score using actual quiz step count rather than a hardcoded denominator', () => {
        // 7-word group -> 7 intro + 14 quiz steps (21 total)
        const vocabs: VocabularyPayload[] = [];
        const steps: SessionStep<SessionQuizPayload>[] = [];
        for (let i = 1; i <= 7; i++) {
            const vocab = makeVocabulary(i);
            vocabs.push(vocab);
            steps.push(makeStep(steps.length, 'intro', vocab));
            steps.push(
                makeStep(
                    steps.length,
                    'quiz',
                    vocab,
                    makeChoiceQuiz(i, 'word_to_definition'),
                ),
            );
            steps.push(
                makeStep(
                    steps.length,
                    'quiz',
                    vocab,
                    makeChoiceQuiz(i, 'definition_to_word'),
                ),
            );
        }

        const source: QuizSessionSource = {
            vocabularies: makeVocabMap(vocabs),
            steps,
        };
        const onComplete = vi.fn();
        const session = createQuizSession({
            getSource: () => source,
            onComplete,
            playSfx: vi.fn(),
            stopAudio: vi.fn(),
        });

        for (let i = 0; i < steps.length; i++) {
            const step = session.currentStep!;
            if (step.kind === 'intro') {
                expect(session.canAdvance).toBe(false);
                session.markIntroAutoPlayComplete(step.id);
                expect(session.canAdvance).toBe(true);
            } else {
                const quiz = session.activeQuiz;
                if (quiz && 'options' in quiz) {
                    session.selectOption(quiz.options[0]); // always correct
                }
            }
            expect(session.advance()).toBe(true);
        }

        expect(session.completed).toBe(true);
        expect(session.finalScore).toBe(100);
        expect(onComplete).toHaveBeenCalledTimes(1);
        expect(onComplete).toHaveBeenCalledWith({
            correctCount: 14,
            quizStepCount: 14,
            score: 100,
            mistakes: [],
        });
    });

    it('keeps activeQuiz stable after answering even if listening is disabled mid-step', () => {
        const vocab1 = makeVocabulary(1);
        const vocab2 = makeVocabulary(2);
        const audioQuiz1 = makeChoiceQuiz(1, 'audio_to_definition', 0);
        const fallbackQuiz1 = makeChoiceQuiz(1, 'word_to_definition', 5);
        const audioQuiz2 = makeChoiceQuiz(2, 'audio_to_definition', 0);
        const fallbackQuiz2 = makeChoiceQuiz(2, 'word_to_definition', 5);

        const source: QuizSessionSource = {
            vocabularies: makeVocabMap([vocab1, vocab2]),
            steps: [
                makeStep(0, 'quiz', vocab1, audioQuiz1, fallbackQuiz1),
                makeStep(1, 'quiz', vocab2, audioQuiz2, fallbackQuiz2),
            ],
        };

        const session = createQuizSession({
            getSource: () => source,
            playSfx: vi.fn(),
            stopAudio: vi.fn(),
        });

        // Answer step 1 as audio_to_definition first
        expect(session.activeQuiz?.quiz_type).toBe('audio_to_definition');
        session.selectOption(audioQuiz1.options[0]);
        expect(session.selectedOptionId).toBe(vocab1.id);

        // Disable listening BEFORE advancing -> step 1 must NOT swap to fallback_quiz
        session.disableListening();
        expect(session.activeQuiz?.quiz_type).toBe('audio_to_definition');
        expect(session.selectedOptionId).toBe(vocab1.id);

        // Advance to step 2 -> step 2 IS unanswered so it uses fallback_quiz
        expect(session.advance()).toBe(true);
        expect(session.activeQuiz?.quiz_type).toBe('word_to_definition');

        // Answering step 2 keeps it on fallback_quiz (does NOT flip back to audio_to_definition)
        session.selectOption(fallbackQuiz2.options[0]);
        expect(session.activeQuiz?.quiz_type).toBe('word_to_definition');
        expect(session.correctAnswersCount).toBe(2);
    });

    it('switches an unanswered audio_to_definition question to fallback_quiz when listening is disabled', () => {
        const vocab = makeVocabulary(1);
        const audioQuiz = makeChoiceQuiz(1, 'audio_to_definition');
        const fallbackQuiz = makeChoiceQuiz(1, 'word_to_definition', 5);

        const source: QuizSessionSource = {
            vocabularies: makeVocabMap([vocab]),
            steps: [makeStep(0, 'quiz', vocab, audioQuiz, fallbackQuiz)],
        };

        const session = createQuizSession({
            getSource: () => source,
            playSfx: vi.fn(),
            stopAudio: vi.fn(),
        });

        expect(session.activeQuiz?.quiz_type).toBe('audio_to_definition');
        session.disableListening();
        expect(session.activeQuiz?.quiz_type).toBe('word_to_definition');
    });

    it('gates intro step advancement on initial auto-play only and ignores stale step completions', () => {
        const vocab1 = makeVocabulary(1);
        const vocab2 = makeVocabulary(2);
        const source: QuizSessionSource = {
            vocabularies: makeVocabMap([vocab1, vocab2]),
            steps: [makeStep(0, 'intro', vocab1), makeStep(1, 'intro', vocab2)],
        };

        const session = createQuizSession({
            getSource: () => source,
            playSfx: vi.fn(),
            stopAudio: vi.fn(),
        });

        // Locked immediately on entry
        expect(session.canAdvance).toBe(false);
        expect(session.advance()).toBe(false);

        // Wrong step id is ignored
        session.markIntroAutoPlayComplete('step-2-intro-2');
        expect(session.canAdvance).toBe(false);

        // Current step completion unlocks
        session.markIntroAutoPlayComplete('step-1-intro-1');
        expect(session.canAdvance).toBe(true);
        expect(session.advance()).toBe(true);

        // Step 2 starts locked again; stale step-1 callback does not unlock step 2
        expect(session.canAdvance).toBe(false);
        session.markIntroAutoPlayComplete('step-1-intro-1');
        expect(session.canAdvance).toBe(false);

        // Disabling listening unlocks immediately
        session.disableListening();
        expect(session.canAdvance).toBe(true);
    });

    it('deduplicates preload URLs within the sliding window and skips sentence audio', () => {
        const vocab1 = makeVocabulary(1);
        const vocab2 = makeVocabulary(2);
        const vocab3 = makeVocabulary(3);

        const source: QuizSessionSource = {
            vocabularies: makeVocabMap([vocab1, vocab2, vocab3]),
            correct_audio_url: 'https://example.com/sfx/correct.mp3',
            wrong_audio_url: 'https://example.com/sfx/wrong.mp3',
            steps: [
                makeStep(0, 'intro', vocab1),
                makeStep(
                    1,
                    'quiz',
                    vocab1,
                    makeChoiceQuiz(1, 'word_to_definition'),
                ),
                makeStep(2, 'intro', vocab2),
                makeStep(
                    3,
                    'quiz',
                    vocab3,
                    makeChoiceQuiz(3, 'word_to_definition'),
                ),
            ],
        };

        const initial = collectPreloadUrls(source, 0, 3, true);
        expect(initial).toEqual([
            'https://example.com/sfx/correct.mp3',
            'https://example.com/sfx/wrong.mp3',
            'https://example.com/vocabulary/1/word.mp3',
            'https://example.com/vocabulary/2/word.mp3',
        ]);

        const lookahead = collectPreloadUrls(source, 3, 1, false);
        expect(lookahead).toEqual([
            'https://example.com/vocabulary/3/word.mp3',
        ]);
    });

    it('resolves currentVocabulary from normalized dictionary and deduplicates mistakes by vocabulary_id', () => {
        const vocab1 = makeVocabulary(1);
        const quiz1 = makeChoiceQuiz(1, 'word_to_definition', 0);
        const quiz2 = makeChoiceQuiz(1, 'definition_to_word', 5);
        const source: QuizSessionSource = {
            vocabularies: makeVocabMap([vocab1]),
            steps: [
                makeStep(0, 'quiz', vocab1, quiz1),
                makeStep(1, 'quiz', vocab1, quiz2),
            ],
        };

        const session = createQuizSession({
            getSource: () => source,
            playSfx: vi.fn(),
            stopAudio: vi.fn(),
        });

        expect(session.currentVocabulary).toEqual(vocab1);
        session.selectOption(quiz1.options[1]); // wrong
        expect(session.advance()).toBe(true);
        expect(session.currentVocabulary).toEqual(vocab1);
        session.selectOption(quiz2.options[1]); // wrong again for same vocabulary_id
        expect(session.mistakes).toHaveLength(1);
        expect(session.mistakes[0].id).toBe(vocab1.id);
    });
});

describe('createQuizSession property tests (randomized sessions & operations)', () => {
    it('maintains all session state-machine invariants across randomized step layouts and command sequences', () => {
        for (let seed = 1; seed <= 60; seed++) {
            const rand = createRng(seed * 48271);
            const vocabCount = 1 + Math.floor(rand() * 10);
            const vocabs = Array.from({ length: vocabCount }, (_, idx) =>
                makeVocabulary(idx + 1, rand() > 0.15),
            );

            const stepCount = 1 + Math.floor(rand() * 24);
            const steps: SessionStep<SessionQuizPayload>[] = [];

            for (let i = 0; i < stepCount; i++) {
                const vocab = vocabs[Math.floor(rand() * vocabs.length)];
                const isIntro = rand() < 0.3;
                if (isIntro) {
                    steps.push(makeStep(i, 'intro', vocab));
                } else {
                    const roll = rand();
                    if (roll < 0.25) {
                        steps.push(
                            makeStep(
                                i,
                                'quiz',
                                vocab,
                                makeChoiceQuiz(
                                    vocab.id,
                                    'audio_to_definition',
                                    0,
                                ),
                                makeChoiceQuiz(
                                    vocab.id,
                                    'word_to_definition',
                                    5,
                                ),
                            ),
                        );
                    } else if (roll < 0.5) {
                        steps.push(
                            makeStep(
                                i,
                                'quiz',
                                vocab,
                                makeChoiceQuiz(vocab.id, 'word_to_definition'),
                            ),
                        );
                    } else if (roll < 0.7) {
                        steps.push(
                            makeStep(
                                i,
                                'quiz',
                                vocab,
                                makeChoiceQuiz(vocab.id, 'definition_to_word'),
                            ),
                        );
                    } else if (roll < 0.85) {
                        steps.push(
                            makeStep(
                                i,
                                'quiz',
                                vocab,
                                makeSentenceClozeQuiz(vocab.id),
                            ),
                        );
                    } else {
                        steps.push(
                            makeStep(i, 'quiz', vocab, makeSpellingQuiz()),
                        );
                    }
                }
            }

            const canDisableListening = rand() > 0.25;
            const source: QuizSessionSource = {
                vocabularies: makeVocabMap(vocabs),
                steps,
                correct_audio_url: 'https://example.com/sfx/correct.mp3',
                wrong_audio_url: 'https://example.com/sfx/wrong.mp3',
            };

            let completeCallCount = 0;
            const session = createQuizSession({
                getSource: () => source,
                canDisableListening: () => canDisableListening,
                onComplete: () => {
                    completeCallCount += 1;
                },
                playSfx: vi.fn(),
                stopAudio: vi.fn(),
            });

            // Reference model
            let expectedCorrect = 0;
            const expectedMistakeIds = new Set<number>();
            let prevProgress = 0;
            let lockedAnsweredQuizType: string | null = null;
            let prevRetryGen = session.retryGeneration;
            const totalQuizSteps = steps.filter(
                (s) => s.kind === 'quiz',
            ).length;

            for (let op = 0; op < 80; op++) {
                const action = Math.floor(rand() * 7);

                if (action === 0) {
                    // Select choice option (correct or wrong)
                    const active = session.activeQuiz;
                    const wasAnswered = session.hasAnswered;
                    const wasCompleted = session.completed;
                    if (active && 'options' in active) {
                        const pickCorrect = rand() < 0.6;
                        const option = pickCorrect
                            ? active.options[0]
                            : active.options[1];
                        session.selectOption(option);

                        if (
                            !wasCompleted &&
                            !wasAnswered &&
                            session.currentStep?.kind === 'quiz'
                        ) {
                            lockedAnsweredQuizType = active.quiz_type;
                            if (pickCorrect) {
                                expectedCorrect += 1;
                            } else {
                                expectedMistakeIds.add(
                                    session.currentStep.vocabulary_id,
                                );
                            }
                        }
                    }
                } else if (action === 1) {
                    // Submit spelling result
                    const wasAnswered = session.hasAnswered;
                    const wasCompleted = session.completed;
                    const isCorrect = rand() < 0.6;
                    const step = session.currentStep;
                    if (
                        step?.kind === 'quiz' &&
                        session.activeQuiz?.quiz_type === 'spelling'
                    ) {
                        session.submitSpellingResult(isCorrect);
                        if (!wasCompleted && !wasAnswered) {
                            lockedAnsweredQuizType = 'spelling';
                            if (isCorrect) {
                                expectedCorrect += 1;
                            } else {
                                expectedMistakeIds.add(step.vocabulary_id);
                            }
                        }
                    }
                } else if (action === 2) {
                    // Mark intro auto-play complete (current or random stale id)
                    const stepId =
                        rand() < 0.7 && session.currentStep
                            ? session.currentStep.id
                            : steps[Math.floor(rand() * steps.length)].id;
                    session.markIntroAutoPlayComplete(stepId);
                } else if (action === 3) {
                    // Disable listening
                    session.disableListening();
                } else if (action === 4 || action === 5) {
                    // Attempt advance
                    const wasCanAdvance = session.canAdvance;
                    const advanced = session.advance();
                    expect(advanced).toBe(wasCanAdvance);
                    if (advanced && !session.completed) {
                        lockedAnsweredQuizType = null;
                    }
                } else if (action === 6 && rand() < 0.1) {
                    // Reset / Retry
                    session.reset();
                    expectedCorrect = 0;
                    expectedMistakeIds.clear();
                    prevProgress = 0;
                    lockedAnsweredQuizType = null;
                    completeCallCount = 0;
                    expect(session.retryGeneration).toBe(prevRetryGen + 1);
                    prevRetryGen = session.retryGeneration;
                }

                // Invariant 1: index and progress bounds + monotonicity
                expect(session.currentIndex).toBeGreaterThanOrEqual(0);
                expect(session.currentIndex).toBeLessThan(steps.length);
                expect(session.displayStep).toBe(session.currentIndex + 1);
                expect(session.progressPercent).toBeGreaterThan(0);
                expect(session.progressPercent).toBeLessThanOrEqual(100);
                expect(session.progressPercent).toBeGreaterThanOrEqual(
                    prevProgress,
                );
                prevProgress = session.progressPercent;

                // Invariant 2: correct count & mistakes exactness + deduplication
                expect(session.correctAnswersCount).toBe(expectedCorrect);
                expect(session.correctAnswersCount).toBeLessThanOrEqual(
                    totalQuizSteps,
                );
                const mistakeIds = session.mistakes.map((m) => m.id);
                expect(new Set(mistakeIds).size).toBe(mistakeIds.length);
                expect(new Set(mistakeIds)).toEqual(expectedMistakeIds);

                // Invariant 3: already-answered step never switches quiz_type
                if (session.hasAnswered && lockedAnsweredQuizType !== null) {
                    expect(session.activeQuiz?.quiz_type).toBe(
                        lockedAnsweredQuizType,
                    );
                }

                // Invariant 4: listening toggle visibility obeys mode and completion
                if (session.completed) {
                    expect(session.showListeningToggle).toBe(false);
                    expect(session.showFooter).toBe(false);
                    expect(session.canAdvance).toBe(false);
                    expect(completeCallCount).toBe(1);
                    expect(session.finalScore).toBe(
                        Math.round(
                            (expectedCorrect / Math.max(1, totalQuizSteps)) *
                                100,
                        ),
                    );
                } else {
                    expect(session.showListeningToggle).toBe(
                        canDisableListening,
                    );
                    expect(session.showFooter).toBe(true);
                }
            }
        }
    });
});
