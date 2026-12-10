<script lang="ts">
    import { onMount, type Snippet } from 'svelte';
    import { router, setLayoutProps } from '@inertiajs/svelte';
    import LeaveConfirmationDialog from '@/components/LeaveConfirmationDialog.svelte';
    import AudioToDefinitionCard from '@/components/quiz/AudioToDefinitionCard.svelte';
    import DefinitionToWordCard from '@/components/quiz/DefinitionToWordCard.svelte';
    import SentenceClozeCard from '@/components/quiz/SentenceClozeCard.svelte';
    import SpellingCard from '@/components/quiz/SpellingCard.svelte';
    import VocabularyIntroCard from '@/components/quiz/VocabularyIntroCard.svelte';
    import WordToDefinitionCard from '@/components/quiz/WordToDefinitionCard.svelte';
    import type { QuizLayoutProps } from '@/layouts/QuizLayout.svelte';
    import { audioPlayer } from '@/lib/audioPlayer.svelte';
    import { t } from '@/lib/i18n';
    import { createNavigationGuard } from '@/lib/navigationGuard';
    import {
        collectPreloadUrls,
        type QuizSessionController,
        type QuizSessionSource,
        type SessionQuizPayload,
    } from '@/lib/quizSession.svelte';
    import type {
        QuizQuestionPayload,
        SpellingQuestionPayload,
    } from '@/types/quiz';

    export interface LeaveDialogCopy {
        title?: string;
        description?: string;
        cancelText?: string;
        confirmText?: string;
    }

    const PRELOAD_WINDOW_SIZE = 6;

    let {
        session,
        source,
        leaveUrl,
        leaveTitle = '',
        leaveDialog = {},
        summary,
    }: {
        session: QuizSessionController<SessionQuizPayload>;
        source: QuizSessionSource<SessionQuizPayload> | null | undefined;
        leaveUrl: string;
        leaveTitle?: string;
        leaveDialog?: LeaveDialogCopy;
        summary: Snippet;
    } = $props();

    let isLeaveDialogOpen = $state(false);
    let pendingTargetUrl = $state<string | null>(null);

    const navigationGuard = createNavigationGuard({
        enabled: () => !session.completed,
        onBlocked: (targetUrl) => {
            pendingTargetUrl = targetUrl ?? null;
            isLeaveDialogOpen = true;
        },
    });

    const footerLabel = $derived.by(() => {
        if (session.isIntroStep) {
            return t('learning.intro.card.continue');
        }
        if (session.isLastStep) {
            return t('quiz.footer.view_results');
        }
        return t('quiz.footer.next');
    });

    export function navigateWithoutGuard(
        url: string,
        options?: { replace?: boolean },
    ): void {
        audioPlayer.stop();
        navigationGuard.bypass();
        router.visit(url, options);
    }

    export function preloadCurrentWindow(includeSfx = false): void {
        const urls = collectPreloadUrls(
            source,
            session.currentIndex,
            PRELOAD_WINDOW_SIZE,
            includeSfx,
        );
        if (urls.length > 0) {
            void audioPlayer.preload(urls);
        }
    }

    function handleLeaveClick(): void {
        if (!navigationGuard.isActive()) {
            audioPlayer.stop();
            router.visit(leaveUrl);
            return;
        }

        pendingTargetUrl = null;
        isLeaveDialogOpen = true;
    }

    function handleConfirmLeave(): void {
        const targetUrl = pendingTargetUrl;
        pendingTargetUrl = null;
        navigateWithoutGuard(targetUrl ?? leaveUrl, {
            replace: !targetUrl,
        });
    }

    function handleAdvance(): void {
        const advanced = session.advance();
        if (advanced && !session.completed) {
            const lookaheadIndex =
                session.currentIndex + PRELOAD_WINDOW_SIZE - 1;
            const urls = collectPreloadUrls(source, lookaheadIndex, 1, false);
            if (urls.length > 0) {
                void audioPlayer.preload(urls);
            }
        }
    }

    $effect.pre(() => {
        setLayoutProps<QuizLayoutProps>({
            currentStep: session.displayStep,
            totalSteps: session.totalSteps,
            leaveTitle,
            onLeave: handleLeaveClick,
            listening: session.showListeningToggle
                ? {
                      disabled: session.listeningDisabled,
                      onDisable: session.disableListening,
                  }
                : null,
            footer: session.showFooter
                ? {
                      canAdvance: session.canAdvance,
                      label: footerLabel,
                      onAdvance: handleAdvance,
                  }
                : null,
        });
    });

    onMount(() => {
        preloadCurrentWindow(true);

        return () => {
            audioPlayer.stop();
        };
    });
</script>

{#if session.completed}
    {@render summary()}
{:else if session.currentStep}
    {@const step = session.currentStep}
    {@const activeQuiz = session.activeQuiz}
    {#key `${session.retryGeneration}-${step.id}-${activeQuiz?.quiz_type ?? 'intro'}`}
        {#if step.kind === 'intro'}
            <VocabularyIntroCard
                vocabulary={step.vocabulary}
                autoPlay={!session.listeningDisabled}
                onAutoPlayComplete={() =>
                    session.markIntroAutoPlayComplete(step.id)}
            />
        {:else if step.kind === 'quiz' && activeQuiz}
            {#if activeQuiz.quiz_type === 'word_to_definition'}
                <WordToDefinitionCard
                    question={activeQuiz as QuizQuestionPayload}
                    vocabulary={step.vocabulary}
                    selectedOptionId={session.selectedOptionId}
                    onSelect={session.selectOption}
                    disabled={session.hasAnswered}
                />
            {:else if activeQuiz.quiz_type === 'definition_to_word'}
                <DefinitionToWordCard
                    question={activeQuiz as QuizQuestionPayload}
                    vocabulary={step.vocabulary}
                    selectedOptionId={session.selectedOptionId}
                    onSelect={session.selectOption}
                    disabled={session.hasAnswered}
                />
            {:else if activeQuiz.quiz_type === 'audio_to_definition'}
                <AudioToDefinitionCard
                    question={activeQuiz as QuizQuestionPayload}
                    vocabulary={step.vocabulary}
                    selectedOptionId={session.selectedOptionId}
                    autoPlay={!session.listeningDisabled}
                    onSelect={session.selectOption}
                    disabled={session.hasAnswered}
                />
            {:else if activeQuiz.quiz_type === 'sentence_cloze'}
                <SentenceClozeCard
                    question={activeQuiz as QuizQuestionPayload}
                    vocabulary={step.vocabulary}
                    selectedOptionId={session.selectedOptionId}
                    onSelect={session.selectOption}
                    disabled={session.hasAnswered}
                />
            {:else if activeQuiz.quiz_type === 'spelling'}
                <SpellingCard
                    question={activeQuiz as SpellingQuestionPayload}
                    vocabulary={step.vocabulary}
                    autoPlay={!session.listeningDisabled}
                    onResult={session.submitSpellingResult}
                    disabled={session.hasAnswered}
                />
            {/if}
        {/if}
    {/key}
{/if}

<LeaveConfirmationDialog
    bind:open={isLeaveDialogOpen}
    title={leaveDialog.title}
    description={leaveDialog.description}
    cancelText={leaveDialog.cancelText}
    confirmText={leaveDialog.confirmText}
    onConfirm={handleConfirmLeave}
/>
