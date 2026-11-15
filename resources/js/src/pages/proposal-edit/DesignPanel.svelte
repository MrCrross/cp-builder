<script lang="ts">
    import { toast } from 'svelte-sonner';
    import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/shared/ui/collapsible';
    import { Button } from '@/shared/ui/button';
    import { Label } from '@/shared/ui/label';
    import designRoutes from '@/routes/proposals/design';
    import { cn } from '@/shared/lib/utils';
    import {
        parseProposalDesign,
        type ProposalDesign,
        type ProposalDesignBackgroundMode,
        type ProposalDesignColors,
        type ProposalDesignFont,
        type ProposalDesignLogoAlign,
    } from '@/shared/api';
    import ChevronDown from '@lucide/svelte/icons/chevron-down';
    import ImagePlus from '@lucide/svelte/icons/image-plus';
    import Trash2 from '@lucide/svelte/icons/trash-2';
    import RotateCcw from '@lucide/svelte/icons/rotate-ccw';

    /**
     * Панель «Оформление документа» (этап 6): цвета шапки/подвала/тела/текста/
     * заголовков, шрифт, фоновое изображение с режимом отображения и
     * выравнивание логотипа. Значения попадают в payload сохранения черновика
     * (bind:design), загрузка/удаление фона — отдельными POST/DELETE, которые
     * сервер мержит в design черновика.
     */
    let {
        proposalId,
        branchId,
        designImageUrl,
        canEdit = true,
        design = $bindable(),
    }: {
        proposalId: number;
        branchId: number | null;
        designImageUrl: string | null;
        canEdit?: boolean;
        design: ProposalDesign;
    } = $props();

    let open = $state(false);
    let uploading = $state(false);

    const colorFields: { key: keyof ProposalDesignColors; label: string; fallback: string }[] = [
        { key: 'header_bg', label: 'Фон шапки', fallback: '#FFFFFF' },
        { key: 'footer_bg', label: 'Фон подвала', fallback: '#FFFFFF' },
        { key: 'body_bg', label: 'Фон документа', fallback: '#FCFCFA' },
        { key: 'text', label: 'Основной текст', fallback: '#202621' },
        { key: 'heading', label: 'Заголовки', fallback: '#202621' },
    ];

    const fonts: { value: ProposalDesignFont; label: string }[] = [
        { value: 'system', label: 'Системный' },
        { value: 'onest', label: 'Onest' },
        { value: 'serif', label: 'С засечками' },
    ];

    const modes: { value: ProposalDesignBackgroundMode; label: string }[] = [
        { value: 'cover', label: 'Растянуть на весь лист' },
        { value: 'repeat', label: 'Замостить' },
        { value: 'center', label: 'По центру без растяжения' },
    ];

    const aligns: { value: ProposalDesignLogoAlign; label: string }[] = [
        { value: 'left', label: 'Слева' },
        { value: 'center', label: 'По центру' },
        { value: 'right', label: 'Справа' },
    ];

    const selectClass = 'rounded-md border border-line bg-background px-3 py-2 text-sm';

    // Кэш-баст превью: путь меняется при каждой загрузке нового файла.
    const backgroundPreview = $derived(
        design.background_image.path !== null && designImageUrl !== null
            ? `${designImageUrl}?m=${encodeURIComponent(design.background_image.path)}`
            : null,
    );

    function setColor(key: keyof ProposalDesignColors, value: string) {
        design = { ...design, colors: { ...design.colors, [key]: value } };
    }

    function resetColor(key: keyof ProposalDesignColors) {
        design = { ...design, colors: { ...design.colors, [key]: null } };
    }

    // Фон грузим/удаляем через fetch, а не Inertia-визит: redirect обратно
    // перечитал бы пропсы и сбросил бы несохранённую форму редактора.
    // Ответ сервера подмешиваем в локальное состояние design.
    function xsrfToken(): string {
        const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);
        return match ? decodeURIComponent(match[1]) : '';
    }

    async function requestBackground(
        method: 'POST' | 'DELETE',
        url: string,
        body?: FormData,
    ): Promise<void> {
        uploading = true;
        try {
            const response = await fetch(url, {
                method,
                credentials: 'same-origin',
                headers: {
                    'X-XSRF-TOKEN': xsrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body,
            });
            if (!response.ok) {
                throw new Error(await response.text());
            }
            const data = (await response.json()) as { design: unknown };
            // Мержим только фон: цвета/шрифт/выравнивание в ответе сервера —
            // это сохранённое состояние, а у пользователя в панели могут быть
            // ещё не сохранённые правки, их затирать нельзя.
            const server = parseProposalDesign(data.design);
            design = { ...design, background_image: server.background_image };
            toast.success(
                method === 'POST' ? 'Фоновое изображение обновлено' : 'Фоновое изображение удалено',
            );
        } catch {
            toast.error(
                method === 'POST'
                    ? 'Не удалось загрузить фоновое изображение. Проверьте формат и размер (до 2 МБ).'
                    : 'Не удалось удалить фоновое изображение.',
            );
        } finally {
            uploading = false;
        }
    }

    function onBackgroundFile(event: Event) {
        const input = event.currentTarget as HTMLInputElement;
        const file = input.files?.[0];
        input.value = '';
        if (!file) return;
        const formData = new FormData();
        formData.append('background', file);
        if (branchId !== null) {
            formData.append('branch_id', String(branchId));
        }
        void requestBackground('POST', designRoutes.background.store.url(proposalId), formData);
    }

    function removeBackground() {
        const url = designRoutes.background.destroy.url(
            proposalId,
            branchId !== null ? { query: { branch_id: branchId } } : undefined,
        );
        void requestBackground('DELETE', url);
    }
</script>

<Collapsible bind:open>
    <div class="rounded-lg border border-line bg-card" data-test="design-panel">
        <div class="flex flex-wrap items-center gap-2 p-4">
            <div>
                <h2 class="text-sm font-medium leading-tight">Оформление документа</h2>
                <p class="text-xs text-muted-foreground">Цвета, шрифт, фон и логотип публичного документа.</p>
            </div>
            <div class="ml-auto">
                <CollapsibleTrigger
                    aria-label={open ? 'Свернуть оформление' : 'Развернуть оформление'}
                    title={open ? 'Свернуть' : 'Развернуть'}
                    data-test="design-toggle"
                >
                    <ChevronDown class={cn('size-4 text-muted-foreground transition-transform', open && 'rotate-180')} />
                </CollapsibleTrigger>
            </div>
        </div>
        <CollapsibleContent class="px-4 pb-4">
            <div class="space-y-5">
                <div class="grid gap-3 sm:grid-cols-2">
                    {#each colorFields as field (field.key)}
                        <div class="grid gap-1.5" data-test="design-color-{field.key}">
                            <Label>{field.label}</Label>
                            <div class="flex items-center gap-2">
                                <input
                                    type="color"
                                    class="size-9 shrink-0 cursor-pointer rounded-md border border-line bg-background p-1"
                                    value={design.colors[field.key] ?? field.fallback}
                                    disabled={!canEdit}
                                    aria-label="{field.label}: выбрать цвет"
                                    oninput={(event) => setColor(field.key, (event.currentTarget as HTMLInputElement).value)}
                                />
                                <input
                                    type="text"
                                    class="w-full min-w-0 rounded-md border border-line bg-background px-3 py-2 font-mono text-sm"
                                    value={design.colors[field.key] ?? ''}
                                    placeholder="По умолчанию"
                                    maxlength="7"
                                    disabled={!canEdit}
                                    aria-label="{field.label}: hex-код"
                                    oninput={(event) => {
                                        const value = (event.currentTarget as HTMLInputElement).value;
                                        if (/^#[0-9A-Fa-f]{6}$/.test(value)) {
                                            setColor(field.key, value.toUpperCase());
                                        }
                                    }}
                                />
                                {#if design.colors[field.key] !== null}
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        class="size-9 shrink-0"
                                        title="Сбросить на тему по умолчанию"
                                        aria-label="Сбросить {field.label}"
                                        disabled={!canEdit}
                                        onclick={() => resetColor(field.key)}
                                    >
                                        <RotateCcw class="size-3.5" />
                                    </Button>
                                {/if}
                            </div>
                        </div>
                    {/each}
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="grid gap-1.5">
                        <Label for="design-font">Шрифт</Label>
                        <select
                            id="design-font"
                            class={selectClass}
                            bind:value={design.font}
                            disabled={!canEdit}
                            data-test="design-font"
                        >
                            {#each fonts as font (font.value)}
                                <option value={font.value}>{font.label}</option>
                            {/each}
                        </select>
                    </div>
                    <div class="grid gap-1.5">
                        <Label>Логотип в шапке</Label>
                        <div class="flex rounded-md border border-line p-0.5" role="group" aria-label="Выравнивание логотипа">
                            {#each aligns as align (align.value)}
                                <button
                                    type="button"
                                    class={cn(
                                        'flex-1 rounded px-2 py-1.5 text-sm transition-colors',
                                        design.logo_align === align.value
                                            ? 'bg-primary text-primary-foreground'
                                            : 'text-muted-foreground hover:bg-muted',
                                    )}
                                    disabled={!canEdit}
                                    data-test="design-logo-{align.value}"
                                    onclick={() => (design = { ...design, logo_align: align.value })}
                                >
                                    {align.label}
                                </button>
                            {/each}
                        </div>
                    </div>
                </div>

                <div class="grid gap-1.5" data-test="design-background">
                    <Label>Фоновое изображение</Label>
                    {#if backgroundPreview !== null}
                        <img
                            src={backgroundPreview}
                            alt="Фоновое изображение документа"
                            class="max-h-32 rounded-md border border-line object-contain"
                            data-test="design-background-preview"
                        />
                    {/if}
                    <div class="flex flex-wrap items-center gap-2">
                        <input
                            id="design-background-file"
                            type="file"
                            accept="image/png,image/jpeg,image/webp"
                            class="hidden"
                            disabled={!canEdit}
                            onchange={onBackgroundFile}
                        />
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={!canEdit || uploading}
                            data-test="design-background-upload"
                            onclick={() => document.getElementById('design-background-file')?.click()}
                        >
                            <ImagePlus class="size-3.5" />
                            {uploading ? 'Загрузка…' : backgroundPreview !== null ? 'Заменить изображение' : 'Загрузить изображение'}
                        </Button>
                        {#if design.background_image.path !== null}
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                class="text-destructive hover:bg-destructive/10 hover:text-destructive"
                                disabled={!canEdit}
                                data-test="design-background-remove"
                                onclick={removeBackground}
                            >
                                <Trash2 class="size-3.5" />
                                Удалить
                            </Button>
                        {/if}
                    </div>
                    {#if design.background_image.path !== null}
                        <div class="grid gap-1.5 sm:max-w-xs">
                            <Label for="design-background-mode">Отображение фона</Label>
                            <select
                                id="design-background-mode"
                                class={selectClass}
                                bind:value={design.background_image.mode}
                                disabled={!canEdit}
                                data-test="design-background-mode"
                            >
                                {#each modes as mode (mode.value)}
                                    <option value={mode.value}>{mode.label}</option>
                                {/each}
                            </select>
                        </div>
                    {/if}
                    <p class="text-xs text-muted-foreground">
                        Фон применяется к публичному документу при выпуске. PNG, JPEG или WebP до 2 МБ.
                    </p>
                </div>
            </div>
        </CollapsibleContent>
    </div>
</Collapsible>
