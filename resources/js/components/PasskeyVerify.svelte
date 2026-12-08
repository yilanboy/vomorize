<script lang="ts">
    import type { UrlMethodPair } from '@inertiajs/core';
    import { router } from '@inertiajs/svelte';
    import { usePasskeyVerify } from '@laravel/passkeys/svelte';
    import Fingerprint from '@lucide/svelte/icons/fingerprint';
    import { untrack } from 'svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Separator } from '@/components/ui/separator';
    import { Spinner } from '@/components/ui/spinner';
    import { t } from '@/lib/i18n';
    import { resolvePasskeyErrorMessage } from '@/lib/passkeyError';
    import { cn } from '@/lib/utils';

    type Props = {
        routes?: {
            options: UrlMethodPair;
            submit: UrlMethodPair;
        };
        label?: string;
        loadingLabel?: string;
        separator?: string;
        showSeparator?: boolean;
        separatorPosition?: 'before' | 'after';
        class?: string;
    };

    let props: Props = $props();
    const initialRoutes = untrack(() => props.routes);

    const passkeyVerify = usePasskeyVerify({
        ...(initialRoutes
            ? {
                  routes: {
                      options: initialRoutes.options.url,
                      submit: initialRoutes.submit.url,
                  },
              }
            : {}),
        onSuccess: (response) => {
            const redirect = response.redirect;
            router.visit(redirect ?? '/dashboard');
        },
    });
    const errorMessage = $derived(
        resolvePasskeyErrorMessage(
            passkeyVerify.errorInstance,
            passkeyVerify.error,
        ),
    );
</script>

{#if passkeyVerify.isSupported}
    {#if (props.showSeparator ?? true) && props.separatorPosition === 'before'}
        <div class="relative my-6">
            <div class="absolute inset-0 flex items-center">
                <Separator class="w-full" />
            </div>
            <div class="relative flex justify-center text-sm font-medium">
                <span
                    class="bg-card text-muted-foreground px-3 text-sm font-medium"
                >
                    {props.separator ?? t('auth.login.or_alternative')}
                </span>
            </div>
        </div>
    {/if}

    <div class="grid gap-2">
        <Button
            type="button"
            variant="outline"
            class={cn('w-full', props.class)}
            onclick={passkeyVerify.verify}
            disabled={passkeyVerify.isLoading}
        >
            {#if passkeyVerify.isLoading}
                <Spinner />
            {:else}
                <Fingerprint class="size-4" />
            {/if}
            <span>
                {passkeyVerify.isLoading
                    ? (props.loadingLabel ?? t('auth.login.passkey_loading'))
                    : (props.label ?? t('auth.login.passkey_button'))}
            </span>
        </Button>

        {#if errorMessage}
            <div class="text-center">
                <InputError message={errorMessage} />
            </div>
        {/if}
    </div>

    {#if (props.showSeparator ?? true) && props.separatorPosition !== 'before'}
        <div class="relative my-6">
            <div class="absolute inset-0 flex items-center">
                <Separator class="w-full" />
            </div>
            <div class="relative flex justify-center text-sm font-medium">
                <span
                    class="bg-card text-muted-foreground px-3 text-sm font-medium"
                >
                    {props.separator ?? t('auth.or_email')}
                </span>
            </div>
        </div>
    {/if}
{/if}
