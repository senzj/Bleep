<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import MessageBubble from './MessageBubble.vue';
import LucideIcons from '../../../LucideIcons.vue';
import { LucideMessageCircleMore } from 'lucide-vue-next';
import { consumeMessageJump, pendingJump } from '../../composables/useMessageJump';
import { useMessageStore } from '../../store/useMessageStore';

const props = defineProps({
	conversationId: {
		type: Number,
		default: 0,
	},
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
	error: {
		type: String,
		default: '',
	},
	selecting: {
		type: Boolean,
		default: false,
	},
	selectedIds: {
		type: Array,
		default: () => [],
	},
});

const emit = defineEmits(['load-older', 'edit-message', 'delete-message', 'reply-message', 'retry', 'selection-toggle', 'start-selection', 'select-message', 'forward-message']);

const onSelectionToggle = (messageId) => {
	emit('selection-toggle', messageId);
};

const onStartSelection = () => {
	emit('start-selection');
};

const onSelectMessage = (messageId) => {
	emit('select-message', messageId);
};

const onForwardMessage = (message) => {
	emit('forward-message', message);
};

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

// A jump requested from chat settings waits here until the target row exists.
let pendingJumpId = null;
let contextRequestedFor = null;

const store = useMessageStore();

const tryPendingJump = async () => {
	if (!pendingJumpId) {
		const pending = consumeMessageJump();
		if (!pending) return false;

		pendingJumpId = pending.messageId;
		contextRequestedFor = null;
	}

	let target = listRef.value?.querySelector(`[data-message-id="${pendingJumpId}"]`);

	// The hit may be older than the loaded window. Fetch the page that ends at
	// it, then look again; the message watcher re-runs this once it lands.
	if (!target) {
		const targetId = pendingJumpId;

		// Ask once per target; the watcher re-runs when the page arrives.
		if (contextRequestedFor !== targetId) {
			contextRequestedFor = targetId;
			await store.fetchMessageContext(props.conversationId, pendingJumpId);
		}

		if (pendingJumpId !== targetId) return false;

		await nextTick();
		target = listRef.value?.querySelector(`[data-message-id="${pendingJumpId}"]`);
	}

	if (!target) return false;

	scrollToMessage(pendingJumpId);
	pendingJumpId = null;

	return true;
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

// A message only counts as read when the server has a delivery read_at for it.
// The participant's last_read_at is deliberately ignored: it shares a second
// with the message that triggered it, which made a fresh send look "seen".
const seenAvatarsByMessageId = computed(() => {
	const result = new Map(); // msgId -> person[]
	const messageList = props.messages || [];
	const latestReadByUser = new Map(); // userId -> { messageId, reader }

	messageList.forEach((message) => {
		if (!Array.isArray(message.seen_by)) return;

		message.seen_by.forEach((reader) => {
			const uid = Number(reader.id);

			// Never draw a read receipt for the viewer themselves.
			if (uid === Number(props.currentUserId)) return;

			// A sender should not appear in seen receipts for their own message.
			if (Number(message.sender_id) === uid) return;

			const current = latestReadByUser.get(uid);
			if (!current || Number(message.id) > Number(current.messageId)) {
				latestReadByUser.set(uid, {
					messageId: message.id,
					reader,
				});
			}
		});
	});

	latestReadByUser.forEach(({ messageId, reader }) => {
		if (!result.has(messageId)) {
			result.set(messageId, []);
		}

		result.get(messageId).push({
			id: reader.id,
			profile_picture_url: reader.profile_picture_url || null,
			dname: reader.dname || null,
			username: reader.username || null,
			last_read_at: reader.read_at || reader.last_read_at || null,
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
const showErrorState = computed(() => !props.messages.length && !props.loading && Boolean(props.error));
const showInitialLoader = computed(() => !props.messages.length && !props.error && (!props.loaded || props.loading));
const showEmptyState = computed(() => props.loaded && !props.loading && !props.messages.length && !props.error);

// The message list is actually in the DOM only when this is true.
const ready = computed(() => props.messages.length > 0);

// Only offer the shortcut once the reader has actually left the newest message.
const showJumpToLatest = computed(() => ready.value && !isAtBottom.value);

// Every sender's newest message carries that sender's receipt, so the thread
// shows the latest state for everyone instead of only the viewer's own bubble.
const latestMessageIds = computed(() => {
	const latestBySender = new Map();
	(props.messages || []).forEach((message) => {
		const senderId = Number(message.sender_id);
		const id = Number(message.id);
		const current = latestBySender.get(senderId);
		if (!current || id > current) latestBySender.set(senderId, id);
	});

	return new Set(latestBySender.values());
});

// One-to-one threads never repeat the sender's name above every bubble.
const isGroupConversation = computed(() => (props.participants || []).length > 2);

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

	// A settings jump decides where to land; do not fight it with a bottom pin.
	if (pendingJump.value) {
		await nextTick();
		tryPendingJump();
		initialized.value = true;
		return;
	}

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

	// A pending settings jump always wins over "follow the newest message".
	if (pendingJumpId && tryPendingJump()) {
		pendingPrependAdjust.value = null;
		return;
	}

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

// A jump requested while this conversation is already open.
watch(pendingJump, async () => {
	await nextTick();
	tryPendingJump();
});

onMounted(() => {
	// The list may already be rendered when a jump request arrives at mount.
	tryPendingJump();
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

			<div v-else-if="showErrorState" class="flex flex-1 flex-col items-center justify-center gap-2 px-6 text-center text-sm text-base-content/70">
				<LucideIcons name="alert-triangle" :size="32" class="text-error" />
				<span>{{ error }}</span>
				<button type="button" class="btn btn-sm btn-outline mt-1 gap-1" @click="emit('retry')">
					<LucideIcons name="refresh-cw" :size="14" />
					Try again
				</button>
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

				<!-- Each day owns its header so the previous date is pushed out
				     instead of stacking on top of the next one. -->
				<div
					v-for="group in groupedMessages"
					:key="group.key"
					class="chat-date-group"
					:data-date-group="group.key"
				>
					<div class="sticky top-0 z-2 flex justify-center py-1">
						<span class="bg-base-300 rounded-full px-3 py-1 text-[11px] font-medium shadow-sm">
							{{ group.label }}
						</span>
					</div>

					<MessageBubble
						v-for="(message, index) in group.messages"
						:key="message.id"
						:data-message-id="message.id"
						:message="message"
						:system="message.type === 'system'"
						:mine="Number(message.sender_id) === Number(currentUserId)"
						:show-avatar="index === group.messages.length - 1 || Number(group.messages[index + 1]?.sender_id) !== Number(message.sender_id)"
						:show-sender-name="isGroupConversation"
						:seen-avatars="seenAvatarsByMessageId.get(message.id) || []"
						:highlighted="highlightedMessageId === message.id"
						:show-seen-receipt="latestMessageIds.has(Number(message.id))"
						:selecting="selecting"
						:selected="selectedIds.map(Number).includes(Number(message.id))"
						@edit-message="onEditMessage"
						@delete-message="onDeleteMessage"
						@reply="onReplyMessage"
						@scroll-to-message="scrollToMessage"
						@selection-toggle="onSelectionToggle"
						@start-selection="onStartSelection"
						@select-message="onSelectMessage"
						@forward-message="onForwardMessage"
					/>
				</div>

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
