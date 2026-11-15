<script lang="ts">
    import { Button } from '@/shared/ui/button';
    import ExternalLink from '@lucide/svelte/icons/external-link';

    /**
     * Тело предпросмотра КП: шапка с суммой, iframe на авторизованный
     * маршрут preview (рендерит сохранённое состояние draft ?? версии) и
     * кнопка «Открыть КП» в новой вкладке. Используется встроенной панелью
     * (PreviewPanel) и модальным окном (PreviewModal) — перезагрузка после
     * сохранения через смену src, см. ProposalEditPage.
     */
    let {
        src,
        totals,
    }: {
        src: string;
        totals: string;
    } = $props();
</script>

<div class="flex h-full min-h-0 flex-col overflow-hidden rounded-lg border border-line bg-background" data-test="preview-frame">
    <div class="flex items-center justify-between gap-2 border-b border-line px-4 py-3">
        <span class="text-xs font-medium uppercase tracking-wider text-muted-foreground">Превью КП</span>
        <div class="flex items-center gap-1">
            <span class="text-sm font-semibold tabular-nums" data-test="preview-totals">{totals}</span>
            <Button variant="ghost" size="icon" class="size-8" href={src} target="_blank" aria-label="Открыть предпросмотр в новой вкладке" data-test="proposal-preview-expand">
                <ExternalLink class="size-4" />
            </Button>
        </div>
    </div>
    <iframe {src} title="Предпросмотр коммерческого предложения" class="min-h-0 w-full flex-1 bg-white"></iframe>
    <div class="border-t border-line p-3">
        <Button variant="outline" class="w-full" href={src} target="_blank" data-test="proposal-preview-open">
            <ExternalLink class="size-4" />
            Открыть КП
        </Button>
    </div>
</div>
