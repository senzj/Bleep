<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import LucideIcons from '../../../LucideIcons.vue';

const props = defineProps({
	src: { type: String, required: true },
	duration: { type: Number, default: 0 },
	unheard: { type: Boolean, default: false },
	messageId: { type: [Number, String], default: null },
});

const emit = defineEmits(['heard']);

const audioRef = ref(null);
const isPlaying = ref(false);
const isLoading = ref(false);
const resolvedDuration = ref(0);
const progress = ref(0);
const speakerFrame = ref(0);

// Two speaker states only: quiet and loud. The animation alternates between
// them so the icon reads as "talking" without an extra middle frame.
const speakerIcons = ['volume-1', 'volume-2'];
let speakerTimer = 0;
let heardSent = false;

// Use server-provided duration first; fall back to audio metadata
const displayDuration = computed(() => props.duration || resolvedDuration.value || 0);

const formatDuration = (s) => {
	if (!s || !isFinite(s)) return '0"';
	const m = Math.floor(s / 60);
	const sec = Math.round(s % 60);
	return m > 0 ? `${m}:${sec.toString().padStart(2, '0')}"` : `${sec}"`;
};

// A stable pseudo-waveform derived from the source URL. It never changes
// between renders, so the shape stays familiar without storing audio data.
const barCount = 32;
const waveformBars = computed(() => {
	let seed = 0;
	for (const char of props.src) seed = (seed * 31 + char.charCodeAt(0)) >>> 0;
	return Array.from({ length: barCount }, () => {
		seed = (seed * 1664525 + 1013904223) >>> 0;
		return 28 + (seed % 73);
	});
});

const prefersReducedMotion = () =>
	typeof window.matchMedia === 'function'
	&& window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// WebM seek trick — force browser to resolve real duration
const resolveWebmDuration = () => {
	const audio = audioRef.value;
	if (!audio) return;
	if (isFinite(audio.duration) && audio.duration > 0) {
		resolvedDuration.value = audio.duration;
		return;
	}
	const handler = () => {
		if (isFinite(audio.duration) && audio.duration > 0) {
			resolvedDuration.value = audio.duration;
			audio.removeEventListener('timeupdate', handler);
			audio.currentTime = 0;
		}
	};
	audio.addEventListener('timeupdate', handler);
	audio.currentTime = 1e10;
};

// For old messages without server duration, load metadata to discover it
onMounted(() => {
	if (props.duration > 0) return;
	const audio = audioRef.value;
	if (!audio) return;
	const onLoaded = () => {
		audio.removeEventListener('loadedmetadata', onLoaded);
		resolveWebmDuration();
	};
	audio.addEventListener('loadedmetadata', onLoaded);
	audio.preload = 'metadata';
	audio.load();
});

const startSpeaker = () => {
	if (prefersReducedMotion()) {
		speakerFrame.value = speakerIcons.length - 1;
		return;
	}

	window.clearInterval(speakerTimer);
	speakerTimer = window.setInterval(() => {
		speakerFrame.value = (speakerFrame.value + 1) % speakerIcons.length;
	}, 350);
};

const stopSpeaker = () => {
	window.clearInterval(speakerTimer);
	speakerTimer = 0;
	speakerFrame.value = 0;
};

const markHeard = () => {
	if (!props.unheard || heardSent) return;
	heardSent = true;
	emit('heard', props.messageId);
};

const togglePlay = async () => {
	const audio = audioRef.value;
	if (!audio) return;

	if (window.pauseAllAudio) window.pauseAllAudio();

	if (isPlaying.value) {
		audio.pause();
	} else {
		// A finished note replays from the start instead of resuming at the end.
		if (audio.ended || (isFinite(audio.duration) && audio.currentTime >= audio.duration - 0.05)) {
			audio.currentTime = 0;
			progress.value = 0;
		}

		isLoading.value = true;
		try { await audio.play(); } finally { isLoading.value = false; }
	}
};

const onPlay = () => {
	isPlaying.value = true;
	isLoading.value = false;
	startSpeaker();
	markHeard();
};

const onPause = () => {
	isPlaying.value = false;
	stopSpeaker();
};

const onEnded = () => {
	isPlaying.value = false;
	progress.value = 1;
	stopSpeaker();

	// Rewind immediately so the next tap always starts at the beginning, while
	// the full waveform stays lit for a moment as a "finished" cue.
	if (audioRef.value) audioRef.value.currentTime = 0;

	window.setTimeout(() => {
		if (!isPlaying.value) progress.value = 0;
	}, 250);
};

const onTimeUpdate = () => {
	const audio = audioRef.value;
	if (!audio) return;
	const currentTime = audio.currentTime || 0;
	// WebM recordings often report Infinity until the browser resolves the
	// real length. The server duration is authoritative there, so use it to
	// keep the played portion tracking playback instead of snapping to zero.
	const audioDuration = audio.duration;
	const duration = isFinite(audioDuration) && audioDuration > 0
		? audioDuration
		: displayDuration.value || 0;
	progress.value = duration > 0 ? Math.min(1, Math.max(0, currentTime / duration)) : 0;
};

const seekFromEvent = (event) => {
	const audio = audioRef.value;
	const track = event.currentTarget;
	if (!audio || !track) return;

	const rect = track.getBoundingClientRect();
	if (!rect.width) return;

	const ratio = Math.min(1, Math.max(0, (event.clientX - rect.left) / rect.width));
	const duration = isFinite(audio.duration) && audio.duration > 0
		? audio.duration
		: displayDuration.value || 0;
	if (duration <= 0) return;

	audio.currentTime = ratio * duration;
	progress.value = ratio;
};

const onDurationChange = () => {
	const d = audioRef.value?.duration;
	if (d && isFinite(d) && d > 0) {
		resolvedDuration.value = d;
	}
};

onUnmounted(() => {
	stopSpeaker();
	audioRef.value?.pause();
});
</script>

<template>
	<div
		class="flex w-64 max-w-full min-w-0 items-center gap-2 cursor-pointer select-none"
		@click="togglePlay"
	>
		<div class="flex size-5 shrink-0 items-center justify-center">
			<span v-if="isLoading" class="loading loading-spinner loading-sm text-current" />
			<LucideIcons v-else-if="isPlaying" :name="speakerIcons[speakerFrame]" :size="18" class="text-current" />
			<LucideIcons v-else name="mic" :size="18" class="text-current" />
		</div>

		<div
			class="voice-waveform flex h-6 min-w-0 flex-1 items-center justify-between overflow-hidden"
			role="slider"
			tabindex="0"
			:aria-valuemin="0"
			:aria-valuemax="100"
			:aria-valuenow="Math.round(progress * 100)"
			aria-label="Voice message progress"
			@click.stop="seekFromEvent"
		>
			<span
				v-for="(height, index) in waveformBars"
				:key="index"
				class="w-0.75 shrink-0 rounded-full transition-colors duration-150"
				:class="index < progress * waveformBars.length
					? 'is-played bg-current'
					: (unheard ? 'bg-red-600' : 'bg-base-content/25')"
				:style="{ height: `${height}%` }"
			></span>
		</div>

		<span class="shrink-0 text-sm font-semibold tabular-nums text-current">
			{{ formatDuration(displayDuration) }}
		</span>

		<span
			v-if="unheard"
			data-voice-unheard
			class="size-2.5 shrink-0 rounded-full bg-red-600"
			aria-label="Unheard voice message"
		></span>

		<audio ref="audioRef" :src="src" preload="none" class="hidden"
			@play="onPlay" @pause="onPause" @ended="onEnded"
			@timeupdate="onTimeUpdate" @durationchange="onDurationChange" />
	</div>
</template>
