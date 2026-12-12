<script setup>
import { computed, ref } from 'vue';
import AudioPlayer from '../media/Audio.vue';
import ImageViewer from '../media/Image.vue';
import VideoPlayer from '../media/Video.vue';
import VoiceMessage from '../media/VoiceMessage.vue';
import LucideIcons from '../../../LucideIcons.vue';
import { useChatPreferences } from '../../composables/useChatPreferences';
import { useMessageStore } from '../../store/useMessageStore';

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
	mine: {
		type: Boolean,
		default: false,
	},
});

const store = useMessageStore();
const { displayName } = useChatPreferences();

const sheetTimestamp = computed(() => {
	const date = new Date(props.message.created_at);
	return Number.isNaN(date.getTime())
		? ''
		: date.toLocaleString([], {
			month: 'short',
			day: 'numeric',
			year: 'numeric',
			hour: 'numeric',
			minute: '2-digit',
			second: '2-digit',
		});
});

const onVoiceHeard = (messageId) => store.markVoiceHeard(messageId);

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

// Include the list position so two attachments that share a path (or have no
// id at all) still get unique Vue keys and gallery slots.
const itemKey = (item, index = 0) => {
	const base = item?.id ?? item?.media_path ?? itemSrc(item);

	return `${base || 'attachment'}-${index}`;
};

const itemType = (item) => item?.media_type || '';
const itemIsImage = (item) => itemType(item).startsWith('image/');
const itemIsVideo = (item) => itemType(item).startsWith('video/');
const itemIsAudio = (item) => itemType(item).startsWith('audio/');

const imageItems = computed(() => normalizedItems.value.filter(itemIsImage));
const attachmentItems = computed(() => normalizedItems.value.filter((item) => !itemIsImage(item)));

// Four or more images collapse into one playing-card fan. Videos, audio and
// voice notes never stack — they always occupy their own row.
const STACK_THRESHOLD = 4;
const showStack = computed(() => props.filter !== 'voice' && imageItems.value.length >= STACK_THRESHOLD);

// Back card first so DOM order paints the front card on top without z-index.
const stackCards = computed(() => {
	const [front, middle, back] = imageItems.value;

	return [
		back && { item: back, kind: 'back' },
		middle && { item: middle, kind: 'middle' },
		front && { item: front, kind: 'front' },
	].filter(Boolean);
});

const stackCardClass = (kind) => {
	if (kind === 'back') {
		return 'origin-bottom -translate-y-2 -rotate-2 transition-transform duration-300 ease-out group-hover/stack:-translate-y-4 group-hover/stack:-rotate-6 group-active/stack:-translate-y-4 group-active/stack:-rotate-6';
	}

	if (kind === 'middle') {
		return 'origin-bottom -translate-y-1 rotate-1 transition-transform duration-300 ease-out group-hover/stack:-translate-y-2 group-hover/stack:rotate-3 group-active/stack:-translate-y-2 group-active/stack:rotate-3';
	}

	return 'transition-transform duration-300 ease-out group-hover/stack:scale-[1.03] group-active/stack:scale-[1.03]';
};

const sheetOpen = ref(false);
const expanding = ref(false);

// Deck galleries expand flat before the sheet appears; smaller galleries let
// the sheet's own scale/fade transition do the work.
const openStack = () => {
	if (expanding.value) return;

	if (window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches) {
		sheetOpen.value = true;
		return;
	}

	expanding.value = true;
	window.setTimeout(() => {
		sheetOpen.value = true;
		expanding.value = false;
	}, 260);
};
</script>

<template>
	<div v-if="normalizedItems.length === 1" class="flex" :class="isVoiceItem(normalizedItems[0]) ? 'w-full' : ''">
		<ImageViewer v-if="itemIsImage(normalizedItems[0])" :src="itemSrc(normalizedItems[0])" :alt="normalizedItems[0].media_type" />
		<VoiceMessage
			v-else-if="isVoiceItem(normalizedItems[0])"
			:src="itemSrc(normalizedItems[0])"
			:duration="normalizedItems[0].media_duration"
			:unheard="!message.voice_heard && !mine"
			:message-id="message.id"
			@heard="onVoiceHeard"
		/>
		<VideoPlayer v-else-if="itemIsVideo(normalizedItems[0])" :src="itemSrc(normalizedItems[0])" :type="normalizedItems[0].media_type" />
		<AudioPlayer
			v-else-if="itemIsAudio(normalizedItems[0])"
			:src="itemSrc(normalizedItems[0])"
			:message-id="message.id"
			:media-key="normalizedItems[0].media_path"
			:duration="normalizedItems[0].media_duration"
			:metadata="normalizedItems[0].media_metadata"
		/>
		<a v-else :href="normalizedItems[0].media_url || itemSrc(normalizedItems[0])" target="_blank" rel="noopener" class="link link-primary text-sm">Open attachment</a>
	</div>

	<template v-else-if="normalizedItems.length > 1">
		<!-- 4+ images: one square playing-card fan that opens the full sheet. -->
		<button
			v-if="showStack"
			type="button"
			data-gallery-stack
			:class="['group/stack gallery-stack relative block w-60 max-w-full select-none text-left cursor-pointer', expanding ? 'is-expanded' : '']"
			:aria-label="`Show all ${imageItems.length} images`"
			@click="openStack"
		>
			<span class="relative mt-3 block aspect-square w-full">
				<span
					v-for="card in stackCards"
					:key="card.kind"
					class="chat-stack-card absolute inset-0 block overflow-hidden rounded-2xl bg-base-200 shadow-md ring-1 ring-base-content/10"
					:class="stackCardClass(card.kind)"
				>
					<img
						:src="itemSrc(card.item)"
						:alt="card.item.media_type"
						class="h-full w-full object-cover"
						loading="lazy"
					/>
				</span>

				<span class="absolute bottom-2 right-2 flex items-center gap-1 rounded-full bg-black/55 px-2.5 py-1 text-xs font-semibold text-white backdrop-blur-sm">
					<LucideIcons name="image" class="h-3.5 w-3.5" />
					{{ imageItems.length }}
				</span>
			</span>
		</button>

		<!-- Up to three images use square tiles so the row never stretches into
		     a long, lopsided grid. -->
		<div
			v-if="!showStack && imageItems.length"
			data-bleep-media
			class="grid gap-2"
			:class="imageItems.length >= 3 ? 'w-72 max-w-full grid-cols-3' : 'w-60 max-w-full grid-cols-2'"
		>
			<div
				v-for="(item, index) in imageItems"
				:key="itemKey(item, index)"
				class="aspect-square min-w-0 overflow-hidden rounded-xl"
			>
				<ImageViewer
					:src="itemSrc(item)"
					:alt="item.media_type"
					:index="index"
					grouped
					fill
				/>
			</div>
		</div>

		<!-- Videos, audio and voice notes always render one per row. -->
		<div
			v-if="attachmentItems.length"
			class="flex w-full flex-col gap-2"
			:class="(showStack || imageItems.length) ? 'mt-2' : ''"
		>
			<div v-for="(item, index) in attachmentItems" :key="itemKey(item, index)" class="w-full">
				<VoiceMessage
					v-if="isVoiceItem(item)"
					:src="itemSrc(item)"
					:duration="item.media_duration"
					:unheard="!message.voice_heard && !mine"
					:message-id="message.id"
					@heard="onVoiceHeard"
				/>
				<VideoPlayer v-else-if="itemIsVideo(item)" :src="itemSrc(item)" :type="item.media_type" />
				<AudioPlayer
					v-else-if="itemIsAudio(item)"
					:src="itemSrc(item)"
					:message-id="`${message.id}-${itemKey(item, index)}`"
					:media-key="item.media_path"
					:duration="item.media_duration"
					:metadata="item.media_metadata"
				/>
				<a v-else :href="item.media_url || itemSrc(item)" target="_blank" rel="noopener" class="link link-primary text-sm">Open attachment</a>
			</div>
		</div>
	</template>

	<Teleport to="body">
		<Transition name="gallery-sheet">
			<div
				v-if="sheetOpen"
				class="fixed inset-0 z-[70] flex items-end justify-center bg-black/60 p-3 backdrop-blur-sm sm:items-center sm:p-6"
				role="dialog"
				aria-modal="true"
				aria-label="Images"
				@click.self="sheetOpen = false"
			>
				<div
					data-gallery-card
					class="flex max-h-[88vh] w-full max-w-lg flex-col overflow-hidden rounded-2xl bg-base-100 shadow-2xl"
				>
					<header class="flex shrink-0 items-center justify-between gap-3 border-b border-base-300 px-4 py-3">
						<div data-gallery-header class="min-w-0">
							<p class="truncate text-sm font-semibold text-base-content">{{ displayName(message.sender, 'Unknown') }}</p>
							<p class="truncate text-xs text-base-content/60">{{ sheetTimestamp }}</p>
						</div>
						<div class="flex shrink-0 items-center gap-2">
							<span class="badge badge-ghost badge-sm gap-1" aria-label="Image count">
								<LucideIcons name="image" class="h-3.5 w-3.5" />
								{{ imageItems.length }}
							</span>
							<button type="button" class="btn btn-ghost btn-sm btn-circle" aria-label="Close" @click="sheetOpen = false">
								<LucideIcons name="x" class="h-5 w-5" />
							</button>
						</div>
					</header>

					<div class="min-h-0 flex-1 overflow-y-auto p-3">
						<!-- Every image shares this container so the full-screen viewer
						     can swipe through them instead of opening one at a time. -->
						<div data-bleep-media class="grid grid-cols-2 gap-2">
							<div
								v-for="(item, index) in imageItems"
								:key="itemKey(item, index)"
								class="aspect-square min-w-0 overflow-hidden rounded-xl bg-base-200"
							>
								<ImageViewer
									:src="itemSrc(item)"
									:alt="item.media_type"
									:index="index"
									grouped
									fill
								/>
							</div>
						</div>
					</div>
				</div>
			</div>
		</Transition>
	</Teleport>
</template>

<style scoped>
.gallery-sheet-enter-active,
.gallery-sheet-leave-active {
	transition: opacity 0.2s ease, transform 0.22s cubic-bezier(0.2, 0.7, 0.3, 1);
}

.gallery-sheet-enter-from,
.gallery-sheet-leave-to {
	opacity: 0;
	transform: scale(0.96) translateY(8px);
}

/* Deck expansion: flatten the fan while the sheet opens. */
.gallery-stack.is-expanded .chat-stack-card {
	transform: translateY(0) rotate(0) scale(1.05) !important;
}

@media (prefers-reduced-motion: reduce) {
	.gallery-sheet-enter-active,
	.gallery-sheet-leave-active {
		transition: none;
	}
}
</style>
