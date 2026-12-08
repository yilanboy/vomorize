<script lang="ts">
    import Github from '@/components/icons/Github.svelte';
    import { t } from '@/lib/i18n';
    import { cn } from '@/lib/utils';

    let { class: className = '' }: { class?: string } = $props();

    const currentYear = new Date().getFullYear();
</script>

<footer
    data-test="app-footer"
    class={cn(
        'border-border bg-background border-t transition-colors duration-300',
        className,
    )}
>
    <div
        class="text-muted-foreground mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-6 text-sm sm:px-6 lg:px-8"
    >
        <div>
            <span>{t('common.footer.copyright', { year: currentYear })}</span>
        </div>

        <div class="flex items-center gap-4">
            <a
                href="https://github.com/yilanboy/vomorize"
                target="_blank"
                rel="noopener noreferrer"
                class="text-muted-foreground hover:text-foreground inline-flex items-center gap-2 transition-colors duration-200"
                aria-label={t('common.nav.github')}
            >
                <Github class="size-4.5" />
                <span class="font-medium">{t('common.footer.github')}</span>
            </a>
        </div>
    </div>
</footer>
