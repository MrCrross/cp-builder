<script lang="ts">
    import { onMount } from 'svelte';
    import XIcon from '@lucide/svelte/icons/x';
    import { cn } from '@/shared/lib/utils';

    export interface MultiSelectOption {
        value: string;
        label: string;
    }

    let {
        options,
        values = $bindable([]),
        placeholder = 'Выберите…',
        searchPlaceholder = 'Поиск…',
        emptyText = 'Ничего не найдено',
        class: className = '',
        onchange,
        ...rest
    }: {
        options: MultiSelectOption[];
        values?: string[];
        placeholder?: string;
        searchPlaceholder?: string;
        emptyText?: string;
        class?: string;
        onchange?: (values: string[]) => void;
        [key: string]: unknown;
    } = $props();

    let open = $state(false);
    let search = $state('');
    let highlighted = $state(0);
    let root: HTMLDivElement | null = null;
    let inputElement: HTMLInputElement | null = null;

    const listboxId = `multi-select-listbox-${crypto.randomUUID()}`;

    const labels = $derived(new Map(options.map((option) => [option.value, option.label])));

    const filtered = $derived(
        options.filter(
            (option) =>
                !values.includes(option.value) &&
                option.label.toLowerCase().includes(search.trim().toLowerCase()),
        ),
    );

    function commit(next: string[]): void {
        values = next;
        onchange?.(next);
    }

    function add(value: string): void {
        if (!values.includes(value)) {
            commit([...values, value]);
        }
        search = '';
        highlighted = 0;
        inputElement?.focus();
    }

    function remove(value: string): void {
        commit(values.filter((item) => item !== value));
    }

    function onKeyDown(event: KeyboardEvent): void {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            if (filtered.length > 0) {
                highlighted = (highlighted + 1) % filtered.length;
            }
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            if (filtered.length > 0) {
                highlighted = (highlighted - 1 + filtered.length) % filtered.length;
            }
        } else if (event.key === 'Enter') {
            event.preventDefault();
            const option = filtered[highlighted] ?? filtered[0];
            if (option) {
                add(option.value);
            }
        } else if (event.key === 'Escape') {
            open = false;
        } else if (event.key === 'Backspace' && search === '' && values.length > 0) {
            commit(values.slice(0, -1));
        }
    }

    onMount(() => {
        const handlePointerDown = (event: PointerEvent) => {
            if (!open || !root) return;

            const target = event.target as Node | null;
            if (target && !root.contains(target)) {
                open = false;
            }
        };

        document.addEventListener('pointerdown', handlePointerDown);

        return () => {
            document.removeEventListener('pointerdown', handlePointerDown);
        };
    });
</script>

<div class={cn('relative', className)} bind:this={root} {...rest}>
    <div
        class="flex min-h-9 w-full flex-wrap items-center gap-1 rounded-md border border-input bg-background px-2 py-1 text-sm shadow-sm transition-colors focus-within:outline-none focus-within:ring-2 focus-within:ring-ring focus-within:ring-offset-2"
    >
        {#each values as value (value)}
            <span
                class="inline-flex items-center gap-1 rounded-full border border-transparent bg-secondary px-2 py-0.5 text-xs font-medium text-secondary-foreground"
                data-test="multi-select-chip"
            >
                {labels.get(value) ?? value}
                <button
                    type="button"
                    aria-label={`Убрать: ${labels.get(value) ?? value}`}
                    class="rounded-full outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
                    onclick={() => remove(value)}
                    data-test="multi-select-remove"
                >
                    <XIcon class="size-3" />
                </button>
            </span>
        {/each}
        <input
            bind:this={inputElement}
            bind:value={search}
            onfocus={() => (open = true)}
            oninput={() => {
                open = true;
                highlighted = 0;
            }}
            onkeydown={onKeyDown}
            placeholder={values.length === 0 ? placeholder : searchPlaceholder}
            class="min-w-16 flex-1 bg-transparent px-1 py-0.5 text-sm outline-none placeholder:text-muted-foreground"
            role="combobox"
            aria-expanded={open}
            aria-controls={listboxId}
            aria-label={placeholder}
            data-test="multi-select-input"
        />
    </div>
    {#if open}
        <div
            id={listboxId}
            class="absolute left-0 right-0 top-full z-50 mt-1 max-h-60 overflow-y-auto rounded-md border bg-popover p-1 text-popover-foreground shadow-md"
            role="listbox"
            aria-multiselectable="true"
        >
            {#each filtered as option, index (option.value)}
                <div
                    role="option"
                    aria-selected="false"
                    tabindex="-1"
                    class={cn(
                        'flex cursor-pointer select-none items-center rounded-sm px-2 py-1.5 text-sm outline-none',
                        index === highlighted && 'bg-accent text-accent-foreground',
                    )}
                    onmouseenter={() => (highlighted = index)}
                    onclick={() => add(option.value)}
                    onkeydown={(event) => {
                        if (event.key === 'Enter' || event.key === ' ') {
                            event.preventDefault();
                            add(option.value);
                        }
                    }}
                    data-test="multi-select-option"
                >
                    {option.label}
                </div>
            {:else}
                <div class="px-2 py-1.5 text-sm text-muted-foreground">{emptyText}</div>
            {/each}
        </div>
    {/if}
</div>
