<script lang="ts">
    import { onMount } from 'svelte';
    import CalendarClock from '@lucide/svelte/icons/calendar-clock';
    import CheckCircle2 from '@lucide/svelte/icons/check-circle-2';
    import AppHead from '@/components/AppHead.svelte';
    import TactileTile from '@/components/TactileTile.svelte';
    import { t } from '@/lib/i18n';
    import { learningProgressDb } from '@/lib/learningProgressDb';
    import { show as showLevel } from '@/routes/levels';
    import type { LevelProgressSummaryItem } from '@/types';

    interface LevelItem {
        id: number;
        name: string;
        description: string;
        vocabularies_count: number;
        groups_count: number;
    }

    let {
        levels = [],
        progress = null,
    }: {
        levels?: LevelItem[];
        progress?: Record<number, LevelProgressSummaryItem> | null;
    } = $props();

    let localProgress = $state<Record<number, LevelProgressSummaryItem> | null>(
        null,
    );
    const activeProgress = $derived(progress ?? localProgress);
    const overallMastery = $derived.by(() => {
        if (!activeProgress || levels.length === 0) {
            return 0;
        }
        const total = levels.reduce((acc, lvl) => acc + getMastery(lvl.id), 0);
        return Math.round((total / levels.length) * 10) / 10;
    });

    function getMastery(levelId: number): number {
        return activeProgress?.[levelId]?.mastery_percentage ?? 0;
    }

    function parseLevelInfo(item: LevelItem) {
        if (item.description?.includes('：')) {
            const [title, ...rest] = item.description.split('：');
            return {
                title: title.trim(),
                description: rest.join('：').trim(),
            };
        }
        return {
            title: item.name,
            description: item.description,
        };
    }

    onMount(async () => {
        if (progress !== null) {
            return;
        }

        localProgress = await learningProgressDb.getLevelsSummary(levels);
    });
</script>

<AppHead title={t('learning.levels.title')} />

<main
    class="mx-auto max-w-7xl space-y-6 px-4 py-6 selection:bg-blue-600 selection:text-white sm:space-y-8 sm:px-6 sm:py-8 lg:px-8"
>
    <!-- Level Header & Overall Progress -->
    <header
        class="border-border/80 flex flex-col justify-between gap-5 border-b pb-4 md:flex-row md:items-end md:pb-6"
    >
        <div class="max-w-2xl">
            <h1
                class="text-foreground text-2xl font-extrabold tracking-tight sm:text-3xl"
            >
                {t('learning.levels.title')}
            </h1>
            <p
                class="text-muted-foreground mt-2 hidden text-sm leading-relaxed sm:text-base md:block"
            >
                {t('learning.levels.subtitle')}
            </p>
        </div>

        <!-- Global Stats & Overall Mastery -->
        <div class="hidden shrink-0 text-right md:block">
            <span class="text-muted-foreground block text-sm font-medium">
                {t('learning.levels.overall_mastery')}
            </span>
            <span
                class="text-foreground font-mono text-2xl font-extrabold tabular-nums"
            >
                {overallMastery}%
            </span>
        </div>
    </header>

    <!-- Weekly Pace Recommendation Strip -->
    <div
        class="flex items-start gap-3.5 rounded-xl border border-blue-200/80 bg-blue-50/70 px-4 py-3.5 sm:items-center sm:px-5 dark:border-blue-900/60 dark:bg-blue-950/35"
    >
        <div
            aria-hidden="true"
            class="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-lg bg-blue-600/12 text-blue-700 sm:mt-0 dark:bg-blue-500/20 dark:text-blue-300"
        >
            <CalendarClock class="size-5" />
        </div>
        <div
            class="flex flex-col gap-0.5 sm:flex-row sm:flex-wrap sm:items-baseline sm:gap-x-2.5"
        >
            <p
                class="text-sm font-bold text-blue-950 sm:text-base dark:text-blue-100"
            >
                {t('learning.levels.weekly_pace_title')}
            </p>
            <p
                class="text-sm leading-relaxed text-blue-900/80 dark:text-blue-200/80"
            >
                {t('learning.levels.weekly_pace_desc')}
            </p>
        </div>
    </div>

    <!-- Level Cards Grid -->
    <div class="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
        {#each levels as level (level.id)}
            {@const masteryRate = getMastery(level.id)}
            {@const parsed = parseLevelInfo(level)}
            <TactileTile
                href={showLevel.url(level.id)}
                variant={masteryRate >= 100 ? 'emerald' : 'default'}
                class="group flex-col items-stretch justify-between p-6 text-left"
            >
                <div>
                    <!-- Header: Title & Mastery Status -->
                    <h2
                        class="text-foreground text-lg font-bold transition-colors group-hover:text-blue-600 dark:group-hover:text-blue-400"
                    >
                        {parsed.title}
                    </h2>

                    <!-- Level Description -->
                    <p
                        class="text-muted-foreground mt-2 line-clamp-2 text-sm leading-relaxed"
                    >
                        {parsed.description}
                    </p>
                </div>

                <!-- Footer: Stats, Progress Bar, and Action -->
                <div class="border-border/60 mt-6 border-t pt-4">
                    <div
                        class="text-muted-foreground mb-2 flex items-center justify-between text-sm font-medium"
                    >
                        <span>
                            {t('learning.levels.stats', {
                                words: (
                                    level.vocabularies_count ?? 1000
                                ).toLocaleString(),
                                groups: level.groups_count ?? 100,
                            })}
                        </span>

                        <span
                            class="inline-flex shrink-0 items-center gap-1.5 text-sm font-semibold text-emerald-600 dark:text-emerald-400"
                        >
                            <CheckCircle2 class="size-4" />
                            <span>
                                {t('learning.levels.mastery', {
                                    rate: masteryRate,
                                })}
                            </span>
                        </span>
                    </div>

                    <!-- Progress Bar -->
                    <div
                        class="bg-muted h-2 w-full overflow-hidden rounded-full"
                    >
                        <div
                            class="h-full rounded-full bg-emerald-500 transition-all duration-500"
                            style:width={Math.min(masteryRate, 100) + '%'}
                        ></div>
                    </div>
                </div>
            </TactileTile>
        {/each}
    </div>
</main>
