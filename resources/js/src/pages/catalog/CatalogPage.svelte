<script module lang="ts">
    import { index } from '@/routes/catalog';

    export const layout = {
        breadcrumbs: [{ title: 'Номенклатура', href: index() }],
    };
</script>

<script lang="ts">
    import { Form, page, router } from '@inertiajs/svelte';
    import { index as catalogIndex } from '@/routes/catalog';
    import { destroy as destroyItem, image as itemImage, store as storeItem, update as updateItem } from '@/routes/catalog/items';
    import AppHead from '@/shared/ui/AppHead.svelte';
    import Heading from '@/shared/ui/Heading.svelte';
    import { Badge } from '@/shared/ui/badge';
    import { Button } from '@/shared/ui/button';
    import { Pagination } from '@/shared/ui/pagination';
    import { confirmDialog } from '@/shared/ui/confirm-dialog';
    import { FormDialog } from '@/shared/ui/form-dialog';
    import { Input } from '@/shared/ui/input';
    import InputError from '@/shared/ui/InputError.svelte';
    import { Label } from '@/shared/ui/label';
    import { MultiSelect } from '@/shared/ui/multi-select';
    import { SortableTh } from '@/shared/ui/sortable-th';
    import { formatMoney, type CatalogCategoryListItem, type CatalogItemListItem } from '@/shared/api';
    import CategoriesDialog from './CategoriesDialog.svelte';

    interface PaginatedItems {
        data: CatalogItemListItem[];
        links: { url: string | null; label: string; active: boolean }[];
        meta?: unknown;
    }

    const categories = $derived((page.props.categories as CatalogCategoryListItem[]) ?? []);
    const items = $derived((page.props.items as PaginatedItems) ?? { data: [], links: [] });
    const filters = $derived(page.props.filters as { search?: string; category_ids?: number[]; active?: string; sort?: string; sort_dir?: string });
    const canManage = $derived((page.props.auth?.permissions ?? []).includes('catalog.manage'));

    // Мультиселект категорий: локальное состояние синхронизируется с серверными фильтрами.
    let selectedCategoryIds = $state<string[]>([]);

    $effect(() => {
        selectedCategoryIds = (filters.category_ids ?? []).map(String);
    });

    const categoryOptions = $derived(
        categories.map((category) => ({
            value: String(category.id),
            label: `${category.name} · ${category.items_count}`,
        })),
    );

    function filterParams(): Record<string, string> {
        const params: Record<string, string> = {};

        if (filters.search) {
            params.search = filters.search;
        }
        if (filters.active) {
            params.active = filters.active;
        }

        return params;
    }

    function applyCategories(values: string[]): void {
        router.get(
            catalogIndex.url(),
            { ...filterParams(), category_ids: values },
            { preserveScroll: true },
        );
    }

    function itemImageUrl(item: CatalogItemListItem): string | null {
        if (!item.image) return null;
        if (/^https?:\/\//.test(item.image)) return item.image;
        return itemImage.url({ query: { path: item.image } });
    }

    // -- Сортировка -------------------------------------------------------------
    const sortableFields = ['name', 'category', 'price'] as const;
    type CatalogSortField = (typeof sortableFields)[number];

    const sort = $derived<CatalogSortField>(
        sortableFields.includes(filters.sort as CatalogSortField) ? (filters.sort as CatalogSortField) : 'name',
    );
    const sortDir = $derived<'asc' | 'desc'>(filters.sort_dir === 'desc' ? 'desc' : 'asc');

    function applySort(field: string): void {
        const nextDir: 'asc' | 'desc' = sort === field && sortDir === 'asc' ? 'desc' : 'asc';

        router.get(
            catalogIndex.url(),
            { ...filterParams(), category_ids: selectedCategoryIds, sort: field, sort_dir: nextDir },
            { preserveScroll: true },
        );
    }

    // -- Категории ---------------------------------------------------------------
    let categoriesDialogOpen = $state(false);

    // -- Создание позиции ---------------------------------------------------------
    let createItemOpen = $state(false);
    let createItemCategoryId = $state<number | ''>('');
    let createImagePreview = $state<string | null>(null);

    function openCreateItem() {
        createItemCategoryId = '';
        createImagePreview = null;
        createItemOpen = true;
    }

    function onCreateImageChange(event: Event) {
        const file = (event.target as HTMLInputElement).files?.[0] ?? null;
        if (createImagePreview) URL.revokeObjectURL(createImagePreview);
        createImagePreview = file ? URL.createObjectURL(file) : null;
    }

    // -- Редактирование позиции ----------------------------------------------------
    let editingItem = $state<CatalogItemListItem | null>(null);
    let editItemCategoryId = $state<number | ''>('');
    let editItemActive = $state(true);
    let editImagePreview = $state<string | null>(null);
    let editRemoveImage = $state(false);

    function startEditItem(item: CatalogItemListItem) {
        editingItem = item;
        editItemCategoryId = item.category?.id ?? '';
        editItemActive = item.active;
        editImagePreview = null;
        editRemoveImage = false;
    }

    function onEditImageChange(event: Event) {
        const file = (event.target as HTMLInputElement).files?.[0] ?? null;
        if (editImagePreview) URL.revokeObjectURL(editImagePreview);
        editImagePreview = file ? URL.createObjectURL(file) : null;
        if (file) editRemoveImage = false;
    }

    function toggleActive(item: CatalogItemListItem) {
        router.put(
            updateItem.url(item),
            { name: item.name, category_id: item.category?.id ?? null, description: item.description, unit: item.unit, price: item.price, active: !item.active },
            { preserveScroll: true },
        );
    }

    async function removeItem(item: CatalogItemListItem) {
        const ok = await confirmDialog({
            title: `Удалить позицию «${item.name}»?`,
            description: 'Позицию из документов удалить нельзя — отключите её.',
            variant: 'danger',
            confirmText: 'Удалить',
        });
        if (!ok) return;
        router.delete(destroyItem.url(item), { preserveScroll: true });
    }
</script>

<AppHead title="Номенклатура" />

<h1 class="sr-only">Номенклатура</h1>

<div class="flex flex-col space-y-6 p-4">
    <Heading variant="small" title="Номенклатура" description="Справочник позиций для повторного использования в КП. Изменения не меняют уже сохранённые документы." />

    {#if canManage}
        <div class="flex gap-2">
            <Button variant="outline" onclick={() => (categoriesDialogOpen = true)} data-test="manage-categories">
                Категории
            </Button>
            <Button onclick={openCreateItem} data-test="create-item-open">Новая позиция</Button>
        </div>
    {/if}

    <Form {...catalogIndex.form()} class="flex max-w-3xl flex-wrap items-center gap-2" options={{ preserveScroll: true }}>
        {#snippet children({ processing })}
            {#each selectedCategoryIds as categoryId}
                <input type="hidden" name="category_ids[]" value={categoryId} />
            {/each}
            <input type="hidden" name="active" value={filters.active ?? ''} />
            <input type="hidden" name="sort" value={sort} />
            <input type="hidden" name="sort_dir" value={sortDir} />
            <Input name="search" value={filters.search ?? ''} placeholder="Поиск по названию" class="min-w-48 flex-1" />
            <MultiSelect
                options={categoryOptions}
                bind:values={selectedCategoryIds}
                onchange={applyCategories}
                placeholder="Все категории"
                searchPlaceholder="Поиск категории"
                class="w-64"
                data-test="filter-categories"
            />
            <Button type="submit" variant="outline" disabled={processing}>Найти</Button>
        {/snippet}
    </Form>

    <div class="overflow-x-auto rounded-lg border border-line">
        <table class="w-full text-sm" data-test="catalog-items-table">
            <thead>
            <tr class="border-b border-line text-left text-muted-foreground">
                <SortableTh field="name" label="Название" {sort} {sortDir} onsort={applySort} />
                <SortableTh field="category" label="Категория" {sort} {sortDir} onsort={applySort} />
                <th class="px-4 py-2 font-medium">Ед.</th>
                <SortableTh field="price" label="Цена" align="right" {sort} {sortDir} onsort={applySort} />
                <th class="px-4 py-2 font-medium">Статус</th>
                <th class="px-4 py-2 text-right font-medium">Действия</th>
            </tr>
            </thead>
            <tbody>
            {#each items.data as item (item.id)}
                <tr class="border-b border-line last:border-0">
                    <td class="px-4 py-2 font-medium">
                        <div class="flex items-center gap-3">
                            {#if itemImageUrl(item)}
                                <img src={itemImageUrl(item)} alt="" class="h-10 w-10 shrink-0 rounded border border-line object-cover" loading="lazy" />
                            {/if}
                            <div>
                                {item.name}
                                {#if item.source_url}
                                    <a href={item.source_url} target="_blank" rel="noopener noreferrer" class="ml-1 text-xs text-primary underline">источник</a>
                                {/if}
                                {#if item.properties.length > 0}
                                    <div class="text-xs font-normal text-muted-foreground" title={item.properties.map((p) => `${p.name}: ${p.value}`).join('\n')}>
                                        {item.properties.map((p) => `${p.name}: ${p.value}`).join(' · ')}
                                    </div>
                                {/if}
                            </div>
                        </div>
                    </td>
                    <td class="px-4 py-2 text-muted-foreground">{item.category?.name ?? '—'}</td>
                    <td class="px-4 py-2 text-muted-foreground">{item.unit ?? '—'}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{formatMoney(item.price)}</td>
                    <td class="px-4 py-2">
                        <Badge variant={item.active ? 'default' : 'secondary'}>{item.active ? 'Активна' : 'Отключена'}</Badge>
                    </td>
                    <td class="px-4 py-2 text-right">
                        {#if canManage}
                            <div class="flex justify-end gap-2">
                                <Button size="sm" variant="outline" onclick={() => startEditItem(item)}>Редактировать</Button>
                                <Button size="sm" variant="outline" onclick={() => toggleActive(item)}>
                                    {item.active ? 'Отключить' : 'Включить'}
                                </Button>
                                <Button size="sm" variant="ghost" onclick={() => removeItem(item)}>Удалить</Button>
                            </div>
                        {/if}
                    </td>
                </tr>
            {:else}
                <tr><td colspan="6" class="px-4 py-8 text-center text-muted-foreground">Позиций пока нет</td></tr>
            {/each}
            </tbody>
        </table>
    </div>

    {#if items.links.length > 3}
        <Pagination links={items.links} />
    {/if}
</div>

<CategoriesDialog bind:open={categoriesDialogOpen} {categories} />

<FormDialog
    bind:open={createItemOpen}
    title="Новая позиция"
    action={storeItem.form()}
    submitText="Создать"
    submitTest="create-item"
    resetOnSuccess
>
    {#snippet children({ errors })}
        <div class="grid gap-2">
            <Label for="item-name">Название</Label>
            <Input id="item-name" name="name" maxlength={500} data-test="item-name" />
            <InputError message={errors.name} />
        </div>
        <div class="grid gap-2">
            <Label for="item-category">Категория</Label>
            <select
                id="item-category"
                name="category_id"
                bind:value={createItemCategoryId}
                class="rounded-md border border-line bg-background px-3 py-2 text-sm"
            >
                <option value="">Без категории</option>
                {#each categories as category (category.id)}
                    <option value={category.id}>{category.name}</option>
                {/each}
            </select>
            <InputError message={errors.category_id} />
        </div>
        <div class="grid grid-cols-2 gap-4">
            <div class="grid gap-2">
                <Label for="item-unit">Единица</Label>
                <Input id="item-unit" name="unit" value="шт" maxlength={50} />
                <InputError message={errors.unit} />
            </div>
            <div class="grid gap-2">
                <Label for="item-price">Цена, ₽</Label>
                <Input id="item-price" name="price" value="0.00" inputmode="decimal" data-test="item-price" />
                <InputError message={errors.price} />
            </div>
        </div>
        <div class="grid gap-2">
            <Label for="item-image">Картинка</Label>
            <div class="flex items-center gap-2">
                {#if createImagePreview}
                    <img src={createImagePreview} alt="Предпросмотр картинки" class="h-9 w-9 shrink-0 rounded border border-line object-cover" />
                {/if}
                <input
                    id="item-image"
                    type="file"
                    name="image"
                    accept="image/jpeg,image/png,image/webp"
                    onchange={onCreateImageChange}
                    class="text-xs text-muted-foreground file:mr-2 file:rounded-md file:border file:border-line file:bg-background file:px-2 file:py-1.5 file:text-sm file:text-foreground"
                    data-test="item-image"
                />
            </div>
            {#if errors.image}
                <InputError message={errors.image} />
            {:else}
                <p class="text-xs text-muted-foreground">JPEG, PNG или WebP, до 5 МБ.</p>
            {/if}
        </div>
    {/snippet}
</FormDialog>

<FormDialog
    open={editingItem !== null}
    title="Редактировать позицию"
    action={editingItem ? updateItem.form(editingItem) : { action: '#', method: 'post' }}
    submitTest="save-item"
    onSuccess={() => (editingItem = null)}
>
    {#snippet children({ errors })}
        {#if editingItem}
            {@const item = editingItem}
            <div class="grid gap-2">
                <Label for="edit-item-name">Название</Label>
                <Input id="edit-item-name" name="name" value={item.name} maxlength={500} data-test="edit-item-name" />
                <InputError message={errors.name} />
            </div>
            <div class="grid gap-2">
                <Label for="edit-item-category">Категория</Label>
                <select
                    id="edit-item-category"
                    name="category_id"
                    bind:value={editItemCategoryId}
                    class="rounded-md border border-line bg-background px-3 py-2 text-sm"
                >
                    <option value="">Без категории</option>
                    {#each categories as category (category.id)}
                        <option value={category.id}>{category.name}</option>
                    {/each}
                </select>
                <InputError message={errors.category_id} />
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div class="grid gap-2">
                    <Label for="edit-item-unit">Единица</Label>
                    <Input id="edit-item-unit" name="unit" value={item.unit ?? ''} maxlength={50} />
                    <InputError message={errors.unit} />
                </div>
                <div class="grid gap-2">
                    <Label for="edit-item-price">Цена, ₽</Label>
                    <Input id="edit-item-price" name="price" value={item.price} inputmode="decimal" data-test="edit-item-price" />
                    <InputError message={errors.price} />
                </div>
            </div>
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="active" value="0" />
                <input type="checkbox" name="active" value="1" bind:checked={editItemActive} data-test="edit-item-active" />
                Активна
            </label>
            <div class="grid gap-2">
                <Label for="edit-item-image">Картинка</Label>
                <div class="flex items-center gap-2">
                    {#if editImagePreview}
                        <img src={editImagePreview} alt="Предпросмотр картинки" class="h-9 w-9 shrink-0 rounded border border-line object-cover" />
                    {:else if !editRemoveImage && itemImageUrl(item)}
                        <img src={itemImageUrl(item)} alt="" class="h-9 w-9 shrink-0 rounded border border-line object-cover" />
                    {/if}
                    <input
                        id="edit-item-image"
                        type="file"
                        name="image"
                        accept="image/jpeg,image/png,image/webp"
                        onchange={onEditImageChange}
                        class="text-xs text-muted-foreground file:mr-2 file:rounded-md file:border file:border-line file:bg-background file:px-2 file:py-1.5 file:text-sm file:text-foreground"
                        data-test="edit-item-image"
                    />
                </div>
                {#if item.image}
                    <label class="flex items-center gap-1.5 text-xs text-muted-foreground">
                        <input type="checkbox" name="remove_image" value="1" bind:checked={editRemoveImage} disabled={Boolean(editImagePreview)} data-test="edit-item-remove-image" />
                        Удалить картинку
                    </label>
                {/if}
                {#if errors.image}
                    <InputError message={errors.image} />
                {/if}
            </div>
        {/if}
    {/snippet}
</FormDialog>
