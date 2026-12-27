<script lang="ts">
    import { onMount } from 'svelte';
    import { page, router, useHttp } from '@inertiajs/svelte';
    import { show as showGroup } from '@/actions/App/Http/Controllers/GroupController';
    import { show as introGroup } from '@/actions/App/Http/Controllers/GroupIntroController';
    import { show as quizGroup } from '@/actions/App/Http/Controllers/GroupQuizController';
    import { store as saveProgress } from '@/actions/App/Http/Controllers/GroupProgressController';
    import AppHead from '@/components/AppHead.svelte';
    import QuizResultSummary from '@/components/quiz/QuizResultSummary.svelte';
    import QuizStepRunner from '@/components/quiz/QuizStepRunner.svelte';
    import { audioPlayer } from '@/lib/audioPlayer.svelte';
    import { t } from '@/lib/i18n';
    import { learningProgressDb } from '@/lib/learningProgressDb';
    import {
        createQuizSession,
        type QuizSessionResult,
    } from '@/lib/quizSession.svelte';
    import { getPassThreshold } from '@/lib/srsProgress';
    import type {
        GroupDetail,
        GroupProgressSummary,
        MultipleChoiceQuestionPayload,
        NextReadyGroupItem,
        QuizSessionData,
        SaveGroupProgressResponse,
    } from '@/types';

    let {
        group,
        session,
        progress = null,
    }: {
        group: GroupDetail;
        session: QuizSessionData<MultipleChoiceQuestionPayload>;
        progress?: GroupProgressSummary | null;
    } = $props();

    let localProgress = $state<GroupProgressSummary | null>(null);
    let savedProgress = $state<GroupProgressSummary | null>(null);
    let localNextReadyGroup = $state<NextReadyGroupItem | null>(null);
    let savedNextReadyGroup = $state<NextReadyGroupItem | null>(null);
    let isSavingProgress = $state(false);
    let isRetrying = $state(false);
    let completedTargetStage = $state(2);
    let completedIsMasteredRetake = $state(false);
    let runner = $state<QuizStepRunner | null>(null);

    const saveProgressHttp = useHttp<
        { score: number },
        SaveGroupProgressResponse
    >({ score: 0 });

    const quizSession = createQuizSession({
        getSource: () => session,
        fallbackTotalSteps: () => page.props.vocabularyPerGroup * 2,
        onComplete: handleQuizCompletion,
    });

    const isAuthenticated = $derived(page.props.auth.user !== null);
    const srsRules = $derived(page.props.srsRules);
    const resolvedProgress = $derived(
        savedProgress ?? progress ?? localProgress,
    );
    const activeStage = $derived(resolvedProgress?.stage ?? 1);
    const activeIsMasteredRetake = $derived(
        activeStage >= srsRules.stage_mastered,
    );
    const activeTargetStage = $derived(
        Math.min(srsRules.stage_mastered, activeStage + 1),
    );
    const passThreshold = $derived(
        getPassThreshold(completedTargetStage, srsRules),
    );
    const isPassed = $derived(
        completedIsMasteredRetake || quizSession.finalScore >= passThreshold,
    );
    const resolvedNextReadyGroup = $derived(
        isAuthenticated ? savedNextReadyGroup : localNextReadyGroup,
    );
    const groupTitle = $derived(
        t('learning.group.title', {
            level_name: group.level_name,
            sequence: group.sequence,
        }),
    );

    async function handleQuizCompletion(
        result: QuizSessionResult,
    ): Promise<void> {
        completedTargetStage = activeTargetStage;
        completedIsMasteredRetake = activeIsMasteredRetake;
        isSavingProgress = true;

        if (isAuthenticated) {
            saveProgressHttp.score = result.score;

            try {
                const response = await saveProgressHttp.submit(
                    saveProgress(group.id),
                );
                if (response) {
                    savedProgress = response.progress;
                    savedNextReadyGroup = response.next_ready_group;
                }
            } finally {
                isSavingProgress = false;
            }

            return;
        }

        try {
            localProgress = await learningProgressDb.recordQuizResult({
                groupId: group.id,
                levelId: group.level_id,
                score: result.score,
            });
            const next = await learningProgressDb.getNextReadyReviewGroup(
                group.id,
            );
            localNextReadyGroup = next
                ? {
                      group_id: next.groupId,
                      group_title: null,
                      target_stage: next.targetStage,
                      review_url: quizGroup.url(next.groupId),
                      remaining_count: next.remainingCount,
                  }
                : null;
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
                savedProgress = null;
                savedNextReadyGroup = null;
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

    function handleNextReadyGroup(): void {
        if (resolvedNextReadyGroup) {
            runner?.navigateWithoutGuard(resolvedNextReadyGroup.review_url);
        }
    }

    onMount(() => {
        if (!isAuthenticated) {
            void learningProgressDb
                .getGroupSummary(group.id)
                .then((resolved) => {
                    if (resolved.stage <= srsRules.stage_unstarted) {
                        runner?.navigateWithoutGuard(introGroup.url(group.id), {
                            replace: true,
                        });
                        return;
                    }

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
    data-progress-ready={resolvedProgress !== null ? 'true' : 'false'}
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
                totalCount={quizSession.quizStepCount}
                passed={isPassed}
                groupId={group.id}
                {groupTitle}
                levelId={group.level_id}
                stage={completedTargetStage}
                isMasteredRetake={completedIsMasteredRetake}
                mistakes={quizSession.mistakes}
                nextReadyGroup={resolvedNextReadyGroup}
                onRetry={handleRetry}
                onDone={handleDone}
                onNextReadyGroup={handleNextReadyGroup}
            />
        {/snippet}
    </QuizStepRunner>
</div>
