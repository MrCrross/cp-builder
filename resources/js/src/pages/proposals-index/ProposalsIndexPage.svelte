<script module lang="ts">
    import { index } from '@/routes/proposals';

    export const layout = {
        breadcrumbs: [{ title: 'Коммерческие предложения', href: index() }],
    };
</script>

<script lang="ts">
    import { Form, page, router } from '@inertiajs/svelte';
    import { create, index as proposalsIndex } from '@/routes/proposals';
    import { destroy, issue, restore, archive, newDraft, rotateLink } from '@/routes/proposals';
    import AppHead from '@/shared/ui/AppHead.svelte';
    import Heading from '@/shared/ui/Heading.svelte';
    import { Badge } from '@/shared/ui/badge';
    import { Button } from '@/shared/ui/button';
    import { Pagination } from '@/shared/ui/pagination';
    import { confirmDialog } from '@/shared/ui/confirm-dialog';
    import { Input } from '@/shared/ui/input';
    import * as Select from '@/shared/ui/select';
    import ArrowDownIcon from '@lucide/svelte/icons/arrow-down';
    import ArrowUpDownIcon from '@lucide/svelte/icons/arrow-up-down';
    import ArrowUpIcon from '@lucide/svelte/icons/arrow-up';
    import {
        formatMoney,
        type ProposalIndexFilters,
        type ProposalListItem,
        type ProposalSortField,
        type ProposalStatus,
        type SortDirection,
    } from '@/shared/api';

    interface PaginatedProposals {
        data: ProposalListItem[];
        links: { url: string | null; label: string; active: boolean }[];
        meta?: unknown;
    }

    const proposals = $derived((page.props.proposals as PaginatedProposals) ?? { data: [], links: [] });
    const filters = $derived((page.props.filters as ProposalIndexFilters) ?? {});

    const canMutate = $derived((page.props.auth?.permissions ?? []).includes('proposals.update'));

    const statusLabels: Record<ProposalStatus, string> = {
        draft: 'Черновик',
        issued: 'Выпущено',
        archived: 'Архив',
    };

    const sortableFields: ProposalSortField[] = ['number', 'title', 'status', 'total', 'updated_at'];
    const sort = $derived<ProposalSortField>(
        sortableFields.includes(filters.sort as ProposalSortField) ? (filters.sort as ProposalSortField) : 'updated_at',
    );
    const sortDir = $derived<SortDirection>(filters.sort_dir === 'asc' ? 'asc' : 'desc');

    // Селект не принимает пустое значение: «все статусы» ('') представлено 'all'.
    let statusValue = $state('all');

    $effect(() => {
        statusValue = filters.status ? filters.status : 'all';
    });

    const hasActiveFilters = $derived(Boolean(filters.status || filters.search_product || filters.search_number));

    function filterParams(): Record<string, string> {
        const params: Record<string, string> = {};

        if (filters.status) {
            params.status = filters.status;
        }
        if (filters.search_product) {
            params.search_product = filters.search_product;
        }
        if (filters.search_number) {
            params.search_number = filters.search_number;
        }

        return params;
    }

    function applySort(field: ProposalSortField): void {
        const nextDir: SortDirection = sort === field && sortDir === 'asc' ? 'desc' : 'asc';

        router.get(
            proposalsIndex.url(),
            { ...filterParams(), sort: field, sort_dir: nextDir },
            { preserveScroll: true },
        );
    }

    function ariaSort(field: ProposalSortField): 'ascending' | 'descending' | undefined {
        return sort === field ? (sortDir === 'asc' ? 'ascending' : 'descending') : undefined;
    }

    function formatUpdatedAt(iso: string | null): string {
        return iso ? new Date(iso).toLocaleString('ru-RU', { dateStyle: 'medium', timeStyle: 'short' }) : '—';
    }

    async function removeProposal(item: ProposalListItem) {
        const ok = await confirmDialog({
            title: `Удалить черновик «${item.title ?? 'без названия'}»?`,
            description: 'Действие необратимо.',
            variant: 'danger',
            confirmText: 'Удалить',
        });
        if (!ok) return;
        router.delete(destroy.url(item), { preserveScroll: true });
    }

    async function doIssue(item: ProposalListItem) {
        const ok = await confirmDialog({
            title: `Выпустить КП «${item.title ?? ''}»?`,
            description: 'Публичный документ будет создан.',
            confirmText: 'Выпустить',
        });
        if (!ok) return;
        router.post(issue.url(item), {}, { preserveScroll: true });
    }

    async function doArchive(item: ProposalListItem) {
        const ok = await confirmDialog({
            title: 'Архивировать КП?',
            description: 'Публичная ссылка будет закрыта.',
            variant: 'danger',
            confirmText: 'Архивировать',
        });
        if (!ok) return;
        router.post(archive.url(item), {}, { preserveScroll: true });
    }

    async function doRotate(item: ProposalListItem) {
        const ok = await confirmDialog({
            title: 'Заменить публичную ссылку?',
            description: 'Старая ссылка перестанет работать.',
            confirmText: 'Заменить',
        });
        if (!ok) return;
        router.post(rotateLink.url(item), {}, { preserveScroll: true });
    }
</script>

<AppHead title="Коммерческие предложения" />

<h1 class="sr-only">Коммерческие предложения</h1>

<div class="flex flex-col space-y-6 p-4">
    <div class="flex items-start justify-between gap-4">
        <Heading variant="small" title="Коммерческие предложения" description="Реестр документов: черновики, выпуск, архив." />
        {#if canMutate}
            <Button asChild data-test="create-proposal">
                {#snippet children(props)}
                    <a {...props} href={create.url()}>Новое КП</a>
                {/snippet}
            </Button>
        {/if}
    </div>

    <Form {...proposalsIndex.form()} class="flex flex-wrap items-center gap-2" options={{ preserveScroll: true }}>
        {#snippet children({ processing })}
            <input type="hidden" name="status" value={statusValue === 'all' ? '' : statusValue} />
            <Input
                name="search_product"
                value={filters.search_product ?? ''}
                placeholder="Поиск по товару"
                class="w-56"
                data-test="filter-search-product"
            />
            <Input
                name="search_number"
                value={filters.search_number ?? ''}
                placeholder="Номер КП"
                class="w-40"
                data-test="filter-search-number"
            />
            <Select.Root value={statusValue} onValueChange={(value) => (statusValue = value)}>
                <Select.Trigger class="w-44" aria-label="Фильтр по статусу" data-test="filter-status">
                    <Select.Value placeholder="Все статусы" />
                </Select.Trigger>
                <Select.Content>
                    <Select.Item value="all" label="Все статусы">Все статусы</Select.Item>
                    <Select.Item value="draft" label="Черновик">Черновик</Select.Item>
                    <Select.Item value="issued" label="Выпущено">Выпущено</Select.Item>
                    <Select.Item value="archived" label="Архив">Архив</Select.Item>
                </Select.Content>
            </Select.Root>
            <Button type="submit" variant="outline" disabled={processing}>Найти</Button>
        {/snippet}
    </Form>

    {#snippet sortableTh(field: ProposalSortField, label: string, align: 'left' | 'right')}
        <th class={['px-4 py-2 font-medium', align === 'right' && 'text-right']} aria-sort={ariaSort(field)}>
            <button
                type="button"
                data-test={`sort-${field}`}
                class="inline-flex items-center gap-1 whitespace-nowrap hover:text-foreground"
                onclick={() => applySort(field)}
            >
                {label}
                {#if sort === field}
                    {#if sortDir === 'asc'}
                        <ArrowUpIcon class="size-3.5" />
                    {:else}
                        <ArrowDownIcon class="size-3.5" />
                    {/if}
                {:else}
                    <ArrowUpDownIcon class="size-3.5 opacity-40" />
                {/if}
            </button>
        </th>
    {/snippet}

    <div class="overflow-x-auto rounded-lg border border-line">
        <table class="w-full text-sm" data-test="proposals-table">
            <thead>
            <tr class="border-b border-line text-left text-muted-foreground">
                {@render sortableTh('number', 'Номер', 'left')}
                {@render sortableTh('title', 'Название', 'left')}
                {@render sortableTh('status', 'Статус', 'left')}
                {@render sortableTh('total', 'Сумма', 'right')}
                <th class="px-4 py-2 font-medium">Версии</th>
                {@render sortableTh('updated_at', 'Обновлено', 'left')}
                <th class="px-4 py-2 text-right font-medium">Действия</th>
            </tr>
            </thead>
            <tbody>
            {#each proposals.data as item (item.id)}
                <tr class="border-b border-line last:border-0">
                    <td class="px-4 py-2 font-medium tabular-nums">{item.number ?? '—'}</td>
                    <td class="px-4 py-2">
                        <a href={`/proposals/${item.id}`} class="hover:underline" data-test="proposal-link">
                            {item.title ?? 'Без названия'}
                        </a>
                    </td>
                    <td class="px-4 py-2">
                        <Badge variant={item.status === 'issued' ? 'default' : 'secondary'}>
                            {statusLabels[item.status]}
                        </Badge>
                    </td>
                    <td class="px-4 py-2 text-right tabular-nums">
                        {#if item.total_min != null && item.total_max != null}
                            {item.total_min === item.total_max
                                ? formatMoney(item.total_min)
                                : `${formatMoney(item.total_min)} – ${formatMoney(item.total_max)}`}
                        {:else}
                            —
                        {/if}
                    </td>
                    <td class="px-4 py-2 tabular-nums">{item.versions_count}</td>
                    <td class="whitespace-nowrap px-4 py-2 text-muted-foreground">{formatUpdatedAt(item.updated_at)}</td>
                    <td class="px-4 py-2 text-right">
                        {#if canMutate}
                            <div class="flex justify-end gap-2">
                                {#if item.status === 'draft' && item.has_draft}
                                    <Button size="sm" variant="outline" onclick={() => doIssue(item)}>Выпустить</Button>
                                    <Button size="sm" variant="ghost" onclick={() => removeProposal(item)}>Удалить</Button>
                                {/if}
                                {#if item.status === 'issued'}
                                    {#if item.has_draft}
                                        <Badge variant="outline">Есть черновик v{item.versions_count + 1}</Badge>
                                    {:else}
                                        <Button size="sm" variant="outline" onclick={() => router.post(newDraft.url(item), {}, { preserveScroll: true })}>Новая версия</Button>
                                    {/if}
                                    <Button size="sm" variant="ghost" onclick={() => doArchive(item)}>В архив</Button>
                                    <Button size="sm" variant="ghost" onclick={() => doRotate(item)}>Заменить ссылку</Button>
                                {/if}
                                {#if item.status === 'archived'}
                                    <Button size="sm" variant="outline" onclick={() => router.post(restore.url(item), {}, { preserveScroll: true })}>Восстановить</Button>
                                {/if}
                            </div>
                        {/if}
                    </td>
                </tr>
            {:else}
                <tr>
                    <td colspan="7" class="px-4 py-8 text-center text-muted-foreground">
                        {hasActiveFilters ? 'Ничего не найдено. Попробуйте изменить фильтры.' : 'Пока нет документов'}
                    </td>
                </tr>
            {/each}
            </tbody>
        </table>
    </div>

    {#if proposals.links.length > 3}
        <Pagination links={proposals.links} />
    {/if}
</div>
