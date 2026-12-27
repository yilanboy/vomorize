<script lang="ts">
    import { Link, page } from '@inertiajs/svelte';
    import ArrowRight from '@lucide/svelte/icons/arrow-right';
    import Award from '@lucide/svelte/icons/award';
    import CheckCircle2 from '@lucide/svelte/icons/check-circle-2';
    import Clock from '@lucide/svelte/icons/clock';
    import RotateCcw from '@lucide/svelte/icons/rotate-ccw';
    import Settings from '@lucide/svelte/icons/settings';
    import XCircle from '@lucide/svelte/icons/x-circle';
    import VocabularyCard from '@/components/VocabularyCard.svelte';
    import { t } from '@/lib/i18n';
    import {
        getPassThreshold,
        getStageCooldownHours,
        getStageFailureCooldownHours,
    } from '@/lib/srsProgress';
    import type { MistakeReviewItem, NextReadyGroupItem } from '@/types/quiz';

    let {
        mode = 'group',
        score,
        correctCount,
        totalCount,
        timeSpentSeconds,
        passed,
        groupId: _groupId,
        groupTitle = null,
        levelId,
        stage = 1,
        isMasteredRetake = false,
        mistakes = [],
        nextReadyGroup = null,
        onRetry,
        onDone,
        onNextReadyGroup,
        onSettings,
        onLevels,
    }: {
        mode?: 'group' | 'custom';
        score?: number;
        correctCount?: number;
        totalCount?: number;
        timeSpentSeconds?: number;
        passed?: boolean;
        groupId?: number;
        groupTitle?: string | null;
        levelId?: number;
        stage?: number;
        isMasteredRetake?: boolean;
        mistakes?: MistakeReviewItem[];
        nextReadyGroup?: NextReadyGroupItem | null;
        onRetry: () => void;
        onDone?: () => void;
        onNextReadyGroup?: () => void;
        onSettings?: () => void;
        onLevels?: () => void;
    } = $props();

    const isAuthenticated = $derived(Boolean(page.props.auth?.user));
    const srsRules = $derived(page.props.srsRules);
    const passThresholdScore = $derived(getPassThreshold(stage, srsRules));
    const failureCooldownHours = $derived(
        getStageFailureCooldownHours(stage, srsRules),
    );

    const computedScore = $derived.by(() => {
        if (score !== undefined) {
            return score;
        }
        if (
            correctCount !== undefined &&
            totalCount !== undefined &&
            totalCount > 0
        ) {
            return Math.round((correctCount / totalCount) * 100);
        }
        return 0;
    });

    const isPassed = $derived.by(() => {
        if (passed !== undefined) {
            return passed;
        }
        return computedScore >= passThresholdScore;
    });

    const formattedTime = $derived.by(() => {
        if (timeSpentSeconds === undefined) {
            return null;
        }
        const minutes = Math.floor(timeSpentSeconds / 60);
        const seconds = timeSpentSeconds % 60;
        return `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
    });

    const canRetryImmediately = $derived(
        mode === 'custom' || (!isPassed && failureCooldownHours === null),
    );

    const resultTitle = $derived.by(() => {
        if (mode === 'custom') {
            return t('custom_quiz.result.title');
        }
        if (isMasteredRetake) {
            return t('quiz.result.title_self_test');
        }
        if (!isPassed) {
            return t('quiz.result.title_failed');
        }
        if (stage >= srsRules.stage_mastered) {
            return t('quiz.result.title_mastered');
        }
        if (stage === 1) {
            return t('quiz.result.title_passed');
        }
        return t('quiz.result.title_passed_stage', { stage });
    });

    const thresholdLabel = $derived.by(() => {
        if (mode === 'custom') {
            return t('custom_quiz.result.subtitle');
        }
        if (isMasteredRetake) {
            return t('quiz.result.self_test_subtitle');
        }
        return t('quiz.result.pass_threshold_score', {
            score: passThresholdScore,
        });
    });

    const noticeBannerText = $derived.by(() => {
        if (mode === 'custom') {
            if (mistakes.length === 0) {
                return t('custom_quiz.result.all_correct');
            }
            if (isPassed) {
                return t('custom_quiz.result.subtitle');
            }
            return t('custom_quiz.result.mistakes_subtitle');
        }
        if (isMasteredRetake) {
            return t('quiz.result.self_test_notice');
        }
        if (isPassed) {
            if (stage >= srsRules.stage_mastered) {
                return t('quiz.result.mastered_notice', {
                    stage: srsRules.stage_mastered,
                });
            }
            if (stage === 1) {
                return t('quiz.result.cooldown_notice', {
                    cooldown: formatCooldownHours(
                        getStageCooldownHours(1, srsRules),
                    ),
                });
            }
            return t('quiz.result.cooldown_notice_stage', {
                stage,
                cooldown: formatCooldownHours(
                    getStageCooldownHours(stage, srsRules),
                ),
                next_stage: stage + 1,
            });
        }
        if (stage === 1) {
            return t('quiz.result.failed_notice', {
                threshold: passThresholdScore,
            });
        }
        return t('quiz.result.failed_notice_stage', {
            stage,
            threshold: passThresholdScore,
            cooldown: formatCooldownHours(failureCooldownHours),
        });
    });

    const retryButtonLabel = $derived.by(() => {
        if (mode === 'custom') {
            return t('custom_quiz.result.btn_retry');
        }
        return stage === 1
            ? t('quiz.result.btn_retry')
            : t('quiz.result.btn_retry_stage', { stage });
    });

    const doneButtonLabel = $derived(
        groupTitle
            ? t('quiz.result.btn_done_group', { group: groupTitle })
            : t('quiz.result.btn_done'),
    );

    const allCorrectMessage = $derived(
        mode === 'custom'
            ? t('custom_quiz.result.all_correct')
            : t('quiz.result.all_correct', {
                  count: totalCount ?? page.props.vocabularyPerGroup * 2,
              }),
    );

    const mistakesTitle = $derived(
        mode === 'custom'
            ? t('custom_quiz.result.mistakes_title', {
                  count: mistakes.length,
              })
            : t('quiz.result.mistakes_title', { count: mistakes.length }),
    );

    function formatCooldownHours(hours: number | null): string {
        if (hours === null || hours <= 0) {
            return '';
        }
        if (hours % 24 === 0) {
            return t('common.time.days', { count: hours / 24 });
        }
        return t('common.time.hours', { count: hours });
    }
</script>

<div class="mx-auto flex w-full max-w-xl flex-col gap-6 pb-12">
    <!-- Score & Status Card -->
    <div
        class={{
            'bg-card flex flex-col items-center gap-5 rounded-2xl border p-6 text-center shadow-sm sm:p-8': true,
            'border-emerald-500/30 bg-emerald-500/5 dark:bg-emerald-950/20':
                isPassed,
            'border-amber-500/30 bg-amber-500/5 dark:bg-amber-950/20':
                !isPassed,
        }}
    >
        <div
            class={{
                'flex h-16 w-16 items-center justify-center rounded-2xl': true,
                'bg-emerald-500/10 text-emerald-600 dark:bg-emerald-500/20 dark:text-emerald-400':
                    isPassed,
                'bg-amber-500/10 text-amber-600 dark:bg-amber-500/20 dark:text-amber-400':
                    !isPassed,
            }}
        >
            {#if isPassed}
                <Award class="h-8 w-8" />
            {:else}
                <XCircle class="h-8 w-8" />
            {/if}
        </div>

        <div class="flex flex-col gap-1.5">
            <h2 class="text-foreground text-2xl font-bold tracking-tight">
                {resultTitle}
            </h2>
            <p class="text-muted-foreground text-sm font-medium">
                {thresholdLabel}
            </p>
        </div>

        <div class="flex items-baseline gap-2">
            <span
                class={{
                    'text-5xl font-extrabold tracking-tight': true,
                    'text-emerald-600 dark:text-emerald-400': isPassed,
                    'text-amber-600 dark:text-amber-400': !isPassed,
                }}
            >
                {computedScore}
            </span>
            <span class="text-muted-foreground text-xl font-semibold">
                / 100
            </span>
        </div>

        {#if mode === 'custom' && (correctCount !== undefined || formattedTime)}
            <div
                class="text-muted-foreground flex flex-wrap items-center justify-center gap-2.5 text-sm font-medium"
            >
                {#if correctCount !== undefined && totalCount !== undefined}
                    <span>
                        {t('custom_quiz.result.score_stat', {
                            correct: correctCount,
                            total: totalCount,
                        })}
                    </span>
                {/if}
                {#if correctCount !== undefined && formattedTime}
                    <span class="text-muted-foreground/40">•</span>
                {/if}
                {#if formattedTime}
                    <span class="inline-flex items-center gap-1.5">
                        <Clock class="size-4 shrink-0" />
                        <span>
                            {t('custom_quiz.result.time_spent')}: {formattedTime}
                        </span>
                    </span>
                {/if}
            </div>
        {/if}

        <!-- Cooldown / Retry / Notice Banner -->
        <div
            class={{
                'rounded-xl border p-4 text-left text-sm leading-relaxed font-medium': true,
                'border-emerald-500/30 bg-emerald-500/10 text-emerald-900 dark:text-emerald-200':
                    isPassed,
                'border-amber-500/30 bg-amber-500/10 text-amber-900 dark:text-amber-200':
                    !isPassed,
            }}
        >
            {noticeBannerText}
        </div>
    </div>

    <!-- Mistakes Review Section -->
    {#if mistakes.length > 0}
        <div class="flex flex-col gap-4">
            <div class="flex items-center justify-between">
                <h3 class="text-foreground text-lg font-bold">
                    {mistakesTitle}
                </h3>
            </div>

            <div class="space-y-4">
                {#each mistakes as mistake, index (mistake.id)}
                    <VocabularyCard
                        vocabulary={mistake}
                        {index}
                        audioKeyPrefix="mistake-"
                        headingTag="h4"
                    />
                {/each}
            </div>
        </div>
    {:else}
        <div
            class="bg-card border-border/70 flex items-center gap-3 rounded-xl border p-4 shadow-sm"
        >
            <CheckCircle2
                class="h-6 w-6 shrink-0 text-emerald-600 dark:text-emerald-400"
            />
            <p class="text-foreground text-sm font-medium">
                {allCorrectMessage}
            </p>
        </div>
    {/if}

    <!-- Action Buttons -->
    <div class="flex flex-col gap-3 pt-2">
        {#if mode === 'custom'}
            <button
                type="button"
                class="bg-primary hover:bg-primary/90 text-primary-foreground flex min-h-[50px] w-full cursor-pointer items-center justify-center gap-2 rounded-xl text-base font-semibold shadow-sm transition-all active:scale-[0.99]"
                onclick={onRetry}
            >
                <RotateCcw class="size-4.5" />
                <span>{retryButtonLabel}</span>
            </button>

            {#if onSettings}
                <button
                    type="button"
                    class="hover:bg-muted text-foreground border-border/80 flex min-h-[46px] w-full cursor-pointer items-center justify-center gap-2 rounded-xl border text-sm font-semibold transition-colors"
                    onclick={onSettings}
                >
                    <Settings class="size-4" />
                    <span>{t('custom_quiz.result.btn_settings')}</span>
                </button>
            {/if}

            {#if onLevels || onDone}
                <button
                    type="button"
                    class="hover:bg-muted text-foreground border-border/80 flex min-h-[46px] w-full cursor-pointer items-center justify-center rounded-xl border text-sm font-semibold transition-colors"
                    onclick={onLevels ?? onDone}
                >
                    {t('custom_quiz.result.btn_levels')}
                </button>
            {/if}
        {:else if canRetryImmediately}
            <button
                type="button"
                class="bg-primary hover:bg-primary/90 text-primary-foreground flex min-h-[50px] w-full cursor-pointer items-center justify-center gap-2 rounded-xl text-base font-semibold shadow-sm transition-all active:scale-[0.99]"
                onclick={onRetry}
            >
                <RotateCcw class="size-4.5" />
                <span>{retryButtonLabel}</span>
            </button>

            <button
                type="button"
                class="hover:bg-muted text-foreground border-border/80 flex min-h-[46px] w-full cursor-pointer items-center justify-center rounded-xl border px-4 text-center text-sm font-semibold transition-colors"
                onclick={onDone}
            >
                {doneButtonLabel}
            </button>
        {:else}
            {#if nextReadyGroup && onNextReadyGroup}
                <button
                    type="button"
                    data-test="next-ready-group-button"
                    class="bg-primary hover:bg-primary/90 text-primary-foreground flex min-h-[50px] w-full cursor-pointer items-center justify-center gap-2 rounded-xl px-4 text-base font-semibold shadow-sm transition-all active:scale-[0.99]"
                    onclick={onNextReadyGroup}
                >
                    <span>
                        {nextReadyGroup.group_title
                            ? t('quiz.result.btn_next_ready_group', {
                                  group: nextReadyGroup.group_title,
                              })
                            : t('quiz.result.btn_next_ready')}
                    </span>
                    {#if nextReadyGroup.remaining_count > 1}
                        <span
                            class="bg-primary-foreground/15 rounded-full px-2.5 py-0.5 text-sm font-medium tabular-nums"
                        >
                            {t('quiz.result.next_ready_remaining', {
                                count: nextReadyGroup.remaining_count,
                            })}
                        </span>
                    {/if}
                    <ArrowRight class="size-4.5 shrink-0" />
                </button>

                <button
                    type="button"
                    class="hover:bg-muted text-foreground border-border/80 flex min-h-[46px] w-full cursor-pointer items-center justify-center rounded-xl border px-4 text-center text-sm font-semibold transition-colors"
                    onclick={onDone}
                >
                    {doneButtonLabel}
                </button>
            {:else}
                <button
                    type="button"
                    class="bg-primary hover:bg-primary/90 text-primary-foreground flex min-h-[50px] w-full cursor-pointer items-center justify-center gap-2 rounded-xl px-4 text-center text-base font-semibold shadow-sm transition-all active:scale-[0.99]"
                    onclick={onDone}
                >
                    {doneButtonLabel}
                </button>
            {/if}

            {#if isAuthenticated || !levelId}
                <Link
                    href="/dashboard"
                    class="hover:bg-muted text-foreground border-border/80 flex min-h-[46px] w-full items-center justify-center rounded-xl border text-sm font-semibold transition-colors"
                >
                    {t('quiz.result.btn_dashboard')}
                </Link>
            {:else}
                <Link
                    href={`/levels/${levelId}`}
                    class="hover:bg-muted text-foreground border-border/80 flex min-h-[46px] w-full items-center justify-center rounded-xl border text-sm font-semibold transition-colors"
                >
                    {t('quiz.result.btn_back_level')}
                </Link>
            {/if}
        {/if}
    </div>
</div>
