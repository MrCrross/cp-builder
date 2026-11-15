<script module lang="ts">
    import { index } from '@/routes/templates';

    export const layout = {
        breadcrumbs: [{ title: 'Шаблоны КП', href: index() }],
    };
</script>

<script lang="ts">
    import { Form, page, router } from '@inertiajs/svelte';
    import { destroy, index as templatesIndex, store, update } from '@/routes/templates';
    import AppHead from '@/shared/ui/AppHead.svelte';
    import Heading from '@/shared/ui/Heading.svelte';
    import { Badge } from '@/shared/ui/badge';
    import { Button } from '@/shared/ui/button';
    import { confirmDialog } from '@/shared/ui/confirm-dialog';
    import { FormDialog } from '@/shared/ui/form-dialog';
    import { Input } from '@/shared/ui/input';
    import InputError from '@/shared/ui/InputError.svelte';
    import { Label } from '@/shared/ui/label';
    import { SortableTh } from '@/shared/ui/sortable-th';
    import type { ProposalTemplateListItem } from '@/shared/api';

    const templates = $derived((page.props.templates as ProposalTemplateListItem[]) ?? []);
    const filters = $derived(page.props.filters as { search?: string; sort?: string; sort_dir?: string });
    const canManage = $derived((page.props.auth?.permissions ?? []).includes('templates.manage'));

    // -- Сортировка (серверная whitelist: name | default_title) ------------------
    const sortableFields = ['name', 'default_title'] as const;
    type TemplateSortField = (typeof sortableFields)[number];

    const sort = $derived<TemplateSortField>(
        sortableFields.includes(filters.sort as TemplateSortField) ? (filters.sort as TemplateSortField) : 'name',
    );
    const sortDir = $derived<'asc' | 'desc'>(filters.sort_dir === 'desc' ? 'desc' : 'asc');

    function applySort(field: string): void {
        const nextDir: 'asc' | 'desc' = sort === field && sortDir === 'asc' ? 'desc' : 'asc';

        router.get(
            templatesIndex.url(),
            { ...(filters.search ? { search: filters.search } : {}), sort: field, sort_dir: nextDir },
            { preserveScroll: true },
        );
    }

    // -- Создание и редактирование — в модалках (паттерн FormDialog, этап 5) ------
    let createTemplateOpen = $state(false);

    let editingTemplate = $state<ProposalTemplateListItem | null>(null);
    let editTemplateActive = $state(true);

    function startEditTemplate(template: ProposalTemplateListItem) {
        editingTemplate = template;
        editTemplateActive = template.active;
    }

    function toggleActive(template: ProposalTemplateListItem) {
        router.put(update.url(template), { name: template.name, default_title: template.default_title, active: !template.active }, { preserveScroll: true });
    }

    async function removeTemplate(template: ProposalTemplateListItem) {
        const ok = await confirmDialog({
            title: `Удалить шаблон «${template.name}»?`,
            description: 'Существующие КП сохранятся.',
            variant: 'danger',
            confirmText: 'Удалить',
        });
        if (!ok) return;
        router.delete(destroy.url(template), { preserveScroll: true });
    }
</script>

<AppHead title="Шаблоны КП" />

<h1 class="sr-only">Шаблоны коммерческих предложений</h1>

<div class="flex flex-col space-y-6 p-4">
    <div class="flex items-start justify-between gap-4">
        <Heading variant="small" title="Шаблоны" description="Начальные заголовки и блоки для новых КП. Контент копируется в документ при создании." />
        {#if canManage}
            <Button onclick={() => (createTemplateOpen = true)} data-test="create-template-open">Новый шаблон</Button>
        {/if}
    </div>

    <Form {...templatesIndex.form()} class="flex max-w-sm gap-2" options={{ preserveScroll: true }}>
        {#snippet children({ processing })}
            <input type="hidden" name="sort" value={sort} />
            <input type="hidden" name="sort_dir" value={sortDir} />
            <Input name="search" value={filters.search ?? ''} placeholder="Поиск по названию или заголовку" />
            <Button type="submit" variant="outline" disabled={processing}>Найти</Button>
        {/snippet}
    </Form>

    <div class="overflow-x-auto rounded-lg border border-line">
        <table class="w-full text-sm" data-test="templates-table">
            <thead>
            <tr class="border-b border-line text-left text-muted-foreground">
                <SortableTh field="name" label="Название" {sort} {sortDir} onsort={applySort} />
                <SortableTh field="default_title" label="Заголовок по умолчанию" {sort} {sortDir} onsort={applySort} />
                <th class="px-4 py-2 font-medium">Статус</th>
                <th class="px-4 py-2 text-right font-medium">Действия</th>
            </tr>
            </thead>
            <tbody>
            {#each templates as template (template.id)}
                <tr class="border-b border-line last:border-0">
                    <td class="px-4 py-2 font-medium">{template.name}</td>
                    <td class="px-4 py-2 text-muted-foreground">{template.default_title}</td>
                    <td class="px-4 py-2">
                        <Badge variant={template.active ? 'default' : 'secondary'}>{template.active ? 'Активен' : 'Отключён'}</Badge>
                    </td>
                    <td class="px-4 py-2 text-right">
                        {#if canManage}
                            <div class="flex justify-end gap-2">
                                <Button size="sm" variant="outline" onclick={() => startEditTemplate(template)}>Редактировать</Button>
                                <Button size="sm" variant="outline" onclick={() => toggleActive(template)}>
                                    {template.active ? 'Отключить' : 'Включить'}
                                </Button>
                                <Button size="sm" variant="ghost" onclick={() => removeTemplate(template)}>Удалить</Button>
                            </div>
                        {/if}
                    </td>
                </tr>
            {:else}
                <tr><td colspan="4" class="px-4 py-8 text-center text-muted-foreground">Шаблонов пока нет</td></tr>
            {/each}
            </tbody>
        </table>
    </div>
</div>

<FormDialog
    bind:open={createTemplateOpen}
    title="Новый шаблон"
    action={store.form()}
    submitText="Создать"
    submitTest="create-template"
    resetOnSuccess
>
    {#snippet children({ errors })}
        <div class="grid gap-2">
            <Label for="template-name">Название шаблона</Label>
            <Input id="template-name" name="name" maxlength={255} data-test="template-name" />
            <InputError message={errors.name} />
        </div>
        <div class="grid gap-2">
            <Label for="template-title">Заголовок документа по умолчанию</Label>
            <Input id="template-title" name="default_title" maxlength={500} data-test="template-default-title" />
            <InputError message={errors.default_title} />
        </div>
    {/snippet}
</FormDialog>

<FormDialog
    open={editingTemplate !== null}
    title="Редактировать шаблон"
    action={editingTemplate ? update.form(editingTemplate) : { action: '#', method: 'post' }}
    submitTest="save-template"
    onSuccess={() => (editingTemplate = null)}
>
    {#snippet children({ errors })}
        {#if editingTemplate}
            {@const template = editingTemplate}
            <div class="grid gap-2">
                <Label for="edit-template-name">Название шаблона</Label>
                <Input id="edit-template-name" name="name" value={template.name} maxlength={255} data-test="edit-template-name" />
                <InputError message={errors.name} />
            </div>
            <div class="grid gap-2">
                <Label for="edit-template-title">Заголовок документа по умолчанию</Label>
                <Input id="edit-template-title" name="default_title" value={template.default_title} maxlength={500} data-test="edit-template-default-title" />
                <InputError message={errors.default_title} />
            </div>
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="active" value="0" />
                <input type="checkbox" name="active" value="1" bind:checked={editTemplateActive} data-test="edit-template-active" />
                Активен
            </label>
        {/if}
    {/snippet}
</FormDialog>
