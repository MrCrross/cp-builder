<script module lang="ts">
    import { index } from '@/routes/projects';

    export const layout = {
        breadcrumbs: [{ title: 'Проекты', href: index() }],
    };
</script>

<script lang="ts">
    import { Form, page, router } from '@inertiajs/svelte';
    import { destroy, index as projectsIndex, show, store, update } from '@/routes/projects';
    import AppHead from '@/shared/ui/AppHead.svelte';
    import Heading from '@/shared/ui/Heading.svelte';
    import { Button } from '@/shared/ui/button';
    import { Pagination } from '@/shared/ui/pagination';
    import { confirmDialog } from '@/shared/ui/confirm-dialog';
    import { FormDialog } from '@/shared/ui/form-dialog';
    import { Input } from '@/shared/ui/input';
    import InputError from '@/shared/ui/InputError.svelte';
    import { Label } from '@/shared/ui/label';
    import { SortableTh } from '@/shared/ui/sortable-th';
    import type { ProjectListItem } from '@/shared/api';

    interface PaginatedProjects {
        data: ProjectListItem[];
        links: { url: string | null; label: string; active: boolean }[];
        meta?: unknown;
    }

    const projects = $derived((page.props.projects as PaginatedProjects) ?? { data: [], links: [] });
    const filters = $derived(page.props.filters as { search?: string; sort?: string; sort_dir?: string });
    const canManage = $derived((page.props.auth?.permissions ?? []).includes('projects.manage'));

    // -- Сортировка (серверная whitelist: name | client | updated_at) -----------
    const sortableFields = ['name', 'client', 'updated_at'] as const;
    type ProjectSortField = (typeof sortableFields)[number];

    const sort = $derived<ProjectSortField>(
        sortableFields.includes(filters.sort as ProjectSortField) ? (filters.sort as ProjectSortField) : 'updated_at',
    );
    const sortDir = $derived<'asc' | 'desc'>(filters.sort_dir === 'asc' ? 'asc' : 'desc');

    function applySort(field: string): void {
        const nextDir: 'asc' | 'desc' = sort === field && sortDir === 'asc' ? 'desc' : 'asc';

        router.get(
            projectsIndex.url(),
            { ...(filters.search ? { search: filters.search } : {}), sort: field, sort_dir: nextDir },
            { preserveScroll: true },
        );
    }

    // -- Создание и редактирование — в модалках (паттерн FormDialog, этап 5) ------
    let createProjectOpen = $state(false);

    let editingProject = $state<ProjectListItem | null>(null);

    function startEditProject(project: ProjectListItem) {
        editingProject = project;
    }

    function formatUpdatedAt(iso: string | null): string {
        return iso ? new Date(iso).toLocaleString('ru-RU', { dateStyle: 'medium', timeStyle: 'short' }) : '—';
    }

    async function removeProject(project: ProjectListItem) {
        const ok = await confirmDialog({
            title: `Удалить проект «${project.name}»?`,
            description: 'Проект с КП удалить нельзя.',
            variant: 'danger',
            confirmText: 'Удалить',
        });
        if (!ok) return;
        router.delete(destroy.url(project), { preserveScroll: true });
    }
</script>

<AppHead title="Проекты" />

<h1 class="sr-only">Проекты</h1>

<div class="flex flex-col space-y-6 p-4">
    <div class="flex items-start justify-between gap-4">
        <Heading variant="small" title="Проекты" description="Группировка коммерческих предложений по клиентским проектам." />
        {#if canManage}
            <Button onclick={() => (createProjectOpen = true)} data-test="create-project-open">Новый проект</Button>
        {/if}
    </div>

    <Form {...projectsIndex.form()} class="flex max-w-sm gap-2" options={{ preserveScroll: true }}>
        {#snippet children({ processing })}
            <input type="hidden" name="sort" value={sort} />
            <input type="hidden" name="sort_dir" value={sortDir} />
            <Input name="search" value={filters.search ?? ''} placeholder="Поиск по названию или клиенту" />
            <Button type="submit" variant="outline" disabled={processing}>Найти</Button>
        {/snippet}
    </Form>

    <div class="overflow-x-auto rounded-lg border border-line">
        <table class="w-full text-sm" data-test="projects-table">
            <thead>
            <tr class="border-b border-line text-left text-muted-foreground">
                <SortableTh field="name" label="Название" {sort} {sortDir} onsort={applySort} />
                <SortableTh field="client" label="Клиент" {sort} {sortDir} onsort={applySort} />
                <th class="px-4 py-2 font-medium">Контакт</th>
                <th class="px-4 py-2 text-right font-medium">КП</th>
                <SortableTh field="updated_at" label="Обновлён" {sort} {sortDir} onsort={applySort} />
                <th class="px-4 py-2 text-right font-medium">Действия</th>
            </tr>
            </thead>
            <tbody>
            {#each projects.data as project (project.id)}
                <tr class="border-b border-line last:border-0">
                    <td class="px-4 py-2 font-medium">
                        <a href={show.url(project)} class="hover:underline" data-test="project-link">{project.name}</a>
                    </td>
                    <td class="px-4 py-2 text-muted-foreground">{project.client_name ?? '—'}</td>
                    <td class="px-4 py-2 text-muted-foreground">{project.client_contact ?? '—'}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{project.proposals_count}</td>
                    <td class="px-4 py-2 text-muted-foreground">{formatUpdatedAt(project.updated_at)}</td>
                    <td class="px-4 py-2 text-right">
                        {#if canManage}
                            <div class="flex justify-end gap-2">
                                <Button size="sm" variant="outline" onclick={() => startEditProject(project)}>Редактировать</Button>
                                <Button size="sm" variant="ghost" onclick={() => removeProject(project)}>Удалить</Button>
                            </div>
                        {/if}
                    </td>
                </tr>
            {:else}
                <tr><td colspan="6" class="px-4 py-8 text-center text-muted-foreground">Проектов пока нет</td></tr>
            {/each}
            </tbody>
        </table>
    </div>

    {#if projects.links.length > 3}
        <Pagination links={projects.links} />
    {/if}
</div>

<FormDialog
    bind:open={createProjectOpen}
    title="Новый проект"
    action={store.form()}
    submitText="Создать"
    submitTest="create-project"
    resetOnSuccess
>
    {#snippet children({ errors })}
        <div class="grid gap-2">
            <Label for="project-name">Название проекта</Label>
            <Input id="project-name" name="name" maxlength={255} data-test="project-name" />
            <InputError message={errors.name} />
        </div>
        <div class="grid gap-2">
            <Label for="project-client">Клиент</Label>
            <Input id="project-client" name="client_name" maxlength={255} />
            <InputError message={errors.client_name} />
        </div>
        <div class="grid gap-2">
            <Label for="project-contact">Контакт клиента</Label>
            <Input id="project-contact" name="client_contact" maxlength={255} />
            <InputError message={errors.client_contact} />
        </div>
    {/snippet}
</FormDialog>

<FormDialog
    open={editingProject !== null}
    title="Редактировать проект"
    action={editingProject ? update.form(editingProject) : { action: '#', method: 'post' }}
    submitTest="save-project"
    onSuccess={() => (editingProject = null)}
>
    {#snippet children({ errors })}
        {#if editingProject}
            {@const project = editingProject}
            <div class="grid gap-2">
                <Label for="edit-project-name">Название проекта</Label>
                <Input id="edit-project-name" name="name" value={project.name} maxlength={255} data-test="edit-project-name" />
                <InputError message={errors.name} />
            </div>
            <div class="grid gap-2">
                <Label for="edit-project-client">Клиент</Label>
                <Input id="edit-project-client" name="client_name" value={project.client_name ?? ''} maxlength={255} />
                <InputError message={errors.client_name} />
            </div>
            <div class="grid gap-2">
                <Label for="edit-project-contact">Контакт клиента</Label>
                <Input id="edit-project-contact" name="client_contact" value={project.client_contact ?? ''} maxlength={255} />
                <InputError message={errors.client_contact} />
            </div>
        {/if}
    {/snippet}
</FormDialog>
