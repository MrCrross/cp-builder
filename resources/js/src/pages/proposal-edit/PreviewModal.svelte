<script lang="ts">
    import { Dialog, DialogContent, DialogTitle } from '@/shared/ui/dialog';
    import PreviewFrame from './PreviewFrame.svelte';

    /**
     * Модальное окно предпросмотра КП для узких экранов (до xl), где
     * встроенная панель скрыта: позволяет посмотреть документ без ухода
     * со страницы редактирования. «Открыть КП» внутри ведёт в новую вкладку.
     */
    let {
        open = $bindable(false),
        src,
        totals,
    }: {
        open?: boolean;
        src: string;
        totals: string;
    } = $props();
</script>

<Dialog bind:open>
    <DialogContent class="flex max-h-[90vh] max-w-4xl flex-col p-3">
        <div class="sr-only">
            <DialogTitle>Превью КП</DialogTitle>
        </div>
        <div class="min-h-0 flex-1" data-test="preview-modal">
            <PreviewFrame {src} {totals} />
        </div>
    </DialogContent>
</Dialog>
