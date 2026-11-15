<script lang="ts">
    import { Form, router } from '@inertiajs/svelte';
    import { destroy as destroyCategory, store as storeCategory, update as updateCategory } from '@/routes/catalog/categories';
    import { Button } from '@/shared/ui/button';
    import { confirmDialog } from '@/shared/ui/confirm-dialog';
    import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/shared/ui/dialog';
    import { Input } from '@/shared/ui/input';
    import InputError from '@/shared/ui/InputError.svelte';
    import { Label } from '@/shared/ui/label';
    import type { CatalogCategoryListItem } from '@/shared/api';

    /**
     * Управление категориями справочника: добавление, переименование
     * и удаление (категорию с позициями удалить нельзя). Все мутации
     * идут с preserveState — диалог остаётся открытым, список категорий
     * обновляется пропсами.
     */
    let {
        open = $bindable(false),
        categories,
    }: {
        open?: boolean;
        categories: CatalogCategoryListItem[];
    } = $props();

    async function removeCategory(category: CatalogCategoryListItem) {
        const ok = await confirmDialog({
            title: `Удалить категорию «${category.name}»?`,
            description: 'Категорию с позициями удалить нельзя.',
            variant: 'danger',
            confirmText: 'Удалить',
        });
        if (!ok) return;
        router.delete(destroyCategory.url(category), { preserveScroll: true, preserveState: true });
    }
</script>

<Dialog bind:open>
    <DialogContent class="max-w-xl">
        <DialogTitle>Категории</DialogTitle>
        <DialogDescription>
            Переименование, удаление и добавление категорий справочника.
        </DialogDescription>

        <div class="mt-4 grid gap-4">
            <Form {...storeCategory.form()} resetOnSuccess options={{ preserveScroll: true, preserveState: true }}>
                {#snippet children(slotProps)}
                    {@const { errors = {}, processing = false } = slotProps ?? {}}
                    <div class="flex items-end gap-2">
                        <div class="grid flex-1 gap-2">
                            <Label for="category-name">Новая категория</Label>
                            <Input id="category-name" name="name" maxlength={255} data-test="category-name" />
                            <InputError message={errors.name} />
                        </div>
                        <Button type="submit" disabled={processing} data-test="create-category">
                            Добавить
                        </Button>
                    </div>
                {/snippet}
            </Form>

            {#if categories.length > 0}
                <ul class="grid gap-2">
                    {#each categories as category (category.id)}
                        <li>
                            <Form
                                {...updateCategory.form(category)}
                                resetOnSuccess
                                options={{ preserveScroll: true, preserveState: true }}
                            >
                                {#snippet children(slotProps)}
                                    {@const { errors = {}, processing = false } = slotProps ?? {}}
                                    <div class="flex items-start gap-2">
                                        <div class="grid flex-1 gap-1">
                                            <Input
                                                name="name"
                                                value={category.name}
                                                maxlength={255}
                                                aria-label={`Категория ${category.name}`}
                                            />
                                            <InputError message={errors.name} />
                                        </div>
                                        <Button
                                            type="submit"
                                            variant="outline"
                                            size="sm"
                                            disabled={processing}
                                            data-test={`rename-category-${category.id}`}
                                        >
                                            Сохранить
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onclick={() => removeCategory(category)}
                                            data-test={`delete-category-${category.id}`}
                                        >
                                            Удалить
                                        </Button>
                                    </div>
                                {/snippet}
                            </Form>
                        </li>
                    {/each}
                </ul>
            {:else}
                <p class="text-sm text-muted-foreground">Категорий пока нет.</p>
            {/if}
        </div>
    </DialogContent>
</Dialog>
