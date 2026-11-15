<script lang="ts">
    import type { Snippet } from 'svelte';
    import { Form } from '@inertiajs/svelte';
    import { Button } from '@/shared/ui/button';
    import {
        Dialog,
        DialogContent,
        DialogDescription,
        DialogFooter,
        DialogTitle,
    } from '@/shared/ui/dialog';
    import { Spinner } from '@/shared/ui/spinner';

    /**
     * Единый паттерн формы в модальном окне (этап 5): Dialog + Wayfinder-форма
     * (action из `*.form()`) + заголовок/описание + футер Submit/Отмена.
     * Успешная отправка закрывает окно; ошибки валидации и processing
     * прокидываются в children-сниппет. Поля — named-инпуты внутри Form.
     */
    type FormAction = {
        action: string;
        method: 'get' | 'post' | 'put' | 'patch' | 'delete';
    };

    // Сниппет полей: проп назван fields, т.к. в разметке декларируется
    // snippet children для Form — он перекрыл бы проп с тем же имененем.
    let {
        open = $bindable(false),
        title,
        description,
        action,
        submitText = 'Сохранить',
        submitTest,
        resetOnSuccess = false,
        onSuccess,
        children: fields,
    }: {
        open?: boolean;
        title: string;
        description?: string;
        action: FormAction;
        submitText?: string;
        submitTest?: string;
        resetOnSuccess?: boolean;
        onSuccess?: () => void;
        children: Snippet<[{ errors: Record<string, string>; processing: boolean }]>;
    } = $props();
</script>

<Dialog bind:open>
    <DialogContent>
        <Form
            {...action}
            {resetOnSuccess}
            options={{ preserveScroll: true }}
            onSuccess={() => {
                open = false;
                onSuccess?.();
            }}
        >
            {#snippet children(slotProps)}
                {@const { errors = {}, processing = false } = slotProps ?? {}}
                <DialogTitle>{title}</DialogTitle>
                {#if description}
                    <DialogDescription>{description}</DialogDescription>
                {/if}
                <div class="mt-4 grid gap-4">
                    {@render fields?.({ errors, processing })}
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" onclick={() => (open = false)}>
                        Отмена
                    </Button>
                    <Button type="submit" disabled={processing} data-test={submitTest}>
                        {#if processing}<Spinner />{/if}
                        {submitText}
                    </Button>
                </DialogFooter>
            {/snippet}
        </Form>
    </DialogContent>
</Dialog>
