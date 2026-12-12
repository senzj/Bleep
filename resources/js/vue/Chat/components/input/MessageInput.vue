<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import MediaUploader from './MediaUploader.vue';
import TextAreaInput from './TextAreaInput.vue';
import VoiceRecorder from './VoiceRecorder.vue';
import { useMessageStore } from '../../store/useMessageStore';
import { useChatPreferences } from '../../composables/useChatPreferences';
import LucideIcons from '../../../LucideIcons.vue';
import { readMediaDuration } from '../../../../media/duration';
import { readAudioMetadata } from '../../../../media/audio-metadata';
import { filesFromDrop } from '../../../../media/drag-drop';

const CHAT_MEDIA_ACCEPT = 'image/*,video/*,audio/*,.pdf';

const store = useMessageStore();
const { displayName } = useChatPreferences();

const text = ref('');
const sending = ref(false);
const uploadProgress = ref(null); // null = idle, 0-100 = uploading
const pendingMediaItems = ref([]);
const inputMode = ref('text');
const textAreaRef = ref(null);

const hasPendingMedia = computed(() => pendingMediaItems.value.length > 0);
const canTalk = computed(() => !sending.value && Boolean(store.state.activeConversationId));
const canSendText = computed(() => Boolean(store.state.activeConversationId));
const isVoiceMode = computed(() => inputMode.value === 'voice');

// Reply previews show the message body when there is one, otherwise the kind
// of attachment instead of a generic "(media)" placeholder.
const replyPreview = computed(() => {
	const reply = store.state.replyToMessage;
	if (!reply) return '';

	if (reply.body) return reply.body;

	const items = Array.isArray(reply.media_items) && reply.media_items.length
		? reply.media_items
		: (reply.media_path || reply.media_url
			? [{ media_kind: reply.media_kind, media_type: reply.media_type }]
			: []);

	if (!items.length) return 'Message';

	const label = (item) => {
		const type = item.media_type || '';
		const kind = item.media_kind || '';
		if (kind === 'voice' || type.startsWith('audio/webm')) return 'Voice message';
		if (type.startsWith('image/')) return 'Photo';
		if (type.startsWith('video/')) return 'Video';
		if (kind === 'audio' || type.startsWith('audio/')) return 'Audio file';
		return 'File';
	};

	return items.length > 1 ? `${items.length} attachments` : label(items[0]);
});

const mentionCandidates = computed(() => {
	const conversation = store.activeConversation.value;
	if (!conversation) return [];

	return (conversation.participants || [])
		.filter((participant) => Number(participant.id) !== Number(store.state.currentUserId))
		.map((participant) => ({
			id: participant.id,
			username: participant.username,
			dname: participant.dname,
			profile_picture_url: participant.profile_picture_url,
		}));
});

const clearPendingMedia = () => {
	pendingMediaItems.value.forEach((item) => {
		if (item.previewUrl) {
			URL.revokeObjectURL(item.previewUrl);
		}
	});

	pendingMediaItems.value = [];
};

// Replying should land in the text field even when the composer is in voice
// mode, so the keyboard is ready for the user to type immediately.
const focusTextInput = async () => {
	if (inputMode.value !== 'text') {
		inputMode.value = 'text';
	}

	await nextTick();
	textAreaRef.value?.focus?.();
};

watch(() => store.state.replyToMessage, (reply) => {
	if (reply) {
		focusTextInput();
	}
});

onMounted(() => {
	window.addEventListener('chat:focus-composer', focusTextInput);
});

onBeforeUnmount(() => {
    window.removeEventListener('chat:focus-composer', focusTextInput);
    clearPendingMedia();
});

const submitText = async () => {
	const body = text.value.trim();
	if ((!body && !hasPendingMedia.value) || !store.state.activeConversationId) return;

	if (hasPendingMedia.value) {
		// Media uploads must block so we can show progress. Text is sent first
		// as its own message so a caption never gets glued to the attachments.
		sending.value = true;
		const items = [...pendingMediaItems.value];
		try {
			const replyId = store.state.replyToMessage?.id || null;

			if (body) {
				await store.sendMessage({ body, reply_to_id: replyId });
				text.value = '';
				store.clearReplyTo();
			}

			const uploadedItems = [];

			for (const item of items) {
				if (item.cancelled) continue;

				item.uploadProgress = 0;
				item.controller = new AbortController();

				try {
					// Read tags and length before uploading so the server can
					// dedupe by content and persist the real duration.
					const [duration, metadata] = await Promise.all([
						readMediaDuration(item.file),
						item.file?.type?.startsWith('audio/')
							? readAudioMetadata(item.file)
							: Promise.resolve(null),
					]);

					const uploaded = await store.uploadMedia(
						item.file,
						item.mediaKind,
						(pct) => { item.uploadProgress = pct; },
						{ duration, metadata, signal: item.controller.signal },
					);

					item.controller = null;
					item.uploadProgress = 100;

					// The tile may have been cancelled while the response was
					// in flight; remove the orphan the server just stored.
					if (item.cancelled) {
						await store.deleteUpload(uploaded.media_path);
						continue;
					}

					item.uploaded = uploaded;
					uploadedItems.push(uploaded);
				} catch (error) {
					item.controller = null;

					if (item.cancelled || error?.code === 'ERR_CANCELED' || error?.name === 'CanceledError') {
						continue;
					}

					throw error;
				}
			}

			if (!uploadedItems.length) {
				clearPendingMedia();
				return;
			}

			const firstMedia = uploadedItems[0] || null;
			await store.sendMessage({
				body: null,
				media_path: firstMedia?.media_path || null,
				media_url: firstMedia?.media_url || null,
				media_type: firstMedia?.media_type || null,
				media_kind: firstMedia?.media_kind || 'media',
				media_items: uploadedItems,
				reply_to_id: body ? null : replyId,
			});
			clearPendingMedia();
			text.value = '';
			store.clearReplyTo();
		} catch (error) {
			const reason = error?.response?.data?.message
				|| Object.values(error?.response?.data?.errors || {}).flat()?.[0]
				|| (error?.code === 'ECONNABORTED'
					? 'The upload took too long. Check your connection and try again.'
					: 'Failed to send message.');

			window.showToast?.(reason, 'error') ?? window.alert(reason);
		} finally {
			sending.value = false;
			uploadProgress.value = null;
			items.forEach((item) => {
				item.uploadProgress = null;
				item.controller = null;
			});
		}
	} else {
		// Text-only: optimistic update is instant, fire HTTP in background
		const replyId = store.state.replyToMessage?.id || null;
		text.value = '';
		store.clearReplyTo();
		store.sendMessage({ body, reply_to_id: replyId }).catch(() => {
			// Silently ignore — the store already removes the optimistic message on failure
		});
	}
};

// Cancelling covers three moments: before the send, while a request is in
// flight, and after the server stored a file but the send has not been
// committed. The last case must delete its orphan so storage does not leak.
const cancelPendingItem = async (index) => {
	const item = pendingMediaItems.value[index];
	if (!item) return;

	item.cancelled = true;

	item.controller?.abort();
	item.controller = null;

	if (item.uploaded?.media_path) {
		await store.deleteUpload(item.uploaded.media_path);
		item.uploaded = null;
	}

	if (item.previewUrl) {
		URL.revokeObjectURL(item.previewUrl);
	}

	pendingMediaItems.value = pendingMediaItems.value.filter((_, i) => i !== index);
};

const onMediaSelected = async (filesPayload) => {
	if (!Array.isArray(filesPayload) || !filesPayload.length || !store.state.activeConversationId) return;

	const MAX_IMAGES = 10;
	const MAX_VIDEOS = 5;

	const nextItems = filesPayload.map(({ file, mediaKind }) => ({
		file,
		mediaKind,
		previewUrl: URL.createObjectURL(file),
		uploadProgress: null,
		controller: null,
		uploaded: null,
		cancelled: false,
	}));

	const combined = [...pendingMediaItems.value, ...nextItems];

	const isImage = (item) => Boolean(item.file?.type?.startsWith('image/'));
	const isVideo = (item) => Boolean(item.file?.type?.startsWith('video/'));

	// Trim excess media while preserving the original selection order.
	let imageCount = 0;
	let videoCount = 0;
	const kept = [];
	const rejected = [];

	combined.forEach((item) => {
		if (isImage(item) && imageCount >= MAX_IMAGES) {
			rejected.push(item);
			return;
		}

		if (isVideo(item) && videoCount >= MAX_VIDEOS) {
			rejected.push(item);
			return;
		}

		if (isImage(item)) imageCount++;
		if (isVideo(item)) videoCount++;
		kept.push(item);
	});

	if (rejected.some(isImage)) {
		window.alert(`Maximum ${MAX_IMAGES} images per message allowed. Excess images removed.`);
	}

	if (rejected.some(isVideo)) {
		window.alert(`Maximum ${MAX_VIDEOS} videos per message allowed. Excess videos removed.`);
	}

	// Release object URLs for anything we are not keeping.
	rejected.forEach((item) => {
		if (item.previewUrl) {
			URL.revokeObjectURL(item.previewUrl);
		}
	});

	pendingMediaItems.value = kept;
};

// ── Drag and drop ─────────────────────────────────────────────────────────
const dragActive = ref(false);
let dragDepth = 0;

const isFileDrag = (event) => Array.from(event?.dataTransfer?.types || []).includes('Files');

const onDragEnter = (event) => {
	if (!isFileDrag(event) || !store.state.activeConversationId) return;

	event.preventDefault();
	dragDepth += 1;
	dragActive.value = true;
};

const onDragOver = (event) => {
	if (!isFileDrag(event) || !store.state.activeConversationId) return;

	event.preventDefault();
	if (event.dataTransfer) event.dataTransfer.dropEffect = 'copy';
	dragActive.value = true;
};

const onDragLeave = (event) => {
	if (!isFileDrag(event)) return;

	dragDepth = Math.max(0, dragDepth - 1);
	if (dragDepth === 0) dragActive.value = false;
};

const onDrop = async (event) => {
	if (!isFileDrag(event)) return;

	event.preventDefault();
	dragDepth = 0;
	dragActive.value = false;

	const files = filesFromDrop(event, CHAT_MEDIA_ACCEPT);
	if (!files.length) return;

	await onMediaSelected(files.map((file) => ({
		file,
		mediaKind: file.type.startsWith('audio/') ? 'audio' : 'media',
	})));
};

const onVoiceRecorded = async (blob, durationSeconds) => {
	if (!blob || !store.state.activeConversationId) return;

	sending.value = true;
	uploadProgress.value = 0;
	try {
		await store.sendVoiceMessage(blob, durationSeconds || 0, (pct) => { uploadProgress.value = pct; });
	} catch {
		window.alert('Failed to send voice message.');
	} finally {
		sending.value = false;
		uploadProgress.value = null;
	}
};

const onTyping = () => {
	store.sendTyping();
};

const toggleInputMode = () => {
	if (hasPendingMedia.value && inputMode.value === 'text') return;
	inputMode.value = inputMode.value === 'text' ? 'voice' : 'text';
};
</script>

<template>
	<div
		class="relative border-base-300 bg-base-100 border-t p-3"
		@dragenter="onDragEnter"
		@dragover="onDragOver"
		@dragleave="onDragLeave"
		@drop="onDrop"
	>
		<!-- Drop hint, shown only while a file is dragged over the composer -->
		<div
			v-if="dragActive"
			class="pointer-events-none absolute inset-1 z-30 flex flex-col items-center justify-center gap-1 rounded-xl border-2 border-dashed border-primary bg-base-100/90 text-primary"
		>
			<LucideIcons name="upload-cloud" class="h-6 w-6" />
			<span class="text-xs font-semibold">Drag &amp; drop here to upload media</span>
		</div>

		<!-- Reply preview bar -->
		<div
			v-if="store.state.replyToMessage"
			class="mb-2 flex items-center gap-2 rounded-lg border-l-3 border-primary bg-base-200 px-3 py-2"
			@click="focusTextInput"
		>
			<div class="min-w-0 flex-1">
				<p class="text-xs font-semibold text-primary">
					Replying to {{ displayName(store.state.replyToMessage.sender, 'User') }}
				</p>
				<p class="text-xs opacity-60 truncate">
					{{ replyPreview }}
				</p>
			</div>
			<button type="button" class="btn btn-ghost btn-xs btn-circle shrink-0" @click.stop="store.clearReplyTo()">
				<LucideIcons name="x" class="h-3.5 w-3.5" />
			</button>
		</div>

		<div v-if="hasPendingMedia" class="mb-2">
			<div class="grid grid-cols-2 gap-2 md:grid-cols-3">
				<div
					v-for="(item, index) in pendingMediaItems"
					:key="`${item.file.name}-${index}`"
					class="relative aspect-square overflow-hidden rounded-lg border border-base-300 bg-base-200 p-1"
				>
					<img
						v-if="item.file?.type?.startsWith('image/')"
						:src="item.previewUrl"
						alt="Selected media preview"
						class="h-full w-full rounded object-cover"
					>
					<video
						v-else-if="item.file?.type?.startsWith('video/')"
						:src="item.previewUrl"
						class="h-full w-full rounded object-cover"
						controls
					/>
					<div v-else class="line-clamp-2 px-2 py-2 text-xs">{{ item.file?.name }}</div>

					<!-- Idle or queued tile: remove it before or during the send. -->
					<button
						v-if="item.uploadProgress === null"
						class="btn btn-xs btn-circle btn-error absolute right-1 top-1 z-10"
						type="button"
						:aria-label="`Remove ${item.file.name}`"
						@click="cancelPendingItem(index)"
					>
						<LucideIcons name="x" class="h-3 w-3" />
					</button>

					<!-- In-flight upload: circular progress with a cancel X inside. -->
					<div
						v-if="item.uploadProgress !== null && item.uploadProgress < 100"
						class="absolute inset-0 z-20 flex items-center justify-center bg-base-100/70"
					>
						<div class="relative flex h-16 w-16 items-center justify-center">
							<svg class="absolute inset-0 h-16 w-16 -rotate-90" viewBox="0 0 36 36" aria-hidden="true">
								<circle cx="18" cy="18" r="15.5" fill="none" stroke="currentColor" stroke-width="3" class="text-base-300" />
								<circle
									cx="18"
									cy="18"
									r="15.5"
									fill="none"
									stroke="currentColor"
									stroke-width="3"
									stroke-linecap="round"
									class="text-primary transition-[stroke-dashoffset] duration-150"
									:stroke-dasharray="97.39"
									:stroke-dashoffset="97.39 - (97.39 * item.uploadProgress) / 100"
								/>
							</svg>
							<button
								type="button"
								class="relative z-10 flex h-9 w-9 items-center justify-center rounded-full bg-base-100/90 text-base-content/80 shadow transition hover:text-error"
								:aria-label="`Cancel upload for ${item.file.name}`"
								title="Cancel upload"
								@click.stop="cancelPendingItem(index)"
							>
								<LucideIcons name="x" class="h-4 w-4" />
							</button>
						</div>
					</div>
				</div>
			</div>
		</div>

		<!-- Voice upload progress (no media preview to overlay onto) -->
		<div v-if="uploadProgress !== null && !hasPendingMedia" class="mb-2 flex items-center gap-2">
			<span class="text-base-content/60 shrink-0 text-xs">Sending voice…</span>
			<progress class="progress progress-primary flex-1" :value="uploadProgress" max="100" />
			<span class="text-base-content/70 shrink-0 text-xs font-medium">{{ uploadProgress }}%</span>
		</div>

		<div class="flex items-end gap-2">
			<div class="flex shrink-0 items-center gap-2">
				<MediaUploader
					v-if="!isVoiceMode"
					:disabled="sending || !store.state.activeConversationId"
					@files-selected="onMediaSelected"
				/>

				<button
					type="button"
					class="btn btn-circle"
					:class="isVoiceMode ? 'btn-primary' : 'btn-outline'"
					:disabled="sending || !store.state.activeConversationId"
					:title="isVoiceMode ? 'Switch to keyboard' : 'Switch to voice hold'"
					@click="toggleInputMode"
				>
					<LucideIcons :name="isVoiceMode ? 'keyboard' : 'mic'" class="h-5 w-5" />
				</button>
			</div>

			<div class="min-w-0 flex-1">
				<VoiceRecorder
					v-if="isVoiceMode"
					:disabled="!canTalk"
					@voice-recorded="onVoiceRecorded"
				/>

				<div v-else class="flex items-center gap-2">
					<TextAreaInput
						ref="textAreaRef"
						v-model="text"
						:disabled="!canSendText"
						:mentions="mentionCandidates"
						@submit="submitText"
						@typing="onTyping"
					/>

					<button
						class="btn btn-primary min-w-20"
						:disabled="!canSendText"
						@click="submitText"
					>
						<LucideIcons name="send" class="h-5 w-5" />
						Send
					</button>
				</div>
			</div>
		</div>
	</div>
</template>
