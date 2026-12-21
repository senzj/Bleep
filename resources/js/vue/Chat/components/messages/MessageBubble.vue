<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import LucideIcons from '../../../LucideIcons.vue';
import MessageReply from './MessageReply.vue';
import MessageContent from './MessageContent.vue';
import MessageMedia from './MessageMedia.vue';
import SharedBleepCard from './SharedBleepCard.vue';
import MessageActions from './MessageActions.vue';
import MessageEdit from './MessageEdit.vue';
import MessageSeen from './MessageSeen.vue';
import { useMessageStore } from '../../store/useMessageStore';
import { useChatPreferences } from '../../composables/useChatPreferences';
import MessageFooter from './MessageFooter.vue';
import ReactionDetailsModal from './ReactionDetailsModal.vue';
import EmojiPickerModal from '../../../components/EmojiPickerModal.vue';
import { REACTION_OPTIONS } from '../../../components/reactionOptions';
import { copyMessageText } from '../../composables/messageClipboard';

const QUICK_EMOJIS = ['👍', '❤️', '😂', '😮', '😢', '🔥'];

const props = defineProps({
    message: {
        type: Object,
        required: true,
    },
    mine: {
        type: Boolean,
        default: false,
    },
    system: {
        type: Boolean,
        default: false,
    },
    seenAvatars: {
        type: Array,
        default: () => [],
    },
    showAvatar: {
        type: Boolean,
        default: true,
    },
    showSenderName: {
        type: Boolean,
        default: true,
    },
    highlighted: {
        type: Boolean,
        default: false,
    },
    showSeenReceipt: {
        type: Boolean,
        default: false,
    },
    selecting: {
        type: Boolean,
        default: false,
    },
    selected: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits([
    'edit-message',
    'delete-message',
    'reply',
    'react',
    'scroll-to-message',
    'forward-message',
    'select-message',
    'start-selection',
    'selection-toggle',
]);
const store = useMessageStore();
const { preferences, bubbleClass, displayName } = useChatPreferences();

const senderLabel = computed(() => displayName(props.message.sender, props.message.sender?.username || 'user'));

const systemText = computed(() => {
    switch (props.message.system_event) {
        case 'theme.personal':
            return `${senderLabel.value} changed their chat theme`;
        case 'theme.shared':
            return `${senderLabel.value} applied a new chat theme`;
        case 'theme.share':
            return `${senderLabel.value} shared their chat theme`;
        case 'conversation.avatar':
            return `${senderLabel.value} changed the chat photo`;
        default:
            return props.message.body || '';
    }
});

const showActionMenu = ref(false);
const showEmojiPicker = ref(false);
const pickerOpen = ref(false);
const copyNotice = ref('');
let copyNoticeTimer = null;
const editing = ref(false);
const editBody = ref('');
const editError = ref('');
const savingEdit = ref(false);
const editUploadProgress = ref(null);
const retainedMediaItems = ref([]);
const pendingMediaItems = ref([]);
let longPressTimer = null;

// ── Swipe-to-reply state ──
const swipeOffsetX = ref(0);
const isSwiping = ref(false);
let swipeStartX = 0;
let swipeStartY = 0;
let swipeDirection = null; // null | 'horizontal' | 'vertical'

const SWIPE_THRESHOLD = 60;
const MAX_SWIPE = 80;

const canEditMessage = computed(() =>
    props.mine && !props.message.is_deleted && props.message.can_edit !== false
);
const canDeleteMessage = computed(() =>
    props.mine && !props.message.is_deleted && props.message.can_delete !== false
);
const canManageMessage = computed(() => canEditMessage.value || canDeleteMessage.value);
const isDeleted = computed(() => props.message.is_deleted);
const hasEditMedia = computed(() => retainedMediaItems.value.length + pendingMediaItems.value.length > 0);

const displayBody = computed(() => Boolean(props.message.body) && !props.message.shared_bleep);

const messageTime = computed(() => {
    const date = new Date(props.message.created_at);
    if (Number.isNaN(date.getTime())) return '';

    return date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
});

const attachmentItems = computed(() => normalizeMessageMedia(props.message).filter((item) => item.media_kind !== 'voice'));
const hasAttachments = computed(() => Boolean(props.message.shared_bleep) || attachmentItems.value.length > 0);
const hasVoice = computed(() => normalizeMessageMedia(props.message).some((item) => item.media_kind === 'voice'));

// Text, voice notes and edit mode keep the bubble. A message made only of a
// bleep card, audio or a gallery gets no bubble at all, so the card can use
// the full message column.
const showsBubble = computed(() => displayBody.value || hasVoice.value || isDeleted.value || editing.value || !hasAttachments.value);

const normalizeMessageMedia = (message) => {
    if (Array.isArray(message?.media_items) && message.media_items.length) {
        return message.media_items.map((item) => ({
            id: item.id,
            media_path: item.media_path,
            media_url: item.media_url,
            media_type: item.media_type,
            media_kind: item.media_kind,
            media_duration: item.media_duration,
        }));
    }

    if (message?.media_path || message?.media_url) {
        return [{
            id: message.id ? `legacy-${message.id}` : null,
            media_path: message.media_path,
            media_url: message.media_url,
            media_type: message.media_type,
            media_kind: message.media_kind,
            media_duration: message.media_duration,
        }];
    }

    return [];
};

const revokePendingMediaPreviews = () => {
    pendingMediaItems.value.forEach((item) => {
        if (item.previewUrl) {
            URL.revokeObjectURL(item.previewUrl);
        }
    });
};

const resetInlineEditor = () => {
    editBody.value = props.message.body || '';
    editError.value = '';
    editUploadProgress.value = null;
    retainedMediaItems.value = normalizeMessageMedia(props.message);
    revokePendingMediaPreviews();
    pendingMediaItems.value = [];
};

const openInlineEditor = () => {
    if (!canEditMessage.value) return;

    closeActionMenu();
    editing.value = true;
    resetInlineEditor();
};

const cancelInlineEditor = () => {
    if (savingEdit.value) return;
    editing.value = false;
    resetInlineEditor();
};

const removeExistingMediaAt = (index) => {
    retainedMediaItems.value = retainedMediaItems.value.filter((_, i) => i !== index);
};

const removePendingMediaAt = (index) => {
    const item = pendingMediaItems.value[index];
    if (item?.previewUrl) {
        URL.revokeObjectURL(item.previewUrl);
    }

    pendingMediaItems.value = pendingMediaItems.value.filter((_, i) => i !== index);
};

const countImages = (items) => items.filter((item) => (item.media_type || item.file?.type || '').startsWith('image/')).length;
const countVideos = (items) => items.filter((item) => (item.media_type || item.file?.type || '').startsWith('video/')).length;

const pickEditMedia = () => {
    if (!editing.value || savingEdit.value) return;

    const input = document.createElement('input');
    input.type = 'file';
    input.accept = 'image/*,video/*,audio/*,.pdf';
    input.multiple = true;

    input.onchange = () => {
        const files = Array.from(input.files || []);
        if (!files.length) return;

        const nextItems = files.map((file) => ({
            file,
            mediaKind: file.type.startsWith('audio/') ? 'audio' : 'media',
            previewUrl: URL.createObjectURL(file),
            media_type: file.type,
        }));

        const existing = retainedMediaItems.value.map((item) => ({ media_type: item.media_type || '' }));
        const combined = [...existing, ...pendingMediaItems.value, ...nextItems];
        const imageCount = countImages(combined);
        const videoCount = countVideos(combined);

        if (imageCount > 10 || videoCount > 5) {
            nextItems.forEach((item) => {
                if (item.previewUrl) URL.revokeObjectURL(item.previewUrl);
            });
            editError.value = 'Maximum 10 images and 5 videos per message.';
            return;
        }

        editError.value = '';
        pendingMediaItems.value = [...pendingMediaItems.value, ...nextItems];
    };

    input.click();
};

const closeActionMenu = () => {
    showActionMenu.value = false;
    showEmojiPicker.value = false;
};

// Only one message may show a menu at a time.
const announceMenuOpen = () => {
    window.dispatchEvent(new CustomEvent('chat:close-message-menus', {
        detail: { messageId: Number(props.message.id) },
    }));
};

const onAnotherMenuOpened = (event) => {
    if (Number(event.detail?.messageId) === Number(props.message.id)) return;
    closeActionMenu();
};

const toggleActionMenu = () => {
    showActionMenu.value = !showActionMenu.value;
    if (showActionMenu.value) {
        showEmojiPicker.value = false;
        announceMenuOpen();
    }
};

// While selecting, a tap anywhere on the row toggles it instead of opening
// menus, reacting or following a link.
const onSelectionClick = (event) => {
    if (!props.selecting) return;
    event.preventDefault();
    event.stopPropagation();
    emit('selection-toggle', props.message.id);
};

const onPointerDown = (event) => {
    if (props.selecting) return;
    // Long press for mobile only (skip if mouse device)
    if (event.pointerType === 'mouse') return;
    if (isDeleted.value) return;

    clearTimeout(longPressTimer);
    longPressTimer = setTimeout(() => {
        showEmojiPicker.value = false;
        showActionMenu.value = true;
        announceMenuOpen();
    }, 450);
};

const cancelLongPress = () => {
    clearTimeout(longPressTimer);
    longPressTimer = null;
};

const handleEdit = () => {
    openInlineEditor();
};

const handleDelete = () => {
    if (!window.confirm('Delete this message?')) return;
    emit('delete-message', props.message.id);
    closeActionMenu();
};

const handleReply = () => {
    emit('reply', props.message);
    closeActionMenu();
};

const handleCopy = () => {
    // Start the clipboard write before closing the menu so the tap gesture is
    // still active, then report the result without holding the menu open.
    const pending = copyMessageText(props.message);

    closeActionMenu();
    clearTimeout(copyNoticeTimer);

    pending.then((copied) => {
        copyNotice.value = copied ? 'Copied' : 'Copy failed';
        clearTimeout(copyNoticeTimer);
        copyNoticeTimer = setTimeout(() => {
            copyNotice.value = '';
        }, 1600);
    });
};

const handleForward = () => {
    emit('forward-message', props.message);
    closeActionMenu();
};

const handleTogglePin = async () => {
    closeActionMenu();

    try {
        await store.toggleMessagePin(props.message.id, !props.message.is_pinned);
    } catch { /* keep the current state when the server rejects the change */ }
};

const handleSelect = () => {
    emit('start-selection');
    emit('select-message', props.message.id);
    closeActionMenu();
};

const handleQuickReact = async (emoji) => {
    closeActionMenu();
    await store.toggleReaction(props.message.id, emoji);
};

const reactionDetailsOpen = ref(false);

const hasReactions = computed(() => (
    Array.isArray(props.message.reactions) && props.message.reactions.length > 0
));

const openReactionDetails = () => {
    reactionDetailsOpen.value = true;
};

const removeReaction = async (emoji) => {
    await store.toggleReaction(props.message.id, emoji);
};

const toggleEmojiPicker = () => {
    showEmojiPicker.value = !showEmojiPicker.value;
    if (showEmojiPicker.value) {
        showActionMenu.value = false;
        announceMenuOpen();
    }
};

const openReactionPicker = () => {
    showActionMenu.value = false;
    showEmojiPicker.value = false;
    pickerOpen.value = true;
};

const handlePickerReact = async (reaction) => {
    pickerOpen.value = false;
    await handleQuickReact(reaction.emoji);
};

const onClickOutside = (event) => {
    if (!showActionMenu.value && !showEmojiPicker.value) return;

    // Clicks on this message's own menu or its trigger must reach the button.
    // Everything else — another message, the page, the composer — closes it.
    const menu = event.target.closest?.('[data-chat-message-menu]');
    if (menu && menu.dataset.chatMessageMenu === String(props.message.id)) return;

    closeActionMenu();
};

// ── Swipe-to-reply (touch only) ──
const onTouchStart = (event) => {
    if (props.selecting || isDeleted.value || editing.value) return;
    const touch = event.touches[0];
    swipeStartX = touch.clientX;
    swipeStartY = touch.clientY;
    swipeDirection = null;
    isSwiping.value = false;
};

const onTouchMove = (event) => {
    if (props.selecting || isDeleted.value || editing.value) return;
    const touch = event.touches[0];
    const dx = touch.clientX - swipeStartX;
    const dy = touch.clientY - swipeStartY;

    if (swipeDirection === null) {
        if (Math.abs(dx) > 8 || Math.abs(dy) > 8) {
            swipeDirection = Math.abs(dx) > Math.abs(dy) ? 'horizontal' : 'vertical';
        }
        return;
    }

    if (swipeDirection !== 'horizontal') return;

    // For mine: allow negative (right-to-left), for others: allow positive (left-to-right)
    if (props.mine) {
        const clamped = Math.max(-MAX_SWIPE, Math.min(0, dx));
        swipeOffsetX.value = clamped;
    } else {
        const clamped = Math.max(0, Math.min(MAX_SWIPE, dx));
        swipeOffsetX.value = clamped;
    }

    if (Math.abs(swipeOffsetX.value) > 10) {
        isSwiping.value = true;
    }
};

const onTouchEnd = () => {
    if (props.selecting) return;
    if (Math.abs(swipeOffsetX.value) >= SWIPE_THRESHOLD) {
        emit('reply', props.message);
    }
    swipeOffsetX.value = 0;
    isSwiping.value = false;
    swipeDirection = null;
};

const submitInlineEdit = async () => {
    if (savingEdit.value) return;

    const trimmedBody = String(editBody.value || '').trim();
    const retainedIds = retainedMediaItems.value
        .map((item) => Number(item.id))
        .filter((id) => Number.isFinite(id) && id > 0);

    if (!trimmedBody && !hasEditMedia.value) {
        editError.value = 'Message body or media is required.';
        return;
    }

    savingEdit.value = true;
    editError.value = '';

    try {
        const uploadedItems = [];
        const total = pendingMediaItems.value.length;

        for (let i = 0; i < total; i++) {
            const item = pendingMediaItems.value[i];
            const uploaded = await store.uploadMedia(item.file, item.mediaKind, (pct) => {
                editUploadProgress.value = Math.round(((i + pct / 100) / total) * 100);
            });
            uploadedItems.push(uploaded);
        }

        editUploadProgress.value = null;
        emit('edit-message', {
            messageId: props.message.id,
            body: trimmedBody || null,
            retainedMediaIds: retainedIds,
            newMediaItems: uploadedItems,
        });
        editing.value = false;
        resetInlineEditor();
    } catch {
        editError.value = 'Failed to update message.';
    } finally {
        savingEdit.value = false;
        editUploadProgress.value = null;
    }
};

onMounted(() => {
    document.addEventListener('pointerdown', onClickOutside);
    window.addEventListener('chat:close-message-menus', onAnotherMenuOpened);
});
onUnmounted(() => {
    cancelLongPress();
    clearTimeout(copyNoticeTimer);
    revokePendingMediaPreviews();
    document.removeEventListener('pointerdown', onClickOutside);
    window.removeEventListener('chat:close-message-menus', onAnotherMenuOpened);
});
</script>

<template>
    <div
        class="relative group/msg w-full min-w-0"
        :class="{ 'highlighted-message': highlighted, 'is-selected': selected, 'is-selecting': selecting }"
        :data-selection-toggle="selecting ? 'true' : null"
        @click.capture="onSelectionClick"
        @pointerdown="onPointerDown"
        @pointerup="cancelLongPress"
        @pointerleave="cancelLongPress"
        @pointercancel="cancelLongPress"
        @touchstart.passive="onTouchStart"
        @touchmove.passive="onTouchMove"
        @touchend.passive="onTouchEnd"
    >
        <!-- Selection marker. It sits at the row edge so it never covers the
             bubble or the media the person is trying to pick. -->
        <div
            v-if="selecting && !system"
            data-selection-marker
            class="pointer-events-none absolute inset-y-0 z-10 flex items-center"
            :class="mine ? 'right-0' : 'left-0'"
        >
            <span
                class="flex h-5 w-5 items-center justify-center rounded-full border shadow-sm"
                :class="selected ? 'border-primary bg-primary text-primary-content' : 'border-base-content/40 bg-base-100'"
            >
                <LucideIcons v-if="selected" name="check" class="h-3.5 w-3.5" />
            </span>
        </div>

        <!-- Typed system events read as a quiet centred notice. -->
        <div v-if="system" class="flex justify-center py-1">
            <span class="max-w-[85%] rounded-full bg-base-300/80 px-3 py-1 text-center text-[11px] font-medium text-base-content/70">
                {{ systemText }}
            </span>
        </div>

        <!-- Mobile long-press menu — reactions above, actions below. -->
        <div
            v-if="!system && showActionMenu"
            class="fixed inset-0 z-30 md:hidden"
            aria-hidden="true"
            @pointerdown.stop
            @click="closeActionMenu"
        ></div>

        <div
            v-if="!system && showActionMenu"
            :data-chat-message-menu="message.id"
            class="absolute z-40 flex flex-col gap-1 md:hidden"
            :class="mine ? 'right-4 bottom-full mb-1 items-end' : 'left-14 bottom-full mb-1 items-start'"
            @pointerdown.stop
        >
            <!-- Quick reactions float on their own, Messenger-style. -->
            <div class="flex w-max items-center gap-1 rounded-full border border-base-300 bg-base-100 px-1.5 py-1 shadow-xl">
                <button
                    v-for="emoji in QUICK_EMOJIS"
                    :key="emoji"
                    type="button"
                    class="text-lg hover:scale-125 transition-transform px-0.5"
                    @click="handleQuickReact(emoji)"
                >{{ emoji }}</button>
                <button
                    type="button"
                    class="ml-0.5 flex h-6 w-6 items-center justify-center rounded-full border border-base-300 text-base leading-none text-base-content/70 transition hover:bg-base-200"
                    aria-label="More reactions"
                    title="More reactions"
                    @click.stop="openReactionPicker"
                >+</button>
            </div>

            <!-- Actions sit in a separate card below the reactions. Mobile menus
                 are icon grids: every action is a large tap target, not a long
                 text list that pushes the bubble off-screen. -->
            <div class="grid grid-cols-4 gap-1 rounded-xl border border-base-300 bg-base-100 p-1.5 shadow-xl">
                <button type="button" class="flex flex-col items-center gap-0.5 rounded-lg px-1 py-1.5 text-[10px] hover:bg-base-200" @click="handleReply">
                    <LucideIcons name="reply" class="h-4 w-4" /> Reply
                </button>
                <button type="button" class="flex flex-col items-center gap-0.5 rounded-lg px-1 py-1.5 text-[10px] hover:bg-base-200" @click="handleCopy">
                    <LucideIcons name="copy" class="h-4 w-4" /> Copy
                </button>
                <button type="button" class="flex flex-col items-center gap-0.5 rounded-lg px-1 py-1.5 text-[10px] hover:bg-base-200" @click="handleForward">
                    <LucideIcons name="forward" class="h-4 w-4" /> Forward
                </button>
                <button type="button" class="flex flex-col items-center gap-0.5 rounded-lg px-1 py-1.5 text-[10px] hover:bg-base-200" @click="handleTogglePin">
                    <LucideIcons :name="message.is_pinned ? 'pin-off' : 'pin'" class="h-4 w-4" />
                    {{ message.is_pinned ? 'Unpin' : 'Pin' }}
                </button>
                <button type="button" class="flex flex-col items-center gap-0.5 rounded-lg px-1 py-1.5 text-[10px] hover:bg-base-200" @click="handleSelect">
                    <LucideIcons name="square-check" class="h-4 w-4" /> Select
                </button>
                <button v-if="canEditMessage" type="button" class="flex flex-col items-center gap-0.5 rounded-lg px-1 py-1.5 text-[10px] hover:bg-base-200" @click="handleEdit">
                    <LucideIcons name="pencil" class="h-4 w-4" /> Edit
                </button>
                <button v-if="canDeleteMessage" type="button" class="flex flex-col items-center gap-0.5 rounded-lg px-1 py-1.5 text-[10px] text-error hover:bg-base-200" @click="handleDelete">
                    <LucideIcons name="trash-2" class="h-4 w-4" /> Delete
                </button>
            </div>
        </div>

        <!-- Swipe wrapper for touch gestures -->
        <div
            v-if="!system"
            :style="{ transform: `translateX(${swipeOffsetX}px)`, transition: isSwiping ? 'none' : 'transform 0.2s ease' }"
        >
            <!-- Chat bubble -->
            <div class="chat w-full" :class="mine ? 'chat-end' : 'chat-start'">
                <div class="chat-image avatar">
                    <div class="h-10 w-10 overflow-hidden rounded-xl" :class="props.showAvatar ? '' : 'opacity-0'">
                        <img
                            v-if="props.showAvatar"
                            :src="message.sender?.profile_picture_url || '/images/avatar/default.jpg'"
                            :alt="`${message.sender?.username || 'user'} avatar`"
                            class="h-full w-full object-cover"
                        />
                    </div>
                </div>

                <div class="chat-header gap-3 flex items-center">
                    <span v-if="!mine && showSenderName && props.showAvatar" class="text-sm font-semibold">
                        {{ senderLabel }}
                    </span>
                </div>

                <!-- Reply preview stays outside the anchor so the action bar
                     lines up with the bubble/media, never with the quoted row. -->
                <div class="flex w-full min-w-0" :class="mine ? 'justify-end' : 'justify-start'">
                    <div
                        class="relative flex min-w-0 max-w-full flex-col"
                        :class="[
                            mine ? 'items-end' : 'items-start',
                            hasVoice ? 'w-[min(20rem,100%)]' : 'w-fit',
                            showsBubble && hasAttachments ? 'gap-3' : 'gap-1',
                        ]"
                    >
                        <!-- Reply preview above the message bubble (hidden if deleted) -->
                        <MessageReply
                            v-if="!isDeleted"
                            :message="message"
                            :mine="mine"
                            @scroll-to-message="(id) => emit('scroll-to-message', id)"
                        />

                        <!-- Pin and forward state sits above the bubble, out of
                             the way of the content itself. -->
                        <div
                            v-if="message.is_pinned || message.is_forwarded"
                            class="flex flex-wrap items-center gap-2 text-[11px] font-medium text-base-content/60"
                        >
                            <span v-if="message.is_pinned" data-message-pinned class="inline-flex items-center gap-1">
                                <LucideIcons name="pin" class="h-3 w-3" />
                                Pinned
                            </span>
                            <span v-if="message.is_forwarded" data-message-forwarded class="inline-flex items-center gap-1">
                                <LucideIcons name="forward" class="h-3 w-3" />
                                Forwarded
                            </span>
                        </div>

                        <!-- Actions anchor to this shrink-wrapped column, so
                             text, galleries, bleep cards, voice notes, audio and
                             video all show the bar beside the content. -->
                        <div
                            class="chat-message-anchor relative flex min-w-0 max-w-full flex-col"
                            :class="mine ? 'items-end' : 'items-start'"
                        >
                            <span
                                v-if="copyNotice"
                                class="pointer-events-none absolute -top-5 rounded-full bg-base-content/80 px-2 py-0.5 text-[10px] font-semibold text-base-100 shadow"
                            >
                                {{ copyNotice }}
                            </span>

                            <div v-if="showsBubble" class="chat-bubble relative max-w-full items-center gap-1" :class="[
                                hasVoice ? 'chat-bubble-voice w-full' : 'w-fit',
                                isDeleted ? 'chat-bubble-ghost' : bubbleClass(mine),
                                selected ? 'ring-2 ring-primary ring-offset-1 ring-offset-base-100' : '',
                                highlighted ? 'ring-2 ring-primary ring-offset-1 ring-offset-base-100' : '',
                            ]">
                                <!-- Inline editor -->
                                <MessageEdit
                                    v-if="editing"
                                    :editing="editing"
                                    :edit-body="editBody"
                                    :saving-edit="savingEdit"
                                    :retained-media-items="retainedMediaItems"
                                    :pending-media-items="pendingMediaItems"
                                    :edit-error="editError"
                                    :edit-upload-progress="editUploadProgress"
                                    @update:edit-body="editBody = $event"
                                    @remove-existing-media="removeExistingMediaAt"
                                    @remove-pending-media="removePendingMediaAt"
                                    @pick-media="pickEditMedia"
                                    @save="submitInlineEdit"
                                    @cancel="cancelInlineEditor"
                                />

                                <!-- Normal message content -->
                                <MessageContent
                                    v-else
                                    :message="message"
                                    :mine="mine"
                                />
                            </div>

                            <!-- Attachments stay outside the bubble so they can use
                                 the message column; the column above shrink-wraps
                                 them so actions sit directly beside the media. -->
                            <div
                                v-if="!isDeleted && !editing && hasAttachments"
                                class="chat-media max-w-[14rem] sm:max-w-[min(100%,28rem)]"
                            >
                                <SharedBleepCard v-if="message.shared_bleep" :bleep="message.shared_bleep" :mine="mine" />

                                <MessageMedia :message="message" filter="nonVoice" :mine="mine" />
                            </div>

                            <!-- One action bar for every message and media type. -->
                            <MessageActions
                                v-if="!isDeleted && !editing && !selecting"
                                :message-id="message.id"
                                :is-deleted="isDeleted"
                                :is-pinned="Boolean(message.is_pinned)"
                                :is-forwarded="Boolean(message.is_forwarded)"
                                :mine="mine"
                                :can-manage-message="canManageMessage"
                                :can-edit="canEditMessage"
                                :can-delete="canDeleteMessage"
                                :show-emoji-picker="showEmojiPicker"
                                :show-action-menu="showActionMenu"
                                :quick-emojis="QUICK_EMOJIS"
                                @toggle-emoji-picker="toggleEmojiPicker"
                                @open-reaction-picker="openReactionPicker"
                                @react="handleQuickReact"
                                @reply="handleReply"
                                @toggle-action-menu="toggleActionMenu"
                                @edit="handleEdit"
                                @delete="handleDelete"
                                @copy="handleCopy"
                                @forward="handleForward"
                                @toggle-pin="handleTogglePin"
                                @select="handleSelect"
                            />

                            <!-- Reactions overlay the bottom edge so a new
                                 reaction never adds a row and pushes the
                                 bubble upward. They always trail the message so
                                 the counts read in the same place every time. -->
                            <div
                                v-if="!isDeleted && !editing && !selecting"
                                class="pointer-events-none absolute inset-x-0 bottom-0 z-20 flex translate-y-[85%] justify-end pr-1"
                            >
                                <div class="pointer-events-auto">
                                    <MessageFooter
                                        :message="message"
                                        :mine="mine"
                                        @open-details="openReactionDetails"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div
                    class="chat-footer flex w-full flex-wrap items-center gap-2"
                    :class="[mine ? 'justify-end' : 'justify-start', hasReactions ? 'mt-6' : 'mt-1']"
                >
                    <div class="flex flex-nowrap items-center gap-1">
                        <time class="text-[11px] opacity-70 shrink-0">{{ messageTime }}</time>
                        <span v-if="message.edited_at" class="text-[11px] opacity-50 shrink-0">|</span>
                        <span v-if="message.edited_at" class="text-[11px] opacity-50 shrink-0">edited</span>
                    </div>
                </div>

                <!-- The receipt always trails the newest message in the thread,
                     never only the reader's own last bubble. -->
                <div
                    v-if="showSeenReceipt && !isDeleted"
                    class="chat-receipt-row mt-1 flex w-full"
                    :class="mine ? 'justify-end' : 'justify-start'"
                >
                    <MessageSeen
                        :message="message"
                        :seen-avatars="seenAvatars"
                        :mine="mine"
                    />
                </div>
            </div>
        </div>

        <!-- Swipe reply indicator -->
        <div
            v-if="Math.abs(swipeOffsetX) > 10"
            class="absolute top-1/2 -translate-y-1/2 transition-opacity"
            :class="mine ? 'right-2' : 'left-2'"
            :style="{ opacity: Math.min(1, Math.abs(swipeOffsetX) / SWIPE_THRESHOLD) }"
        >
            <LucideIcons name="reply" class="h-5 w-5 text-primary" />
        </div>

        <EmojiPickerModal
            :open="pickerOpen"
            title="Add a reaction"
            :options="REACTION_OPTIONS"
            @select="handlePickerReact"
            @close="pickerOpen = false"
        />

        <ReactionDetailsModal
            :open="reactionDetailsOpen"
            :message="message"
            @close="reactionDetailsOpen = false"
            @remove="removeReaction"
        />
    </div>
</template>
