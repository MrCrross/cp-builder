<script lang="ts">
	import { Select as SelectPrimitive } from 'bits-ui';
	import { cn } from '@/shared/lib/utils';
	import type { ComponentProps } from 'svelte';

	let {
		ref = $bindable(null),
		class: className,
		...restProps
	}: ComponentProps<typeof SelectPrimitive.Value> = $props();
</script>

<SelectPrimitive.Value
	bind:ref
	data-slot="select-value"
	class={cn('flex items-center gap-2', className)}
	{...restProps}
/>
