<script lang="ts">
    import { onMount } from 'svelte';
    import { page, router } from '@inertiajs/svelte';
    import { destroy as complete } from '@/actions/App/Http/Controllers/CustomQuizSessionController';
    import { index as levelsIndex } from '@/actions/App/Http/Controllers/LevelController';
    import { index as quizIndex } from '@/actions/App/Http/Controllers/QuizController';
    import { show as play } from '@/actions/App/Http/Controllers/QuizPlayController';
    import AppHead from '@/components/AppHead.svelte';
    import QuizResultSummary from '@/components/quiz/QuizResultSummary.svelte';
    import QuizStepRunner from '@/components/quiz/QuizStepRunner.svelte';
    import { t } from '@/lib/i18n';
    import { createQuizSession } from '@/lib/quizSession.svelte';
    import type { CustomQuizSessionData, QuizMode } from '@/types/quiz';

    const sessionBadgeKeys: Record<QuizMode, string> = {
        standard: 'custom_quiz.top_bar.session_badge',
        listening: 'custom_quiz.top_bar.session_badge_listening',
        sentence_cloze: 'custom_quiz.top_bar.session_badge_sentence_cloze',
        spelling: 'custom_quiz.top_bar.session_badge_spelling',
    };

    let {
        session,
        questionCount,
        quizMode = 'standard',
        canDisableListening = true,
    }: {
        session: CustomQuizSessionData;
        questionCount: number;
        quizMode?: QuizMode;
        canDisableListening?: boolean;
    } = $props();

    let startTime = $state(Date.now());
    let timeSpentSeconds = $state(0);
    let runner = $state<QuizStepRunner | null>(null);

    const quizSession = createQuizSession({
        getSource: () => session,
        fallbackTotalSteps: () => questionCount,
        canDisableListening: () => canDisableListening,
        onComplete: handleQuizCompletion,
    });

    function handleQuizCompletion(): void {
        timeSpentSeconds = Math.max(
            1,
            Math.round((Date.now() - startTime) / 1000),
        );

        if (page.props.auth?.user) {
            router.post(
                complete.url(),
                {},
                {
                    preserveState: true,
                    preserveScroll: true,
                    only: ['auth'],
                },
            );
        }
    }

    function handleRetry(): void {
        runner?.navigateWithoutGuard(play.url());
    }

    function handleSettings(): void {
        runner?.navigateWithoutGuard(quizIndex.url());
    }

    function handleLevels(): void {
        runner?.navigateWithoutGuard(levelsIndex.url());
    }

    onMount(() => {
        startTime = Date.now();
    });
</script>

<AppHead
    title="{t(sessionBadgeKeys[quizMode])} ({t('custom_quiz.count_option', {
        count: questionCount,
    })})"
/>

<QuizStepRunner
    bind:this={runner}
    session={quizSession}
    source={session}
    leaveUrl={quizIndex.url()}
    leaveTitle={t('custom_quiz.top_bar.leave')}
    leaveDialog={{
        title: t('custom_quiz.top_bar.leave_dialog.title'),
        description: t('custom_quiz.top_bar.leave_dialog.description'),
        cancelText: t('custom_quiz.top_bar.leave_dialog.cancel'),
        confirmText: t('custom_quiz.top_bar.leave_dialog.confirm'),
    }}
>
    {#snippet summary()}
        <QuizResultSummary
            mode="custom"
            correctCount={quizSession.correctAnswersCount}
            totalCount={quizSession.totalSteps}
            {timeSpentSeconds}
            mistakes={quizSession.mistakes}
            onRetry={handleRetry}
            onSettings={handleSettings}
            onLevels={handleLevels}
        />
    {/snippet}
</QuizStepRunner>
