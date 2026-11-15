<script lang="ts">
    import PreviewFrame from './PreviewFrame.svelte';

    /**
     * Встроенная панель предпросмотра документа в редакторе КП. Видна
     * только на широких экранах (xl и выше) — на узких предпросмотр
     * открывается через PreviewModal, чтобы не уводить форму вниз.
     */
    let {
        src,
        totals,
    }: {
        src: string;
        totals: string;
    } = $props();
</script>

<div class="hidden h-[520px] xl:sticky xl:top-4 xl:block xl:h-[calc(100vh-2rem)]" data-test="preview-panel">
    <PreviewFrame {src} {totals} />
</div>
