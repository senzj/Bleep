<script setup>
import { computed, ref } from 'vue';
import AudioPlayer from '../media/Audio.vue';
import ImageViewer from '../media/Image.vue';
import VideoPlayer from '../media/Video.vue';
import VoiceMessage from '../media/VoiceMessage.vue';
import LucideIcons from '../../../LucideIcons.vue';

const props = defineProps({
	message: {
		type: Object,
		required: true,
	},
	// Voice notes stay in the coloured bubble; every other attachment is a
	// standalone card so it can use the full width of the message column.
	filter: {
		type: String,
		default: 'all',
	},
});

const allItems = computed(() => {
	if (Array.isArray(props.message.media_items) && props.message.media_items.length) {
		return props.message.media_items;
	}

	if (props.message.media_path || props.message.media_url) {
		return [{
			id: `legacy-${props.message.id}`,
			media_path: props.message.media_path,
			media_url: props.message.media_url,
			media_type: props.message.media_type,
			media_kind: props.message.media_kind,
			media_duration: props.message.media_duration,
		}];
	}

	return [];
});

const isVoiceItem = (item) => item?.media_kind === 'voice';

const normalizedItems = computed(() => {
	if (props.filter === 'voice') {
		return allItems.value.filter(isVoiceItem);
	}

	if (props.filter === 'nonVoice') {
		return allItems.value.filter((item) => !isVoiceItem(item));
	}

	return allItems.value;
});

const itemSrc = (item) => {
	if (!item) return '';

	if (!item.media_path) {
		return item.media_url || '';
	}

	const type = item.media_type || '';
	const isStreamType = type.startsWith('video/') || (type.startsWith('audio/') && item.media_kind !== 'voice');

	if (isStreamType) {
		return `/media/stream/${item.media_path}`;
	}

	return item.media_url || `/storage/${item.media_path}`;
};

const itemKey = (item) => item.id || item.media_path || itemSrc(item);
const itemType = (item) => item?.media_type || '';
const itemIsImage = (item) => itemType(item).startsWith('image/');
const itemIsVideo = (item) => itemType(item).startsWith('video/');
const itemIsAudio = (item) => itemType(item).startsWith('audio/');

// Up to four attachments read as a compact grid; anything larger becomes a
// stack with a "+N" tile that expands into the attachment sheet.
const GRID_LIMIT = 4;
const showStack = computed(() => normalizedItems.value.length > GRID_LIMIT);
const gridItems = computed(() => (showStack.value ? normalizedItems.value.slice(0, 3) : normalizedItems.value));
const overflowCount = computed(() => Math.max(0, normalizedItems.value.length - 3));

const sheetOpen = ref(false);
</script>

<template>
	<div v-if="normalizedItems.length === 1" class="w-full">
		<ImageViewer v-if="itemIsImage(normalizedItems[0])" :src="itemSrc(normalizedItems[0])" :alt="normalizedItems[0].media_type" />
		<VoiceMessage v-else-if="isVoiceItem(normalizedItems[0])" :src="itemSrc(normalizedItems[0])" :duration="normalizedItems[0].media_duration" />
		<VideoPlayer v-else-if="itemIsVideo(normalizedItems[0])" :src="itemSrc(normalizedItems[0])" :type="normalizedItems[0].media_type" />
		<AudioPlayer
			v-else-if="itemIsAudio(normalizedItems[0])"
			:src="itemSrc(normalizedItems[0])"
			:message-id="message.id"
			:media-key="normalizedItems[0].media_path"
		/>
		<a v-else :href="normalizedItems[0].media_url || itemSrc(normalizedItems[0])" target="_blank" rel="noopener" class="link link-primary text-sm">Open attachment</a>
	</div>

	<div v-else-if="normalizedItems.length > 1" class="grid w-full grid-cols-2 gap-1.5">
		<div
			v-for="item in gridItems"
			:key="itemKey(item)"
			class="relative aspect-square min-w-0 overflow-hidden rounded-xl bg-base-200"
		>
			<ImageViewer v-if="itemIsImage(item)" :src="itemSrc(item)" :alt="item.media_type" fill />
			<VoiceMessage v-else-if="isVoiceItem(item)" :src="itemSrc(item)" :duration="item.media_duration" />
			<VideoPlayer v-else-if="itemIsVideo(item)" :src="itemSrc(item)" :type="item.media_type" fill />
			<AudioPlayer
				v-else-if="itemIsAudio(item)"
				:src="itemSrc(item)"
				:message-id="`${message.id}-${itemKey(item)}`"
				:media-key="item.media_path"
			/>
			<a v-else :href="item.media_url || itemSrc(item)" target="_blank" rel="noopener" class="link link-primary text-sm">Open attachment</a>
		</div>

		<!-- Everything beyond the grid collapses into one tappable tile. -->
		<button
			v-if="showStack"
			type="button"
			class="relative aspect-square min-w-0 overflow-hidden rounded-xl bg-base-300 text-base-content"
			:aria-label="`Show all ${normalizedItems.length} attachments`"
			@click="sheetOpen = true"
		>
			<span class="grid h-full w-full place-items-center text-lg font-semibold">+{{ overflowCount }}</span>
		</button>
	</div>

	<Teleport to="body">
		<div
			v-if="sheetOpen"
			class="fixed inset-0 z-[70] flex flex-col bg-black/70 backdrop-blur-sm"
			role="dialog"
			aria-modal="true"
			aria-label="Attachments"
		>
			<header class="flex shrink-0 items-center justify-between px-4 py-3 text-white">
				<p class="text-sm font-semibold">{{ normalizedItems.length }} attachments</p>
				<button type="button" class="btn btn-ghost btn-sm btn-circle text-white" aria-label="Close" @click="sheetOpen = false">
					<LucideIcons name="x" class="h-5 w-5" />
				</button>
			</header>

			<div class="min-h-0 flex-1 overflow-y-auto px-3 pb-6">
				<div class="mx-auto grid max-w-3xl grid-cols-2 gap-2 sm:grid-cols-3">
					<div
						v-for="item in normalizedItems"
						:key="itemKey(item)"
						class="aspect-square min-w-0 overflow-hidden rounded-xl bg-base-200"
					>
						<ImageViewer v-if="itemIsImage(item)" :src="itemSrc(item)" :alt="item.media_type" fill />
						<VoiceMessage v-else-if="isVoiceItem(item)" :src="itemSrc(item)" :duration="item.media_duration" />
						<VideoPlayer v-else-if="itemIsVideo(item)" :src="itemSrc(item)" :type="item.media_type" fill />
						<AudioPlayer
							v-else-if="itemIsAudio(item)"
							:src="itemSrc(item)"
							:message-id="`sheet-${message.id}-${itemKey(item)}`"
							:media-key="item.media_path"
						/>
						<a v-else :href="item.media_url || itemSrc(item)" target="_blank" rel="noopener" class="link link-primary text-sm">Open attachment</a>
					</div>
				</div>
			</div>
		</div>
	</Teleport>
</template>
