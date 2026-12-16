<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import LucideIcons from '../../../LucideIcons.vue';
import { attachCustomVideoControls } from '../../../../bleep/posts/media/video/controls/index.js';
import { bindPlaybackPolicy } from '../../../../bleep/posts/media/video/autoplay.js';
import { bindPersistence, saveVideoPosition } from '../../../../bleep/posts/media/video/persistence.js';
import '../../../../bleep/posts/media/visibility.js';

const props = defineProps({
	src: { type: String, required: true },
	type: { type: String, default: 'video/mp4' },
	// Fill an aspect-ratio tile so mixed media rows line up.
	fill: { type: Boolean, default: false },
});

const videoRef = ref(null);
const isPlaying = ref(false);
const wrapperRef = ref(null);
const inView = ref(false);
const customControlsReady = ref(false);
const downloadsEnabled = ref(document.body?.dataset?.mediaDownloads === '1');

const decodeName = (value) => {
	try {
		return decodeURIComponent(value);
	} catch {
		return value;
	}
};

const fileName = computed(() => {
	if (!props.src) return 'video';
	const clean = props.src.split('?')[0];
	const parts = clean.split('/');
	return decodeName(parts[parts.length - 1] || 'video');
});

const onPreferenceUpdated = (event) => {
	if (event.detail?.key !== 'media_downloads') return;

	const value = event.detail.value;
	downloadsEnabled.value = typeof value === 'boolean'
		? value
		: (value === '1' || value === '0' ? value === '1' : document.body.dataset.mediaDownloads === '1');
};

// Chat history can hold dozens of clips. Loading metadata for all of them at
// once competes with the upload in flight, so the preload flips on only while
// the clip is on screen.
let visibility = null;

onMounted(() => {
	window.addEventListener('preference:updated', onPreferenceUpdated);

	// Reuse the app-wide player chrome instead of building a second control
	// system for chat. The controls mount after Vue has painted the video.
	nextTick(() => {
		const video = videoRef.value;
		if (!video) return;

		try {
			attachCustomVideoControls(video);
			window.bleepMediaPolicy?.attachPlayerControls(video);

			if (video.dataset.playerBound !== '1') {
				video.dataset.playerBound = '1';
				bindPlaybackPolicy(video);
				bindPersistence(video);
			}

			customControlsReady.value = video.dataset.customControls === '1';
		} catch (error) {
			console.error('[chat-video] custom controls failed', error);
		}
	});

	const el = wrapperRef.value;

	if (!el || typeof IntersectionObserver === 'undefined') {
		inView.value = true;
		return;
	}

	visibility = new IntersectionObserver((entries) => {
		entries.forEach((entry) => {
			if (!entry.isIntersecting) return;

			inView.value = true;
			visibility?.disconnect();
			visibility = null;
		});
	}, { rootMargin: '0px', threshold: 0.15 });

	visibility.observe(el);
});

const openMediaModal = async () => {
	const v = videoRef.value;
	if (v) v.pause();

	// Click the hidden data-media-index element to trigger media modal
	const mediaIndexEl = wrapperRef.value?.querySelector('[data-media-index]');
	if (mediaIndexEl) {
		mediaIndexEl.click();
	}
};

const togglePlayback = () => {
	const v = videoRef.value;
	if (!v) return;

	if (v.paused) {
		v.play().catch(() => {});
	} else {
		v.pause();
	}
};

// 1st click → play inline, 2nd click (while playing) → open modal. Once the
// custom bar is attached it owns playback and gestures, so the wrapper stays
// out of the way.
const handleVideoClick = () => {
	if (customControlsReady.value) return;

	const v = videoRef.value;
	if (!v) return;

	if (!isPlaying.value) {
		v.play().catch(() => {});
	} else {
		openMediaModal();
	}
};

const onPlay = () => { isPlaying.value = true; };
const onPause = () => { isPlaying.value = false; };
const onEnded = () => { isPlaying.value = false; };

onUnmounted(() => {
	const video = videoRef.value;

	if (video) saveVideoPosition(video);
	video?.pause();
	video?.parentElement?.querySelector('[data-video-controls]')?.remove();
	visibility?.disconnect();
	visibility = null;
	window.removeEventListener('preference:updated', onPreferenceUpdated);
});
</script>

<template>
	<div ref="wrapperRef" data-bleep-media class="w-full max-w-[12rem] sm:w-[28rem] sm:max-w-[28rem]">
		<!-- Hidden element for media modal to pick up -->
		<div
			class="hidden"
			data-media-index="0"
			data-media-type="video"
			:data-media-src="src"
			:data-media-mime="type"
		></div>

		<!-- Visible video player -->
		<div
			class="relative w-full cursor-pointer overflow-hidden rounded-xl"
			@click="handleVideoClick"
		>
			<video
				ref="videoRef"
				class="block rounded-xl"
				:class="fill ? 'h-full w-full object-cover' : 'max-h-80 w-full object-contain'"
				:src="src"
				:preload="inView ? 'metadata' : 'none'"
				playsinline
				@play="onPlay"
				@pause="onPause"
				@ended="onEnded"
			/>

			<!-- Download fallback (the custom bar has its own download control) -->
			<a
				v-if="downloadsEnabled && !customControlsReady"
				:href="src"
				:download="fileName"
				data-media-download
				class="absolute left-2 top-2 z-10 flex h-8 w-8 items-center justify-center rounded-full bg-black/50 text-white transition-colors hover:bg-black/70"
				title="Download video"
				aria-label="Download video"
				@click.stop
			>
				<LucideIcons name="download" class="h-4 w-4" />
			</a>

			<!-- Play overlay (paused, before the custom bar takes over). Once the
			     custom controls are attached they own playback and gestures, so
			     leaving this full-surface button in place would swallow taps and
			     double-taps meant for the player. -->
			<Transition name="overlay-fade">
				<button
					v-if="!isPlaying && !customControlsReady"
					type="button"
					class="absolute inset-0 flex items-center justify-center transition-colors"
					aria-label="Play video"
					@click.stop="togglePlayback"
				>
					<span class="flex h-14 w-14 items-center justify-center rounded-full bg-black/35 shadow-xl backdrop-blur-sm">
						<LucideIcons name="play" class="h-5 w-5 text-white ml-0.5" />
					</span>
				</button>
			</Transition>

			<!-- Expand hint (opens the fullscreen media viewer) -->
			<Transition name="overlay-fade">
				<button
					v-if="isPlaying"
					type="button"
					class="absolute bottom-12 right-2 z-10 flex items-center justify-center rounded-full bg-black/40 p-1 text-white"
					title="Open fullscreen"
					aria-label="Open fullscreen"
					@click.stop="openMediaModal"
				>
					<LucideIcons name="expand" class="h-3 w-3" />
				</button>
			</Transition>
		</div>
	</div>
</template>

<style scoped>
.overlay-fade-enter-active,
.overlay-fade-leave-active {
	transition: opacity 0.15s ease;
}
.overlay-fade-enter-from,
.overlay-fade-leave-to {
	opacity: 0;
}
</style>
