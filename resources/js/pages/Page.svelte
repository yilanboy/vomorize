<script lang="ts">
    import { Link, page, setLayoutProps } from '@inertiajs/svelte';
    import ArrowRight from '@lucide/svelte/icons/arrow-right';
    import Brain from '@lucide/svelte/icons/brain';
    import CalendarClock from '@lucide/svelte/icons/calendar-clock';
    import Cloud from '@lucide/svelte/icons/cloud';
    import Layers from '@lucide/svelte/icons/layers';
    import RotateCcw from '@lucide/svelte/icons/rotate-ccw';
    import Smartphone from '@lucide/svelte/icons/smartphone';
    import { onMount } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import SentenceClozeCard from '@/components/quiz/SentenceClozeCard.svelte';
    import SpellingCard from '@/components/quiz/SpellingCard.svelte';
    import VocabularyIntroCard from '@/components/quiz/VocabularyIntroCard.svelte';
    import { Button } from '@/components/ui/button';
    import { audioPlayer } from '@/lib/audioPlayer.svelte';
    import { t } from '@/lib/i18n';
    import { index as levelsIndex, show as levelsShow } from '@/routes/levels';
    import type {
        LevelItem,
        QuizOptionPayload,
        SentenceClozeQuestionPayload,
        SpellingQuestionPayload,
        VocabularyPayload,
    } from '@/types';

    type WorkbenchMode = 'intro' | 'cloze' | 'spelling';

    // Band 2: SRS Interactive Curve & Stages
    // Plot coordinate system: x in [56..660], y in [28..270] (0% -> y=270, 100% -> y=28)
    interface SrsStageNode {
        stage: number;
        cx: number;
        cy: number;
        cooldownHours: number | null;
        cooldownDays: number;
        dayLabel: string;
    }

    const srsPlotCoords: readonly { cx: number; cy: number }[] = [
        { cx: 120, cy: 43 },
        { cx: 196, cy: 40 },
        { cx: 288, cy: 38 },
        { cx: 402, cy: 38 },
        { cx: 526, cy: 35 },
        { cx: 644, cy: 33 },
    ];

    // Sawtooth SRS retention curve: slight dip right before each scheduled review, then snapped back up
    const srsCurvePath =
        'M 56 28 Q 92 42 120 74 L 120 43 Q 160 56 196 80 L 196 40 Q 245 50 288 72 L 288 38 Q 348 48 402 68 L 402 38 Q 468 46 526 60 L 526 35 Q 588 42 644 48 L 644 33 L 664 33';

    // Ebbinghaus cramming decay curve: 100% (y=28) dropping steeply to ~14% (y=236)
    const crammingCurvePath =
        'M 56 28 C 102 145, 165 202, 260 222 C 370 234, 510 236, 664 238';

    // Band 3: Editorial Feature Rows
    const featureRows = [
        {
            icon: Brain,
            titleKey: 'welcome.features.srs_title',
            descKey: 'welcome.features.srs_desc',
        },
        {
            icon: Cloud,
            titleKey: 'welcome.features.guest_title',
            descKey: 'welcome.features.guest_desc',
        },
        {
            icon: Layers,
            titleKey: 'welcome.features.quiz_title',
            descKey: 'welcome.features.quiz_desc',
        },
        {
            icon: Smartphone,
            titleKey: 'welcome.features.mobile_title',
            descKey: 'welcome.features.mobile_desc',
        },
    ];

    let {
        levels = [],
        vocabulary,
        cloze_question,
        spelling_question,
    }: {
        levels?: LevelItem[];
        vocabulary: VocabularyPayload;
        cloze_question: SentenceClozeQuestionPayload;
        spelling_question: SpellingQuestionPayload;
    } = $props();

    let workbenchMode = $state<WorkbenchMode>('intro');
    let selectedClozeOptionId = $state<number | null>(null);
    let spellingAnswered = $state(false);
    let spellingKey = $state(0);
    let activeSrsStage = $state<number>(4);

    const srsRules = $derived(page.props.srsRules);
    const vocabularyPerGroup = $derived(page.props.vocabularyPerGroup);
    const totalCooldownDays = $derived.by(() => {
        const totalHours = Object.values(
            srsRules.stage_cooldown_hours,
        ).reduce<number>((sum, hours) => sum + (hours ?? 0), 0);

        return Math.floor(totalHours / 24);
    });
    const srsNodes = $derived<SrsStageNode[]>(
        Array.from({ length: srsRules.stage_mastered }, (_, index) => {
            const stage = index + 1;
            const coords =
                srsPlotCoords[index] ?? srsPlotCoords[srsPlotCoords.length - 1];
            const cooldownHours = srsRules.stage_cooldown_hours[stage] ?? null;
            const cooldownDays =
                cooldownHours !== null ? Math.floor(cooldownHours / 24) : 0;
            const dayLabel =
                stage >= srsRules.stage_mastered
                    ? `${totalCooldownDays}d+`
                    : `${cooldownDays}d`;

            return {
                stage,
                cx: coords.cx,
                cy: coords.cy,
                cooldownHours,
                cooldownDays,
                dayLabel,
            };
        }),
    );

    const activeSrsNode = $derived(
        srsNodes.find((n) => n.stage === activeSrsStage) ??
            srsNodes[Math.min(3, srsNodes.length - 1)],
    );

    const primaryCtaHref = $derived(
        levels.length > 0 ? levelsShow.url(levels[0].id) : levelsIndex.url(),
    );

    function switchWorkbenchMode(mode: WorkbenchMode): void {
        audioPlayer.stop();
        workbenchMode = mode;
        selectedClozeOptionId = null;
        spellingAnswered = false;
        if (mode === 'spelling') {
            spellingKey += 1;
        }
    }

    function retryWorkbenchQuiz(): void {
        audioPlayer.stop();
        if (workbenchMode === 'cloze') {
            selectedClozeOptionId = null;
        } else if (workbenchMode === 'spelling') {
            spellingAnswered = false;
            spellingKey += 1;
        }
    }

    // Band 4: Level helper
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

    setLayoutProps({
        headerOverlay: true,
    });

    onMount(() => {
        if (
            vocabulary.word_audio_url &&
            vocabulary.sentence_audio_url &&
            window.location.hostname.endsWith('vomorize.com')
        ) {
            void audioPlayer.preload([
                vocabulary.word_audio_url,
                vocabulary.sentence_audio_url,
            ]);
        }

        return () => {
            audioPlayer.stop();
        };
    });
</script>

<AppHead title={t('welcome.hero.title')} />

<div class="selection:bg-blue-600 selection:text-white">
    <!-- Band 1: Hero & Real Interactive Learning Card Showcase -->
    <section class="relative overflow-hidden pt-28 pb-20 sm:pt-32 sm:pb-24">
        <!-- Subtle architectural sky-cobalt aura and hairline paper grid -->
        <div
            aria-hidden="true"
            class="hero-paper-grid pointer-events-none absolute inset-0"
        ></div>
        <div
            aria-hidden="true"
            class="pointer-events-none absolute inset-x-0 top-0 h-105 bg-radial-[at_50%_0%] from-blue-500/12 via-blue-500/4 to-transparent dark:from-blue-400/15 dark:via-blue-500/5"
        ></div>

        <div
            class="relative mx-auto max-w-6xl px-4 text-center sm:px-6 lg:px-8"
        >
            <h1
                class="text-foreground mx-auto text-[clamp(2.15rem,4.6vw,4rem)] leading-[1.12] font-extrabold tracking-[-0.03em]"
            >
                {t('welcome.hero.title')}
            </h1>

            <p
                class="text-muted-foreground mx-auto mt-6 max-w-2xl text-base leading-relaxed text-balance"
            >
                {t('welcome.hero.subtitle')}
            </p>

            <div class="mt-8 flex justify-center">
                <Button
                    asChild
                    size="lg"
                    class="h-12 bg-blue-600 px-7 text-base font-semibold text-white shadow-sm transition-colors duration-200 ease-[cubic-bezier(0.22,1,0.36,1)] hover:bg-blue-700 focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2 motion-reduce:transition-none"
                >
                    {#snippet children(props)}
                        <Link href={levelsIndex.url()} class={props.class}>
                            <span>{t('welcome.hero.start_learning')}</span>
                            <ArrowRight class="size-4.5" />
                        </Link>
                    {/snippet}
                </Button>
            </div>
        </div>

        <!-- Real Learning Card Stage (matches actual Intro / Cloze / Spelling cards) -->
        <div
            class="relative mx-auto mt-12 max-w-xl px-4 sm:mt-14 sm:px-0"
            data-test="hero-workbench"
        >
            <div class="flex justify-center">
                <div
                    role="tablist"
                    aria-label={t('welcome.hero.workbench_label')}
                    class="border-border/80 bg-muted/75 inline-flex rounded-xl border p-1 backdrop-blur-xs"
                >
                    {#each ['intro', 'cloze', 'spelling'] as const as mode (mode)}
                        {@const isActive = workbenchMode === mode}
                        <button
                            type="button"
                            role="tab"
                            aria-selected={isActive}
                            onclick={() => switchWorkbenchMode(mode)}
                            class={{
                                'cursor-pointer rounded-lg px-3.5 py-1.5 text-sm font-semibold transition-[background-color,color,box-shadow] duration-150 ease-[cubic-bezier(0.22,1,0.36,1)] focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:outline-none motion-reduce:transition-none sm:px-4': true,
                                'bg-background text-foreground shadow-xs':
                                    isActive,
                                'text-muted-foreground hover:text-foreground':
                                    !isActive,
                            }}
                        >
                            {t(`welcome.hero.modes.${mode}`)}
                        </button>
                    {/each}
                </div>
            </div>

            <div class="mt-4 text-left" data-test="hero-workbench-card">
                {#if workbenchMode === 'intro'}
                    <VocabularyIntroCard {vocabulary} autoPlay={false} />
                {:else if workbenchMode === 'cloze'}
                    <SentenceClozeCard
                        question={cloze_question}
                        {vocabulary}
                        selectedOptionId={selectedClozeOptionId}
                        onSelect={(option: QuizOptionPayload) => {
                            selectedClozeOptionId = option.id;
                        }}
                    />
                {:else}
                    {#key spellingKey}
                        <SpellingCard
                            question={spelling_question}
                            {vocabulary}
                            autoPlay={false}
                            onResult={() => {
                                spellingAnswered = true;
                            }}
                        />
                    {/key}
                {/if}
            </div>

            <div class="mt-3 flex h-9 items-center justify-center">
                {#if (workbenchMode === 'cloze' && selectedClozeOptionId !== null) || (workbenchMode === 'spelling' && spellingAnswered)}
                    <button
                        type="button"
                        onclick={retryWorkbenchQuiz}
                        class="text-muted-foreground hover:text-foreground inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:outline-none motion-reduce:transition-none"
                    >
                        <RotateCcw class="size-4" />
                        <span>{t('welcome.hero.retry')}</span>
                    </button>
                {/if}
            </div>
        </div>
    </section>

    <!-- Band 2: Interactive Ebbinghaus vs. Vomorize 6-Stage SRS Curve -->
    <section
        id="srs-science"
        class="border-border/80 bg-muted/35 border-y py-20 sm:py-28"
    >
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div
                class="grid grid-cols-1 items-start gap-12 lg:grid-cols-12 lg:gap-16"
            >
                <!-- Left Column: Heading, Comparison Numbers, 6-Stage Interactive Selector -->
                <div class="lg:col-span-5">
                    <h2
                        class="text-foreground text-3xl leading-tight font-extrabold tracking-tight sm:text-4xl"
                    >
                        {t('welcome.srs.title')}
                    </h2>
                    <p
                        class="text-muted-foreground mt-4 max-w-[54ch] text-base leading-relaxed"
                    >
                        {t('welcome.srs.subtitle', {
                            stages: srsRules.stage_mastered,
                        })}
                    </p>

                    <!-- Clean Typographic Legend & Outcome Comparison -->
                    <div
                        class="border-border mt-8 grid grid-cols-2 gap-6 border-t pt-6"
                    >
                        <div>
                            <div class="flex items-center gap-2">
                                <span
                                    aria-hidden="true"
                                    class="inline-block h-0.5 w-5 bg-emerald-600 dark:bg-emerald-400"
                                ></span>
                                <span
                                    class="text-foreground text-sm font-semibold"
                                >
                                    {t('welcome.srs.legend_srs')}
                                </span>
                            </div>
                            <p
                                class="mt-1.5 text-sm font-medium text-emerald-700 tabular-nums dark:text-emerald-400"
                            >
                                {t('welcome.srs.srs_summary', {
                                    stages: srsRules.stage_mastered,
                                })}
                            </p>
                        </div>

                        <div>
                            <div class="flex items-center gap-2">
                                <span
                                    aria-hidden="true"
                                    class="inline-block h-0.5 w-5 border-t-2 border-dashed border-red-500"
                                ></span>
                                <span
                                    class="text-foreground text-sm font-semibold"
                                >
                                    {t('welcome.srs.legend_cramming')}
                                </span>
                            </div>
                            <p
                                class="mt-1.5 text-sm font-medium text-red-600 tabular-nums dark:text-red-400"
                            >
                                {t('welcome.srs.cramming_summary')}
                            </p>
                        </div>
                    </div>

                    <!-- Interactive 6-Stage Rail -->
                    <div
                        role="tablist"
                        aria-label={t('welcome.srs.title')}
                        class="border-border divide-border mt-8 divide-y border-y"
                    >
                        {#each srsNodes as node (node.stage)}
                            {@const isActive = activeSrsStage === node.stage}
                            <button
                                type="button"
                                role="tab"
                                aria-selected={isActive}
                                onclick={() => (activeSrsStage = node.stage)}
                                class={{
                                    'flex w-full cursor-pointer items-center justify-between gap-4 py-3.5 text-left transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:outline-none motion-reduce:transition-none': true,
                                    'border-l-2 border-l-blue-600 pl-3.5 dark:border-l-blue-400':
                                        isActive,
                                    'hover:bg-muted/50 border-l-2 border-l-transparent pl-3.5':
                                        !isActive,
                                }}
                            >
                                <div class="flex items-baseline gap-3">
                                    <span
                                        class={{
                                            'text-sm font-semibold tabular-nums': true,
                                            'text-blue-600 dark:text-blue-400':
                                                isActive,
                                            'text-muted-foreground': !isActive,
                                        }}
                                    >
                                        {t(
                                            `welcome.srs.stages.${node.stage}.time`,
                                            { days: node.cooldownDays },
                                        )}
                                    </span>
                                    <span
                                        class={{
                                            'text-base font-bold': true,
                                            'text-foreground': isActive,
                                            'text-foreground/80': !isActive,
                                        }}
                                    >
                                        {t(
                                            `welcome.srs.stages.${node.stage}.title`,
                                        )}
                                    </span>
                                </div>

                                <span
                                    class={{
                                        'text-sm font-semibold tabular-nums': true,
                                        'text-emerald-700 dark:text-emerald-400':
                                            isActive,
                                        'text-muted-foreground': !isActive,
                                    }}
                                >
                                    {t(
                                        `welcome.srs.stages.${node.stage}.retention`,
                                    )}
                                </span>
                            </button>
                        {/each}
                    </div>
                </div>

                <!-- Right Column: Unboxed Precision SVG Forgetting Curve -->
                <div class="lg:col-span-7">
                    <div class="w-full">
                        <svg
                            viewBox="0 0 680 315"
                            role="img"
                            aria-label={t('welcome.srs.chart_aria', {
                                stages: srsRules.stage_mastered,
                            })}
                            class="h-auto w-full overflow-visible select-none"
                        >
                            <!-- Horizontal Reference Gridlines -->
                            <line
                                x1="56"
                                y1="28"
                                x2="664"
                                y2="28"
                                class="stroke-border"
                                stroke-width="1"
                            />
                            <line
                                x1="56"
                                y1="108"
                                x2="664"
                                y2="108"
                                class="stroke-border/60"
                                stroke-width="1"
                                stroke-dasharray="3 4"
                            />
                            <line
                                x1="56"
                                y1="188"
                                x2="664"
                                y2="188"
                                class="stroke-border/60"
                                stroke-width="1"
                                stroke-dasharray="3 4"
                            />
                            <line
                                x1="56"
                                y1="270"
                                x2="664"
                                y2="270"
                                class="stroke-border"
                                stroke-width="1.5"
                            />
                            <line
                                x1="56"
                                y1="28"
                                x2="56"
                                y2="270"
                                class="stroke-border"
                                stroke-width="1.5"
                            />

                            <!-- Y-axis Percentages (>= 14px) -->
                            <text
                                x="44"
                                y="33"
                                text-anchor="end"
                                class="fill-muted-foreground text-[14px] font-medium tabular-nums"
                            >
                                100%
                            </text>
                            <text
                                x="44"
                                y="113"
                                text-anchor="end"
                                class="fill-muted-foreground text-[14px] font-medium tabular-nums"
                            >
                                65%
                            </text>
                            <text
                                x="44"
                                y="193"
                                text-anchor="end"
                                class="fill-muted-foreground text-[14px] font-medium tabular-nums"
                            >
                                35%
                            </text>
                            <text
                                x="44"
                                y="274"
                                text-anchor="end"
                                class="fill-muted-foreground text-[14px] font-medium tabular-nums"
                            >
                                0%
                            </text>

                            <!-- Active Stage Vertical Guide -->
                            <line
                                x1={activeSrsNode.cx}
                                y1={activeSrsNode.cy}
                                x2={activeSrsNode.cx}
                                y2="270"
                                class="stroke-blue-600/40 dark:stroke-blue-400/40"
                                stroke-width="1.5"
                                stroke-dasharray="4 4"
                            />

                            <!-- Ebbinghaus Cramming Decay Curve -->
                            <path
                                d={crammingCurvePath}
                                fill="none"
                                class="stroke-red-500/80 dark:stroke-red-400/80"
                                stroke-width="2.5"
                                stroke-dasharray="6 5"
                                stroke-linecap="round"
                            />

                            <!-- Vomorize Sawtooth SRS Curve -->
                            <path
                                d={srsCurvePath}
                                fill="none"
                                class="stroke-emerald-600 dark:stroke-emerald-400"
                                stroke-width="3"
                                stroke-linejoin="round"
                                stroke-linecap="round"
                            />

                            <!-- Interactive Nodes at the 6 SRS Review Points -->
                            {#each srsNodes as node (node.stage)}
                                {@const isActive =
                                    activeSrsStage === node.stage}
                                <g
                                    class="cursor-pointer"
                                    onclick={() =>
                                        (activeSrsStage = node.stage)}
                                    onkeydown={(e) => {
                                        if (
                                            e.key === 'Enter' ||
                                            e.key === ' '
                                        ) {
                                            e.preventDefault();
                                            activeSrsStage = node.stage;
                                        }
                                    }}
                                    role="button"
                                    tabindex="0"
                                    aria-label={t('welcome.srs.stage_label', {
                                        stage: node.stage,
                                    })}
                                >
                                    <circle
                                        cx={node.cx}
                                        cy={node.cy}
                                        r="16"
                                        fill="transparent"
                                    />
                                    {#if isActive}
                                        <circle
                                            cx={node.cx}
                                            cy={node.cy}
                                            r="10"
                                            class="fill-blue-600/15 dark:fill-blue-400/20"
                                        />
                                    {/if}
                                    <circle
                                        cx={node.cx}
                                        cy={node.cy}
                                        r={isActive ? 6 : 4.5}
                                        class={{
                                            'stroke-background stroke-2': true,
                                            'fill-blue-600 dark:fill-blue-400':
                                                isActive,
                                            'fill-emerald-600 dark:fill-emerald-400':
                                                !isActive,
                                        }}
                                    />
                                    <text
                                        x={node.cx}
                                        y="296"
                                        text-anchor="middle"
                                        class={{
                                            'text-[14px] font-semibold tabular-nums': true,
                                            'fill-blue-600 dark:fill-blue-400':
                                                isActive,
                                            'fill-muted-foreground': !isActive,
                                        }}
                                    >
                                        {node.dayLabel}
                                    </text>
                                </g>
                            {/each}
                        </svg>

                        <!-- Active Stage Architectural Readout -->
                        <div
                            class="border-border mt-6 flex flex-col justify-between gap-4 border-t pt-6 sm:flex-row sm:items-baseline"
                        >
                            <div class="space-y-1">
                                <h3 class="text-foreground text-base font-bold">
                                    {t('welcome.srs.stage_label', {
                                        stage: activeSrsStage,
                                    })}
                                    {t(
                                        `welcome.srs.stages.${activeSrsStage}.title`,
                                    )}
                                </h3>
                                <p
                                    class="text-muted-foreground max-w-[54ch] text-base leading-relaxed"
                                >
                                    {t(
                                        `welcome.srs.stages.${activeSrsStage}.desc`,
                                        {
                                            hours:
                                                activeSrsNode.cooldownHours ??
                                                0,
                                            days: activeSrsNode.cooldownDays,
                                            total_days: totalCooldownDays,
                                            score: srsRules.pass_threshold_mastered,
                                            stage: srsRules.stage_mastered,
                                        },
                                    )}
                                </p>
                            </div>

                            <div class="shrink-0 sm:text-right">
                                <span
                                    class="text-muted-foreground block text-sm"
                                >
                                    {t('welcome.srs.retention_label')}
                                </span>
                                <span
                                    class="text-3xl font-extrabold text-emerald-600 tabular-nums dark:text-emerald-400"
                                >
                                    {t(
                                        `welcome.srs.stages.${activeSrsStage}.retention`,
                                    )}
                                </span>
                            </div>
                        </div>

                        <!-- Weekly Pacing Callout Strip -->
                        <div
                            class="mt-6 flex items-start gap-3.5 rounded-xl border border-blue-200/80 bg-blue-50/70 px-4 py-4 sm:items-center sm:px-5 dark:border-blue-900/60 dark:bg-blue-950/35"
                        >
                            <div
                                aria-hidden="true"
                                class="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-lg bg-blue-600/12 text-blue-700 sm:mt-0 dark:bg-blue-500/20 dark:text-blue-300"
                            >
                                <CalendarClock class="size-5" />
                            </div>
                            <div class="space-y-0.5">
                                <p
                                    class="text-sm font-bold text-blue-950 sm:text-base dark:text-blue-100"
                                >
                                    {t('welcome.srs.pace_title')}
                                </p>
                                <p
                                    class="text-sm leading-relaxed text-blue-900/80 dark:text-blue-200/80"
                                >
                                    {t('welcome.srs.pace_desc', {
                                        total_days: totalCooldownDays,
                                        stages: srsRules.stage_mastered,
                                    })}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Band 3: Editorial Feature Craft -->
    <section id="features" class="py-20 sm:py-28">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div
                class="grid grid-cols-1 items-start gap-12 lg:grid-cols-12 lg:gap-16"
            >
                <!-- Left Sticky Column: Heading & Summary -->
                <div class="lg:sticky lg:top-24 lg:col-span-5">
                    <h2
                        class="text-foreground text-3xl leading-tight font-extrabold tracking-tight sm:text-4xl"
                    >
                        {t('welcome.features.title')}
                    </h2>
                    <p
                        class="text-muted-foreground mt-4 max-w-[48ch] text-base leading-relaxed"
                    >
                        {t('welcome.features.subtitle')}
                    </p>
                </div>

                <!-- Right Column: 4 Editorial Feature Rows -->
                <div class="lg:col-span-7">
                    <div class="border-border divide-border divide-y border-y">
                        {#each featureRows as row (row.titleKey)}
                            <div
                                class="flex items-start gap-5 py-7 first:pt-6 last:pb-6 sm:gap-6 sm:py-8"
                            >
                                <div
                                    class="mt-0.5 shrink-0 text-blue-600 dark:text-blue-400"
                                >
                                    <row.icon class="size-6" />
                                </div>
                                <div class="space-y-2">
                                    <h3
                                        class="text-foreground text-base font-bold"
                                    >
                                        {t(row.titleKey)}
                                    </h3>
                                    <p
                                        class="text-muted-foreground max-w-[58ch] text-base leading-relaxed"
                                    >
                                        {t(
                                            row.descKey,
                                            row.descKey ===
                                                'welcome.features.srs_desc'
                                                ? {
                                                      stages: srsRules.stage_mastered,
                                                  }
                                                : {},
                                        )}
                                    </p>
                                </div>
                            </div>
                        {/each}
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Band 4: Curriculum Ledger -->
    <section
        id="levels"
        class="border-border/80 bg-muted/30 border-t py-20 sm:py-28"
    >
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="max-w-2xl">
                <h2
                    class="text-foreground text-3xl leading-tight font-extrabold tracking-tight sm:text-4xl"
                >
                    {t('welcome.levels.title')}
                </h2>
                <p
                    class="text-muted-foreground mt-4 max-w-[54ch] text-base leading-relaxed"
                >
                    {t('welcome.levels.subtitle', {
                        words: vocabularyPerGroup,
                    })}
                </p>
            </div>

            {#if levels.length > 0}
                <div
                    class="border-border divide-border mt-12 divide-y border-y"
                >
                    {#each levels as level (level.id)}
                        {@const parsed = parseLevelInfo(level)}
                        <Link
                            href={levelsShow.url(level.id)}
                            class="group hover:bg-muted/40 grid grid-cols-1 items-center gap-3 py-5 transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:outline-none motion-reduce:transition-none sm:grid-cols-12 sm:gap-6 sm:px-3"
                        >
                            <div
                                class="flex items-baseline gap-4 sm:col-span-4"
                            >
                                <span
                                    class="shrink-0 text-sm font-semibold text-blue-600 tabular-nums dark:text-blue-400"
                                >
                                    {t('welcome.levels.level_label', {
                                        id: level.id,
                                    })}
                                </span>
                                <h3
                                    class="text-foreground text-base font-bold transition-colors duration-150 group-hover:text-blue-600 motion-reduce:transition-none dark:group-hover:text-blue-400"
                                >
                                    {parsed.title}
                                </h3>
                            </div>

                            <p
                                class="text-muted-foreground text-base leading-relaxed sm:col-span-5"
                            >
                                {parsed.description}
                            </p>

                            <div
                                class="flex items-center justify-between gap-4 sm:col-span-3 sm:justify-end"
                            >
                                <span
                                    class="text-muted-foreground text-sm tabular-nums"
                                >
                                    {t('welcome.levels.words_count', {
                                        count: (
                                            level.vocabularies_count ?? 0
                                        ).toLocaleString(),
                                    })} · {t('welcome.levels.groups_count', {
                                        count: level.groups_count ?? 0,
                                    })}
                                </span>

                                <span
                                    class="inline-flex items-center gap-1.5 text-sm font-semibold text-blue-600 dark:text-blue-400"
                                >
                                    <span>
                                        {t('welcome.levels.explore_level')}
                                    </span>
                                    <ArrowRight
                                        class="size-4 transition-transform duration-200 ease-[cubic-bezier(0.22,1,0.36,1)] group-hover:translate-x-1 motion-reduce:transition-none"
                                    />
                                </span>
                            </div>
                        </Link>
                    {/each}
                </div>
            {/if}

            <div
                class="mt-8 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-center"
            >
                <p class="text-muted-foreground text-base">
                    {t('welcome.levels.browse_all_title')}
                </p>

                <Button
                    asChild
                    variant="outline"
                    size="lg"
                    class="text-base font-semibold"
                >
                    {#snippet children(props)}
                        <Link href={levelsIndex.url()} class={props.class}>
                            <span>
                                {t('welcome.levels.browse_all_action')}
                            </span>
                            <ArrowRight class="size-4" />
                        </Link>
                    {/snippet}
                </Button>
            </div>
        </div>
    </section>

    <!-- Band 5: Full-Bleed Cobalt Horizon CTA -->
    <section
        id="demo"
        class="bg-blue-600 py-20 text-white sm:py-24 dark:bg-blue-700"
    >
        <div class="mx-auto max-w-4xl px-4 text-center sm:px-6 lg:px-8">
            <h2
                class="text-3xl leading-tight font-extrabold tracking-tight text-white sm:text-4xl"
            >
                {t('welcome.cta.title', { words: vocabularyPerGroup })}
            </h2>
            <p
                class="mx-auto mt-4 max-w-[48ch] text-base leading-relaxed text-blue-50/90"
            >
                {t('welcome.cta.subtitle')}
            </p>

            <div class="mt-8 flex justify-center">
                <Button
                    asChild
                    size="lg"
                    class="h-12 bg-white px-7 text-base font-semibold text-blue-700 shadow-sm transition-colors duration-200 ease-[cubic-bezier(0.22,1,0.36,1)] hover:bg-blue-50 focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-blue-600 motion-reduce:transition-none"
                >
                    {#snippet children(props)}
                        <Link href={primaryCtaHref} class={props.class}>
                            <span>{t('welcome.cta.start_now')}</span>
                            <ArrowRight class="size-4.5" />
                        </Link>
                    {/snippet}
                </Button>
            </div>
        </div>
    </section>
</div>

<style>
    .hero-paper-grid {
        background-image:
            linear-gradient(
                to right,
                color-mix(in oklab, var(--border) 55%, transparent) 1px,
                transparent 1px
            ),
            linear-gradient(
                to bottom,
                color-mix(in oklab, var(--border) 55%, transparent) 1px,
                transparent 1px
            );
        background-size: 48px 48px;
        mask-image: linear-gradient(
            to bottom,
            rgba(0, 0, 0, 0.85) 0%,
            rgba(0, 0, 0, 0.4) 55%,
            transparent 100%
        );
    }
</style>
