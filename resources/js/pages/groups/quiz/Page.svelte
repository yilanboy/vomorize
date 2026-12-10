<script lang="ts">
    import { onMount } from 'svelte';
    import { router } from '@inertiajs/svelte';
    import { show as showGroup } from '@/actions/App/Http/Controllers/GroupController';
    import { show as introGroup } from '@/actions/App/Http/Controllers/GroupIntroController';
    import { store as saveProgress } from '@/actions/App/Http/Controllers/GroupProgressController';
    import AppHead from '@/components/AppHead.svelte';
    import QuizResultSummary from '@/components/quiz/QuizResultSummary.svelte';
    import QuizStepRunner from '@/components/quiz/QuizStepRunner.svelte';
    import { audioPlayer } from '@/lib/audioPlayer.svelte';
    import { t } from '@/lib/i18n';
    import {
        determineLocalGroupStatus,
        learningProgressDb,
        type GroupProgressSummary,
    } from '@/lib/learningProgressDb';
    import {
        createQuizSession,
        type QuizSessionResult,
    } from '@/lib/quizSession.svelte';
    import type { Stage1SessionData } from '@/types/quiz';

    interface GroupData {
        id: number;
        sequence: number;
        level_id: number;
        level_name: string;
        vocabularies_count: number;
    }

    let {
        group,
        session,
        progress = null,
    }: {
        group: GroupData;
        session: Stage1SessionData;
        progress?: GroupProgressSummary | null;
    } = $props();

    let localProgress = $state<GroupProgressSummary | null>(null);
    let isSavingProgress = $state(false);
    let isRetrying = $state(false);
    let completedTargetStage = $state(2);
    let completedIsMasteredRetake = $state(false);
    let runner = $state<QuizStepRunner | null>(null);

    const quizSession = createQuizSession({
        getSource: () => session,
        fallbackTotalSteps: 20,
        onComplete: handleQuizCompletion,
    });

    const activeStage = $derived((progress ?? localProgress)?.stage ?? 1);
    const activeIsMasteredRetake = $derived(activeStage >= 6);
    const activeTargetStage = $derived(Math.min(6, activeStage + 1));
    const passThreshold = $derived(completedTargetStage >= 6 ? 90 : 80);
    const isPassed = $derived(
        completedIsMasteredRetake || quizSession.finalScore >= passThreshold,
    );

    async function handleQuizCompletion(
        result: QuizSessionResult,
    ): Promise<void> {
        completedTargetStage = activeTargetStage;
        completedIsMasteredRetake = activeIsMasteredRetake;
        isSavingProgress = true;

        if (progress !== null) {
            router.post(
                saveProgress.url(group.id),
                { score: result.score },
                {
                    preserveState: true,
                    preserveScroll: true,
                    only: ['progress'],
                    onFinish: () => {
                        isSavingProgress = false;
                    },
                },
            );
            return;
        }

        try {
            const updated = await learningProgressDb.recordQuizResult(
                group.id,
                group.level_id,
                result.score,
            );
            localProgress = determineLocalGroupStatus(updated);
        } finally {
            isSavingProgress = false;
        }
    }

    function handleRetry(): void {
        if (isRetrying) {
            return;
        }

        isRetrying = true;
        audioPlayer.stop();
        router.reload({
            only: ['session', 'progress'],
            onSuccess: () => {
                quizSession.reset();
                isSavingProgress = false;
                runner?.preloadCurrentWindow(true);
            },
            onFinish: () => {
                isRetrying = false;
            },
        });
    }

    function handleDone(): void {
        runner?.navigateWithoutGuard(showGroup.url(group.id));
    }

    onMount(() => {
        if (!progress) {
            void learningProgressDb.getGroupProgress(group.id).then((local) => {
                if (!local || local.stage < 1) {
                    runner?.navigateWithoutGuard(introGroup.url(group.id), {
                        replace: true,
                    });
                    return;
                }

                const resolved = determineLocalGroupStatus(local);
                if (resolved.status === 'cooldown') {
                    runner?.navigateWithoutGuard(showGroup.url(group.id), {
                        replace: true,
                    });
                    return;
                }

                localProgress = resolved;
            });
        }
    });
</script>

<AppHead
    title="{t('learning.group.title', {
        level_name: group.level_name,
        sequence: group.sequence,
    })} - {activeIsMasteredRetake
        ? t('quiz.self_test_badge')
        : t('quiz.stage_badge', { stage: activeTargetStage })}"
/>

<div
    class="flex w-full flex-col items-center"
    data-progress-ready={progress !== null || localProgress !== null
        ? 'true'
        : 'false'}
    data-progress-saved={quizSession.completed && !isSavingProgress
        ? 'true'
        : 'false'}
>
    <QuizStepRunner
        bind:this={runner}
        session={quizSession}
        source={session}
        leaveUrl={showGroup.url(group.id)}
    >
        {#snippet summary()}
            <QuizResultSummary
                score={quizSession.finalScore}
                passed={isPassed}
                groupId={group.id}
                levelId={group.level_id}
                stage={completedTargetStage}
                isMasteredRetake={completedIsMasteredRetake}
                mistakes={quizSession.mistakes}
                onRetry={handleRetry}
                onDone={handleDone}
            />
        {/snippet}
    </QuizStepRunner>
</div>
