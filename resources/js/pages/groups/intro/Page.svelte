<script lang="ts">
    import { onMount } from 'svelte';
    import { page, router, useHttp } from '@inertiajs/svelte';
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

    let localNextReadyGroup = $state<NextReadyGroupItem | null>(null);
    let savedNextReadyGroup = $state<NextReadyGroupItem | null>(null);
    let isSavingProgress = $state(false);
    let isRetrying = $state(false);
    let runner = $state<QuizStepRunner | null>(null);

    const saveProgressHttp = useHttp<
        { score: number },
        SaveGroupProgressResponse
    >({ score: 0 });

    const quizSession = createQuizSession({
        getSource: () => session,
        fallbackTotalSteps: () => page.props.vocabularyPerGroup * 3,
        onComplete: handleQuizCompletion,
    });

    const isAuthenticated = $derived(page.props.auth.user !== null);
    const srsRules = $derived(page.props.srsRules);
    const isPassed = $derived(
        quizSession.finalScore >= getPassThreshold(1, srsRules),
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
        isSavingProgress = true;

        if (isAuthenticated) {
            saveProgressHttp.score = result.score;

            try {
                const response = await saveProgressHttp.submit(
                    saveProgress(group.id),
                );
                if (response) {
                    savedNextReadyGroup = response.next_ready_group;
                }
            } finally {
                isSavingProgress = false;
            }

            return;
        }

        try {
            await learningProgressDb.recordQuizResult({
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
        runner?.navigateWithoutGuard(`/groups/${group.id}`);
    }

    function handleNextReadyGroup(): void {
        if (resolvedNextReadyGroup) {
            runner?.navigateWithoutGuard(resolvedNextReadyGroup.review_url);
        }
    }

    onMount(() => {
        // Guest check: if stage > unstarted in local IndexedDB, redirect to groups.show
        if (!isAuthenticated) {
            void learningProgressDb.getGroupSummary(group.id).then((local) => {
                if (local.stage > srsRules.stage_unstarted) {
                    runner?.navigateWithoutGuard(`/groups/${group.id}`, {
                        replace: true,
                    });
                }
            });
        }
    });
</script>

<AppHead
    title="{t('learning.group.title', {
        level_name: group.level_name,
        sequence: group.sequence,
    })} - {t('learning.intro.card.badge')}"
/>

<div
    class="flex w-full flex-col items-center"
    data-progress-saved={quizSession.completed && !isSavingProgress
        ? 'true'
        : 'false'}
>
    <QuizStepRunner
        bind:this={runner}
        session={quizSession}
        source={session}
        leaveUrl={`/levels/${group.level_id}`}
    >
        {#snippet summary()}
            <QuizResultSummary
                score={quizSession.finalScore}
                totalCount={quizSession.quizStepCount}
                passed={isPassed}
                groupId={group.id}
                {groupTitle}
                levelId={group.level_id}
                mistakes={quizSession.mistakes}
                nextReadyGroup={resolvedNextReadyGroup}
                onRetry={handleRetry}
                onDone={handleDone}
                onNextReadyGroup={handleNextReadyGroup}
            />
        {/snippet}
    </QuizStepRunner>
</div>
