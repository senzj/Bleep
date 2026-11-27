<script setup>
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import MessageBubble from './MessageBubble.vue';
import LucideIcons from '../../../LucideIcons.vue';
import { LucideMessageCircleMore } from 'lucide-vue-next';

const props = defineProps({
	messages: {
		type: Array,
		default: () => [],
	},
	currentUserId: {
		type: Number,
		default: 0,
	},
	loading: {
		type: Boolean,
		default: false,
	},
	loaded: {
		type: Boolean,
		default: false,
	},
	hasMore: {
		type: Boolean,
		default: false,
	},
	loadingOlder: {
		type: Boolean,
		default: false,
	},
	participants: {
		type: Array,
		default: () => [],
	},
});

const emit = defineEmits(['load-older', 'edit-message', 'delete-message', 'reply-message']);

const onEditMessage = (payload) => {
	emit('edit-message', payload);
};

const onDeleteMessage = (messageId) => {
	emit('delete-message', messageId);
};

const onReplyMessage = (message) => {
	emit('reply-message', message);
};

const highlightedMessageId = ref(null);
let highlightTimeout = null;

const scrollToMessage = (messageId) => {
	const el = listRef.value;
	if (!el) return;
	const target = el.querySelector(`[data-message-id="${messageId}"]`);
	if (target) {
		target.scrollIntoView({ behavior: 'smooth', block: 'center' });
		highlightedMessageId.value = messageId;
		clearTimeout(highlightTimeout);
		highlightTimeout = setTimeout(() => { highlightedMessageId.value = null; }, 2000);
	}
};

const listRef = ref(null);
const contentRef = ref(null);
const initialized = ref(false);
const pendingPrependAdjust = ref(null);
const isAtBottom = ref(true);
let resizeObserver = null;

// After a (re)load the content keeps growing as images/media load. During this
// "settle" window we keep pinning to the bottom unless the user scrolls themselves.
let settleUntil = 0;
let userTouched = false;
let lastContentHeight = 0;

const startSettle = () => {
	settleUntil = performance.now() + 2000;
	userTouched = false;
};
const isSettling = () => !userTouched && performance.now() < settleUntil;
const markUserScroll = () => { userTouched = true; };

const formatDateHeader = (isoString) => {
	const date = new Date(isoString || Date.now());
	if (Number.isNaN(date.getTime())) return 'Unknown date';

	return date.toLocaleDateString([], {
		month: 'long',
		day: 'numeric',
		year: 'numeric',
	});
};

const dateKeyFromMessage = (message) => {
	const source = message?.created_at || message?.updated_at || null;
	const date = source ? new Date(source) : new Date();
	if (Number.isNaN(date.getTime())) return 'unknown-date';
	return `${date.getFullYear()}-${date.getMonth() + 1}-${date.getDate()}`;
};

// For each participant, find the latest message they have read.
// Uses two data sources for reliability:
//   1. participant.last_read_at — find the latest message where created_at <= last_read_at
//   2. message.seen_by arrays — find the highest message ID where the participant appears
// Whichever yields a later message wins (handles race conditions with stale data).
const seenAvatarsByMessageId = computed(() => {
	const result = new Map(); // msgId -> person[]

	const participants = props.participants || [];

	const messageList = props.messages || [];

	participants.forEach((participant) => {
		const uid = Number(participant.id);
		let latestReadMessage = null;
		let latestReadAt = participant.last_read_at || null;

		// Source 1: last_read_at timestamp on the participant
		if (participant.last_read_at) {
			const readTimestamp = new Date(participant.last_read_at).getTime();
			if (!Number.isNaN(readTimestamp)) {
				for (let i = messageList.length - 1; i >= 0; i--) {
					const msg = messageList[i];
					const msgTime = new Date(msg.created_at).getTime();
					if (!Number.isNaN(msgTime) && msgTime <= readTimestamp) {
						latestReadMessage = msg;
						break; // messages are sorted ascending, so first match from end is latest
					}
				}
			}
		}

		// Source 2: seen_by arrays on individual messages (fallback / supplement)
		for (let i = messageList.length - 1; i >= 0; i--) {
			const msg = messageList[i];
			if (!Array.isArray(msg.seen_by)) continue;
			const seenEntry = msg.seen_by.find((s) => Number(s.id) === uid);
			if (seenEntry) {
				// If this message is later than what last_read_at found, use it instead
				if (!latestReadMessage || Number(msg.id) > Number(latestReadMessage.id)) {
					latestReadMessage = msg;
					latestReadAt = seenEntry.read_at || seenEntry.last_read_at || latestReadAt;
				}
				break; // seen_by is populated on messages up to the read point; highest ID wins
			}
		}

		if (latestReadMessage) {
			// A sender should not appear in seen receipts for their own message.
			if (Number(latestReadMessage.sender_id) === uid) {
				return;
			}

			if (!result.has(latestReadMessage.id)) {
				result.set(latestReadMessage.id, []);
			}
			result.get(latestReadMessage.id).push({
				id: participant.id,
				profile_picture_url: participant.profile_picture_url,
				dname: participant.dname,
				username: participant.username,
				last_read_at: latestReadAt
			});
		}
	});

	return result;
});

// Delivered receipts follow the same "latest message per participant" rule as
// seen receipts: show the participant on the newest message they received but
// have not read yet.
const deliveredAvatarsByMessageId = computed(() => {
	const result = new Map();
	const participants = props.participants || [];
	const messageList = props.messages || [];
	const currentUserId = Number(props.currentUserId || 0);

	participants.forEach((participant) => {
		const uid = Number(participant.id);
		if (uid === currentUserId) return;

		let latestDelivered = null;

		for (let i = messageList.length - 1; i >= 0; i--) {
			const message = messageList[i];

			if (Number(message.sender_id) !== currentUserId) continue;
			if (!Array.isArray(message.delivered_to)) continue;

			const delivered = message.delivered_to.find((entry) => Number(entry.id) === uid);
			if (!delivered) continue;

			const seen = Array.isArray(message.seen_by)
				? message.seen_by.find((entry) => Number(entry.id) === uid)
				: null;
			if (seen) continue;

			latestDelivered = message;
			break;
		}

		if (!latestDelivered) return;

		if (!result.has(latestDelivered.id)) {
			result.set(latestDelivered.id, []);
		}

		result.get(latestDelivered.id).push({
			id: participant.id,
			profile_picture_url: participant.profile_picture_url,
			dname: participant.dname,
			username: participant.username,
			delivered_at: latestDelivered.delivered_to.find((entry) => Number(entry.id) === uid)?.delivered_at || null,
		});
	});

	return result;
});

const groupedMessages = computed(() => {
	const groups = [];
	const indexByKey = new Map();

	(props.messages || []).forEach((message) => {
		const key = dateKeyFromMessage(message);

		if (!indexByKey.has(key)) {
			indexByKey.set(key, groups.length);
			groups.push({
				key,
				label: formatDateHeader(message?.created_at || message?.updated_at),
				messages: [],
			});
		}

		groups[indexByKey.get(key)].messages.push(message);
	});

	return groups;
});

// A cached conversation can render immediately while a refresh is in flight,
// so only show the spinner when there is nothing to show yet.
const showInitialLoader = computed(() => !props.messages.length && (!props.loaded || props.loading));
const showEmptyState = computed(() => props.loaded && !props.loading && !props.messages.length);

// The message list is actually in the DOM only when this is true.
const ready = computed(() => props.messages.length > 0);

// Only offer the shortcut once the reader has actually left the newest message.
const showJumpToLatest = computed(() => ready.value && !isAtBottom.value);

const bottomRef = ref(null);

const scrollToBottom = () => {
	const el = listRef.value;
	if (el) el.scrollTop = el.scrollHeight;

	// Also covers the case where an ancestor or the page itself is the scroller
	// (list has no bounded height), where setting scrollTop above does nothing.
	bottomRef.value?.scrollIntoView({ block: 'end' });
};

const requestOlderMessages = () => {
	if (!props.hasMore || props.loadingOlder || !initialized.value) return;

	const el = listRef.value;
	if (el) {
		pendingPrependAdjust.value = {
			height: el.scrollHeight,
			top: el.scrollTop,
		};
	}

	emit('load-older');
};

const onScroll = () => {
	const el = listRef.value;
	if (!el) return;

	// Scroll events caused by our own pinning must not unpin us.
	if (isSettling()) {
		isAtBottom.value = true;
		return;
	}

	isAtBottom.value = el.scrollHeight - el.scrollTop - el.clientHeight < 60;

	if (el.scrollTop <= 60) {
		requestOlderMessages();
	}
};

// Always start at the newest message. Never restore a previous scroll position.
const initialScroll = async () => {
	isAtBottom.value = true;
	pendingPrependAdjust.value = null;
	startSettle();

	await nextTick();
	scrollToBottom();

	// Once more after the browser has laid out the rows, in case the first
	// attempt ran before heights were final.
	requestAnimationFrame(() => {
		scrollToBottom();
		initialized.value = true;
	});
};

// The button under the transcript jumps back to the newest message.
const jumpToLatest = () => initialScroll();

// The list remounts per conversation (:key), and this also fires when the
// first page of messages arrives, so both paths land on the newest message.
watch(ready, (isReady) => {
	if (!isReady) {
		initialized.value = false;
		return;
	}

	initialScroll();
}, { immediate: true });

// Attach the ResizeObserver whenever the content element appears.
// (It lives behind a v-else, so it doesn't exist during onMounted.)
watch(contentRef, (el) => {
	resizeObserver?.disconnect();
	resizeObserver = null;

	if (!el) return;

	// Images, videos and cards change height after load, so re-pin to the bottom.
	lastContentHeight = 0;
	resizeObserver = new ResizeObserver((entries) => {
		const height = entries[0]?.contentRect?.height || 0;

		// The chat pane is hidden with display:none on mobile (hidden md:flex),
		// so the list can render at height 0. When it becomes visible, reset.
		if (lastContentHeight === 0 && height > 0) {
			isAtBottom.value = true;
			startSettle();
		}
		lastContentHeight = height;

		if (isAtBottom.value || isSettling()) {
			scrollToBottom();
		}
	});
	resizeObserver.observe(el);
}, { flush: 'post' });

// Prepended older messages and newly appended messages.
watch(() => props.messages.length, async (newLength, oldLength) => {
	if (!initialized.value) return;

	const last = props.messages[newLength - 1];
	const lastIsMine = Number(last?.sender_id) === Number(props.currentUserId);

	await nextTick();

	const el = listRef.value;
	if (!el) return;

	// Older messages were loaded: keep the reader where they were.
	if (pendingPrependAdjust.value) {
		const { height, top } = pendingPrependAdjust.value;
		el.scrollTop = Math.max(0, el.scrollHeight - height + top);
		pendingPrependAdjust.value = null;
		return;
	}

	// A new message arrived: follow it only if the user is at the bottom,
	// or it is their own message.
	if (newLength > oldLength && (isAtBottom.value || lastIsMine)) {
		isAtBottom.value = true;
		scrollToBottom();
	}
});

onUnmounted(() => {
	resizeObserver?.disconnect();
	resizeObserver = null;
	clearTimeout(highlightTimeout);
});
</script>

<template>
	<div class="relative flex min-h-0 flex-1 flex-col">
		<div
			ref="listRef"
			class="flex flex-1 min-h-0 flex-col overflow-y-auto px-4 py-4"
			@scroll="onScroll"
			@wheel.passive="markUserScroll"
			@touchstart.passive="markUserScroll"
		>

			<!-- Loaders sit outside contentRef so they can flex-fill the scroll container -->
			<div v-if="showInitialLoader" class="flex flex-1 items-center justify-center gap-2 text-sm text-base-content/70">
				<span class="loading loading-infinity loading-md loading-primary"></span>
				<span>Fetching messages</span>
			</div>

			<div v-else-if="showEmptyState" class="flex flex-1 flex-col items-center justify-center gap-2 text-sm text-base-content/70">
				<LucideMessageCircleMore class="h-10 w-10" />
				<span>Start a conversation by sending a message!</span>
			</div>

			<div v-else ref="contentRef">
				<div v-if="loadingOlder" class="mb-2 flex items-center justify-center gap-2 text-xs text-base-content/60">
					<span class="loading loading-spinner loading-xs"></span>
					<span>Loading older messages…</span>
				</div>

				<template v-for="group in groupedMessages" :key="group.key">
					<div class="sticky top-0 z-1 flex justify-center py-1">
						<span class="bg-base-300/80 rounded-full px-3 py-1 text-[11px] font-medium">
							{{ group.label }}
						</span>
					</div>

					<MessageBubble
						v-for="(message, index) in group.messages"
						:key="message.id"
						:data-message-id="message.id"
						:message="message"
						:mine="Number(message.sender_id) === Number(currentUserId)"
						:show-avatar="index === group.messages.length - 1 || Number(group.messages[index + 1]?.sender_id) !== Number(message.sender_id)"
						:seen-avatars="seenAvatarsByMessageId.get(message.id) || []"
						:delivered-avatars="deliveredAvatarsByMessageId.get(message.id) || []"
						:highlighted="highlightedMessageId === message.id"
						@edit-message="onEditMessage"
						@delete-message="onDeleteMessage"
						@reply="onReplyMessage"
						@scroll-to-message="scrollToMessage"
					/>
				</template>

				<!-- Sentinel: scrolling this into view always lands on the newest message -->
				<div ref="bottomRef" class="h-px"></div>
			</div>

		</div>

		<!-- The reader has scrolled up; one tap returns to the newest message. -->
		<button
			v-if="showJumpToLatest"
			type="button"
			class="btn btn-primary btn-sm absolute bottom-4 left-1/2 z-10 -translate-x-1/2 gap-1 rounded-full shadow-lg"
			aria-label="Jump to latest messages"
			title="Jump to latest messages"
			@click="jumpToLatest"
		>
			<LucideIcons name="arrow-down" :size="16" />
			<span>Latest</span>
		</button>
	</div>
</template>
