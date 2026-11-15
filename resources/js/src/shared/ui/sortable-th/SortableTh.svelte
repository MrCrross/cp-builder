<script lang="ts">
    import ArrowDownIcon from '@lucide/svelte/icons/arrow-down';
    import ArrowUpIcon from '@lucide/svelte/icons/arrow-up';

    /**
     * Кликабельная ячейка заголовка таблицы для серверной whitelist-
     * сортировки (паттерн этапа 1): показывает текущее направление,
     * aria-sort для доступности, `data-test="sort-<field>"` для e2e.
     * Состояние (sort/sort_dir) живёт в URL/пропсах страницы.
     */
    let {
        field,
        label,
        align = 'left',
        sort,
        sortDir,
        onsort,
    }: {
        field: string;
        label: string;
        align?: 'left' | 'right';
        sort: string;
        sortDir: 'asc' | 'desc';
        onsort: (field: string) => void;
    } = $props();
</script>

<th
    class={['px-4 py-2 font-medium', align === 'right' && 'text-right']}
    aria-sort={sort === field ? (sortDir === 'asc' ? 'ascending' : 'descending') : undefined}
>
    <button
        type="button"
        data-test={`sort-${field}`}
        class="inline-flex items-center gap-1 whitespace-nowrap hover:text-foreground"
        onclick={() => onsort(field)}
    >
        {label}
        {#if sort === field}
            {#if sortDir === 'asc'}
                <ArrowUpIcon class="size-3.5" />
            {:else}
                <ArrowDownIcon class="size-3.5" />
            {/if}
        {/if}
    </button>
</th>
