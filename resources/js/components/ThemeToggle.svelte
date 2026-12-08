<script lang="ts">
    import Check from '@lucide/svelte/icons/check';
    import Monitor from '@lucide/svelte/icons/monitor';
    import Moon from '@lucide/svelte/icons/moon';
    import Sun from '@lucide/svelte/icons/sun';
    import {
        DropdownMenu,
        DropdownMenuContent,
        DropdownMenuItem,
        DropdownMenuTrigger,
    } from '@/components/ui/dropdown-menu';
    import { t } from '@/lib/i18n';
    import { themeState } from '@/lib/theme.svelte';
    import { cn } from '@/lib/utils';
    import type { Appearance } from '@/types';

    let {
        class: className = '',
    }: {
        class?: string;
    } = $props();

    const { appearance, updateAppearance } = themeState();

    const options: { value: Appearance; key: string; icon: typeof Sun }[] = [
        { value: 'light', key: 'common.theme.light', icon: Sun },
        { value: 'dark', key: 'common.theme.dark', icon: Moon },
        { value: 'system', key: 'common.theme.system', icon: Monitor },
    ];
</script>

<DropdownMenu>
    <DropdownMenuTrigger asChild>
        {#snippet children(props)}
            <button
                type="button"
                class={{
                    'text-foreground/75 inline-flex size-9 cursor-pointer items-center justify-center rounded-full transition-[background-color,color,transform] duration-150 ease-[cubic-bezier(0.22,1,0.36,1)] hover:bg-blue-600/8 hover:text-blue-600 focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:outline-none active:scale-95 motion-reduce:transition-none dark:hover:bg-blue-400/12 dark:hover:text-blue-400': true,
                    [className]: Boolean(className),
                }}
                onclick={props.onclick}
                aria-expanded={props['aria-expanded']}
                aria-label={t('common.theme.toggle')}
            >
                <span class="sr-only">{t('common.theme.toggle')}</span>
                {#if appearance.value === 'light'}
                    <Sun
                        class="size-5 rotate-0 text-amber-500 transition-transform duration-300 hover:rotate-12 motion-reduce:transition-none"
                    />
                {:else if appearance.value === 'dark'}
                    <Moon
                        class="size-5 rotate-0 text-blue-600 transition-transform duration-300 hover:-rotate-12 motion-reduce:transition-none dark:text-blue-400"
                    />
                {:else}
                    <Monitor
                        class="size-5 text-zinc-600 transition-transform duration-300 motion-reduce:transition-none dark:text-zinc-300"
                    />
                {/if}
            </button>
        {/snippet}
    </DropdownMenuTrigger>
    <DropdownMenuContent align="end" class="w-36">
        {#each options as option (option.value)}
            <DropdownMenuItem asChild>
                {#snippet children(props)}
                    <button
                        type="button"
                        class={cn(
                            props.class,
                            'flex w-full items-center justify-between',
                        )}
                        onclick={() => {
                            updateAppearance(option.value);
                            props.onClick?.();
                        }}
                    >
                        <div class="flex items-center gap-2">
                            <option.icon class="size-4" />
                            <span>{t(option.key)}</span>
                        </div>
                        {#if appearance.value === option.value}
                            <Check class="text-primary size-4" />
                        {/if}
                    </button>
                {/snippet}
            </DropdownMenuItem>
        {/each}
    </DropdownMenuContent>
</DropdownMenu>
