<script setup>
defineProps({
	src: { type: String, required: true },
	alt: { type: String, default: 'Image' },
	// Fill the parent tile (used by uniform preview cells) instead of sizing to
	// the picture's natural aspect ratio.
	fill: { type: Boolean, default: false },
	// Grouped images share the sheet's gallery container so the full-screen
	// viewer can swipe through every image in the message.
	grouped: { type: Boolean, default: false },
	index: { type: Number, default: 0 },
});
</script>

<template>
	<div
		:data-bleep-media="grouped ? undefined : ''"
		:class="fill ? 'flex h-full w-full items-center justify-center' : 'flex max-w-[14rem] sm:max-w-60 items-center justify-center'"
	>
		<div
			class="cursor-pointer overflow-hidden rounded-xl"
			:class="fill ? 'h-full w-full' : 'max-w-full'"
			:data-media-index="index"
			data-media-type="image"
			:data-media-src="src"
			:data-media-alt="alt"
		>
			<img
				:src="src"
				:alt="alt"
				:class="fill ? 'h-full w-full object-cover' : 'max-h-80 w-auto max-w-60 object-contain'"
				class="block rounded-xl hover:opacity-90 transition-opacity select-none"
				loading="lazy"
			/>
		</div>
	</div>
</template>
