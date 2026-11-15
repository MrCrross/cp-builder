<script lang="ts">
    import type { Snippet } from 'svelte';
    import { getContext } from 'svelte';
    import { cn } from '@/shared/lib/utils';
    import { DIALOG_CONTEXT, type DialogContext } from './context';

    let { class: className = '', children }: { class?: string; children?: Snippet } = $props();

    const { open, setOpen } = getContext<DialogContext>(DIALOG_CONTEXT);

    const close = () => setOpen(false);
</script>

<svelte:window
    onkeydown={(event) => {
        if (event.key === 'Escape') close();
    }}
/>

{#if open()}
    <div class="fixed inset-0 z-50 flex items-center justify-center">
        <button
            type="button"
            class="fixed inset-0 bg-black/50"
            aria-label="Close"
            onclick={close}
        ></button>
        <div
            class={cn(
                'relative z-10 w-full max-w-lg rounded-lg border bg-background p-6 shadow-lg',
                // Длинное содержимое (списки внутри диалога) не должно уходить
                // за viewport: fixed-диалог страницей не проскроллить, и
                // верхние контролы становятся недоступны для клика.
                'max-h-[90vh] overflow-y-auto',
                className,
            )}
            role="dialog"
            aria-modal="true"
        >
            {@render children?.()}
        </div>
    </div>
{/if}
