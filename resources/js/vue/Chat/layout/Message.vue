<script setup>
import { computed, ref, watch, watchEffect } from 'vue';
import MessageInput from '../components/input/MessageInput.vue';
import MessageList from '../components/messages/MessageList.vue';
import MessageSelectionBar from '../components/messages/MessageSelectionBar.vue';
import ForwardMessagesModal from '../components/messages/ForwardMessagesModal.vue';
import LucideIcons from '../../LucideIcons.vue';
import { useMessageStore } from '../store/useMessageStore';
import { activeThemeFor, setActiveTheme, themeStyle, useChatPreferences } from '../composables/useChatPreferences';

const emit = defineEmits(['go-back', 'open-settings']);

const store = useMessageStore();
const { displayName } = useChatPreferences();

// A draft in the settings panel wins over the saved conversation theme so the
// whole transcript previews it before the person presses Save.
const previewTheme = computed(() => store.state.themePreview || null);

const displayTheme = computed(() => activeThemeFor(
	store.activeConversation.value,
	store.state.personalTheme,
	previewTheme.value,
));

const chatSurfaceStyle = computed(() => themeStyle(displayTheme.value));

watchEffect(() => setActiveTheme(displayTheme.value));
const homeUrl = document.getElementById('chat-app')?.dataset.homeUrl || '/';

const leavingGroup = ref(false);
const leaveError = ref('');

const isGroupConversation = computed(() => Boolean(store.activeConversation.value?.is_group));

const hasLeftGroup = computed(() => {
	const conversation = store.activeConversation.value;
	return Boolean(conversation?.is_group && conversation?.has_left);
});

const handleLeaveGroup = async () => {
	const conversation = store.activeConversation.value;
	if (!conversation || leavingGroup.value) return;

	const confirmed = window.confirm(
		`Leave "${conversation.title || 'this group chat'}"? You can still read the history, but you will not be able to send messages.`
	);

	if (!confirmed) return;

	leavingGroup.value = true;
	leaveError.value = '';

	try {
		await store.leaveConversation(conversation.id);
	} catch (error) {
		leaveError.value = error?.response?.data?.message || 'Could not leave this group chat.';
	} finally {
		leavingGroup.value = false;
	}
};

const getOtherParticipant = (conversation) => {
	if (!conversation) return null;
	const participants = conversation.participants || [];
	return participants.find((participant) => Number(participant.id) !== Number(store.state.currentUserId)) || null;
};

const typingText = computed(() => {
	const names = store.typingUsers.value;
	if (!names.length) return '';

	if (names.length === 1) return `${names[0]} is typing...`;
	if (names.length === 2) return `${names[0]} and ${names[1]} are typing...`;
	return `${names.length} people are typing...`;
});

const headerAvatarUrl = computed(() => {
	const conversation = store.activeConversation.value;
	if (!conversation) return '/images/avatar/default.jpg';

	if (conversation.avatar_url) return conversation.avatar_url;

	const otherParticipant = getOtherParticipant(conversation);
	return otherParticipant?.profile_picture_url || '/images/avatar/default.jpg';
});

const formatActiveAgo = (isoString) => {
	if (!isoString) return 'Offline';

	const lastActive = new Date(isoString).getTime();
	if (Number.isNaN(lastActive)) return 'Offline';

	const diffSeconds = Math.max(0, Math.floor((Date.now() - lastActive) / 1000));
	if (diffSeconds < 60) return 'Just now';

	const diffMinutes = Math.floor(diffSeconds / 60);
	if (diffMinutes < 60) return `${diffMinutes}m ago`;

	const diffHours = Math.floor(diffMinutes / 60);
	if (diffHours < 24) return `${diffHours}h ago`;

	const diffDays = Math.floor(diffHours / 24);
	if (diffDays < 7) return `${diffDays}d ago`;

	// Anything older than a week reads as one bucket so the label never turns
	// into an awkward "31d ago".
	return '7d+';
};

const isOtherParticipantOnline = computed(() => {
	const conversation = store.activeConversation.value;
	if (!conversation || conversation.is_group) return false;

	const otherParticipant = getOtherParticipant(conversation);
	if (!otherParticipant) return false;

	const isPresenceOnline = store.onlineUsers.value.some((user) => Number(user.id) === Number(otherParticipant.id));
	return isPresenceOnline || Boolean(otherParticipant.is_online);
});

const headerStatusText = computed(() => {
	const conversation = store.activeConversation.value;
	if (!conversation) return '0 online';

	if (conversation.is_group) {
		return `${store.onlineUsers.value.length} online`;
	}

	const otherParticipant = getOtherParticipant(conversation);
	if (!otherParticipant) return 'Offline';

	if (isOtherParticipantOnline.value) return 'Online';

	return formatActiveAgo(otherParticipant.last_seen_at || otherParticipant.last_read_at);
});

const headerTitle = computed(() => {
	const conversation = store.activeConversation.value;
	if (!conversation) return 'Select a conversation';

	if (conversation.is_group) return conversation.title || 'Group Chat';

	const otherParticipant = getOtherParticipant(conversation);
	return displayName(otherParticipant, conversation.title) || 'Conversation';
});

const showOnlineIndicator = computed(() => isOtherParticipantOnline.value);

const activeConversationMeta = computed(() => {
	const conversationId = Number(store.state.activeConversationId || 0);
	if (!conversationId) {
		return {
			loaded: false,
			hasMore: false,
			loading: false,
			oldestMessageId: null,
			error: null,
		};
	}

	return store.state.messageMetaByConversation[conversationId] || {
		loaded: false,
		hasMore: false,
		loading: false,
		oldestMessageId: null,
		error: null,
	};
});

const handleLoadOlderMessages = async () => {
	const conversationId = Number(store.state.activeConversationId || 0);
	if (!conversationId) return;

	await store.fetchOlderMessages(conversationId);
};

const handleRetryMessages = async () => {
	const conversationId = Number(store.state.activeConversationId || 0);
	if (!conversationId) return;

	await store.fetchMessages(conversationId, { force: true });
};

const headerMenuOpen = ref(false);

const startMessageSelection = () => {
	headerMenuOpen.value = false;
	store.startMessageSelection();
};

const handleEditMessage = async (payload) => {
	await store.editMessage(payload);
};

const handleDeleteMessage = async (messageId) => {
	await store.deleteMessage(messageId);
};

const handleReplyMessage = (message) => {
	store.setReplyTo(message);
	window.dispatchEvent(new CustomEvent('chat:focus-composer'));
};

// ── Selection, forwarding and bulk delete ──
const forwardOpen = ref(false);
const forwardIds = ref([]);
const forwarding = ref(false);
const selectionNotice = ref('');

const selecting = computed(() => Boolean(store.state.selectionMode));
const selectedIds = computed(() => store.state.selectedMessageIds || []);
const selectedCount = computed(() => selectedIds.value.length);

const handleStartSelection = () => {
	store.startMessageSelection();
};

const handleToggleSelection = (messageId) => {
	if (!store.state.selectionMode) {
		store.startMessageSelection();
	}

	store.toggleMessageSelection(messageId);
};

const closeForward = () => {
	forwardOpen.value = false;
	forwardIds.value = [];
};

const openForwardForSelection = () => {
	forwardIds.value = selectedIds.value.map(Number);
	forwardOpen.value = true;
};

// Forwarding one message from its menu must not silently enter selection mode;
// otherwise cancelling the forward left a selected row behind.
const handleForwardMessage = (message) => {
	if (!message?.id) return;

	forwardIds.value = [Number(message.id)];
	forwardOpen.value = true;
};

const handleForwardSubmit = async (conversationIds) => {
	if (!forwardIds.value.length || !conversationIds.length) return;

	forwarding.value = true;
	selectionNotice.value = '';

	try {
		await store.forwardMessages({
			sourceConversationId: Number(store.state.activeConversationId),
			messageIds: forwardIds.value,
			conversationIds,
		});

		forwardOpen.value = false;
		forwardIds.value = [];
		selectionNotice.value = `Forwarded to ${conversationIds.length} chat${conversationIds.length === 1 ? '' : 's'}.`;
	} catch (error) {
		selectionNotice.value = error?.response?.data?.message || 'Could not forward those messages.';
	} finally {
		forwarding.value = false;
	}
};

const deleteSelectedMessages = async () => {
	const selected = new Set(selectedIds.value.map(Number));
	const deletable = store.activeMessages.value.filter((message) => selected.has(Number(message.id)) && message.can_delete);
	const skipped = store.activeMessages.value.filter((message) => selected.has(Number(message.id)) && !message.can_delete).length;

	if (!deletable.length) {
		selectionNotice.value = skipped
			? 'Only your own recent messages can be deleted.'
			: 'Select at least one message first.';
		return;
	}

	if (!window.confirm(`Delete ${deletable.length} selected message${deletable.length === 1 ? '' : 's'}?`)) {
		return;
	}

	for (const message of deletable) {
		await store.deleteMessage(message.id);
	}

	store.clearMessageSelection();
	selectionNotice.value = skipped
		? `Deleted ${deletable.length}; skipped ${skipped} you cannot delete.`
		: '';
};

const handleCancelSelection = () => {
	store.clearMessageSelection();
	closeForward();
	selectionNotice.value = '';
};

// Leaving a conversation abandons any in-progress selection so the next
// conversation never opens with invisible checkboxes.
watch(() => store.state.activeConversationId, () => {
	store.clearMessageSelection();
	closeForward();
	selectionNotice.value = '';
});
</script>

<template>
	<section class="chat-surface flex h-full min-h-0 min-w-0 flex-1 flex-col" :data-chat-bg="displayTheme.background.type" :style="chatSurfaceStyle">
		<header class="border-base-300 bg-base-100 sticky top-0 z-10 shrink-0 flex items-center justify-between border-b px-4 py-3">
			<div class="flex items-center gap-3">
				<button class="btn btn-ghost btn-sm btn-circle md:hidden" @click="emit('go-back')">
					<LucideIcons name="arrow-left" :size="18" />
				</button>

				<div class="relative">
					<img
						:src="headerAvatarUrl"
						:alt="`${headerTitle} avatar`"
						class="h-10 w-10 rounded-full object-cover"
					>
					<span
						v-if="showOnlineIndicator"
						class="absolute bottom-0 right-0 h-3.5 w-3.5 rounded-full border-2 border-base-100 bg-emerald-400"
					></span>
				</div>

				<div>
					<template v-if="selecting">
						<h3 class="font-semibold">
							{{ selectedCount }} selected
						</h3>
						<p class="text-base-content/70 text-xs">
							Tap messages to pick them
						</p>
					</template>
					<template v-else>
						<h3 class="font-semibold">
							{{ headerTitle }}
						</h3>
						<p
							class="mt-0.5 inline-flex w-fit items-center gap-1 rounded-full px-1.5 py-0.5 text-xs font-medium"
							:class="showOnlineIndicator
								? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'
								: 'bg-base-200/70 text-base-content/60'"
							data-chat-presence
						>
							<span
								v-if="showOnlineIndicator"
								class="h-1.5 w-1.5 rounded-full bg-emerald-400"
								aria-hidden="true"
							></span>
							{{ headerStatusText }}
						</p>
					</template>
				</div>
			</div>

			<div class="flex items-center gap-1">
				<a
					:href="homeUrl"
					class="btn btn-ghost btn-sm btn-circle md:hidden"
					aria-label="Back to bleeps"
					title="Back to bleeps"
				>
					<LucideIcons name="home" :size="18" />
				</a>

				<div v-if="!selecting" class="relative">
					<button
						type="button"
						data-chat-header-menu
						class="btn btn-ghost btn-sm btn-circle"
						aria-label="Conversation actions"
						title="Conversation actions"
						@click="headerMenuOpen = !headerMenuOpen"
					>
						<LucideIcons name="ellipsis-vertical" :size="18" />
					</button>

					<div
						v-if="headerMenuOpen"
						class="fixed inset-0 z-30"
						aria-hidden="true"
						@click="headerMenuOpen = false"
					></div>

					<div
						v-if="headerMenuOpen"
						class="absolute right-0 top-full z-40 mt-1 min-w-44 rounded-xl border border-base-300 bg-base-100 p-1 shadow-xl"
					>
						<button
							type="button"
							class="flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-left text-xs hover:bg-base-200"
							@click="startMessageSelection"
						>
							<LucideIcons name="square-check-big" class="h-3.5 w-3.5" />
							Select messages
						</button>
					</div>
				</div>

				<button
					v-if="store.activeConversation.value && !selecting"
					type="button"
					class="btn btn-ghost btn-sm btn-circle"
					aria-label="Chat settings"
					@click="emit('open-settings')"
				>
					<LucideIcons name="settings" :size="18" />
				</button>

				<button
					v-if="isGroupConversation && !hasLeftGroup && !selecting"
					type="button"
					class="btn btn-ghost btn-sm text-error"
					:disabled="leavingGroup"
					@click="handleLeaveGroup"
				>
					<span v-if="leavingGroup" class="loading loading-spinner loading-xs"></span>
					<LucideIcons v-else name="log-out" :size="16" />
					<span class="hidden sm:inline">Leave</span>
				</button>

				<button
					v-if="selecting"
					type="button"
					class="btn btn-ghost btn-sm font-semibold"
					@click="handleCancelSelection"
				>
					Cancel
				</button>
			</div>
		</header>

		<!-- :key remounts the list on every conversation switch, so it always
		     starts at the newest message instead of keeping the old scroll. -->
		<MessageList
			:key="store.state.activeConversationId"
			class="min-h-0 flex-1"
			:conversation-id="store.state.activeConversationId"
			:messages="store.activeMessages.value"
			:current-user-id="store.state.currentUserId"
			:loading="store.state.loadingMessages"
			:loaded="activeConversationMeta.loaded"
			:has-more="activeConversationMeta.hasMore"
			:loading-older="activeConversationMeta.loading && !!activeConversationMeta.oldestMessageId"
			:participants="store.activeConversation.value?.participants || []"
			:error="activeConversationMeta.error || ''"
			:selecting="selecting"
			:selected-ids="selectedIds"
			@load-older="handleLoadOlderMessages"
			@edit-message="handleEditMessage"
			@delete-message="handleDeleteMessage"
			@reply-message="handleReplyMessage"
			@retry="handleRetryMessages"
			@selection-toggle="handleToggleSelection"
			@start-selection="handleStartSelection"
			@select-message="handleToggleSelection"
			@forward-message="handleForwardMessage"
		/>

		<div class="bg-base-100 shrink-0">
			<p v-if="leaveError" class="border-base-300 border-t px-4 py-2 text-xs text-error">
				{{ leaveError }}
			</p>

			<p v-if="typingText && !hasLeftGroup && !selecting" class="border-base-300 border-t px-4 py-1.5 text-xs italic opacity-70">
				<span class="loading loading-dots loading-md mr-1"></span>
				{{ typingText }}
			</p>

			<p v-if="selectionNotice" class="border-base-300 border-t px-4 py-2 text-xs text-base-content/80">
				{{ selectionNotice }}
			</p>

			<MessageSelectionBar
				v-if="store.state.selectionMode"
				:count="selectedCount"
				@forward="openForwardForSelection"
				@delete="deleteSelectedMessages"
			/>

			<template v-if="!store.state.selectionMode">
				<div v-if="hasLeftGroup" class="border-base-300 border-t px-4 py-4 text-center">
					<p class="text-sm font-medium">You have left this Group chat</p>
					<p class="text-base-content/70 mt-1 text-xs">
						You can still read the history. Rejoin is not available yet.
					</p>
				</div>

				<MessageInput v-else />
			</template>
		</div>

		<ForwardMessagesModal
			:open="forwardOpen"
			:conversations="store.state.conversations || []"
			:current-user-id="store.state.currentUserId"
			:count="forwardIds.length"
			:sending="forwarding"
			@close="closeForward"
			@submit="handleForwardSubmit"
		/>
	</section>
</template>
