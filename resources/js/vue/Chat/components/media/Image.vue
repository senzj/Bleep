<script setup>
defineProps({
	src: { type: String, required: true },
	alt: { type: String, default: 'Image' },
	// Fill the parent tile (used by the uniform chat grids) instead of sizing
	// to the picture's natural aspect ratio.
	fill: { type: Boolean, default: false },
});
</script>

<template>
	<div data-bleep-media class="h-full w-full">
		<div
			class="h-full w-full cursor-pointer overflow-hidden rounded-xl"
			data-media-index="0"
			data-media-type="image"
			:data-media-src="src"
			:data-media-alt="alt"
		>
			<img
				:src="src"
				:alt="alt"
				:class="fill ? 'h-full w-full object-cover' : 'max-h-[70vh] w-full object-cover'"
				class="rounded-xl hover:opacity-90 transition-opacity select-none"
				loading="lazy"
			/>
		</div>
	</div>
</template>
