<script setup>
import LucideIcons from '../../../LucideIcons.vue';

defineProps({
    messageId: {
        type: [Number, String],
        default: null,
    },
    isDeleted: {
        type: Boolean,
        default: false,
    },
    isPinned: {
        type: Boolean,
        default: false,
    },
    isForwarded: {
        type: Boolean,
        default: false,
    },
    mine: {
        type: Boolean,
        default: false,
    },
    canManageMessage: {
        type: Boolean,
        default: false,
    },
    canEdit: {
        type: Boolean,
        default: false,
    },
    canDelete: {
        type: Boolean,
        default: false,
    },
    showEmojiPicker: {
        type: Boolean,
        default: false,
    },
    showActionMenu: {
        type: Boolean,
        default: false,
    },
    quickEmojis: {
        type: Array,
        default: () => ['👍', '❤️', '😂', '😮', '😢', '🔥'],
    },
});

const emit = defineEmits([
    'toggle-emoji-picker',
    'open-reaction-picker',
    'react',
    'reply',
    'toggle-action-menu',
    'edit',
    'delete',
    'copy',
    'forward',
    'toggle-pin',
    'select',
]);
</script>

<template>
    <div
        v-if="!isDeleted"
        :data-chat-message-menu="messageId"
        class="absolute top-1/2 -translate-y-1/2 z-30 hidden md:flex items-center opacity-0 group-hover/msg:opacity-100 transition-opacity duration-150 gap-0.5 align-middle"
        :class="mine ? 'right-full mr-1' : 'left-full ml-1'"
    >
        <!-- Ellipsis menu - every message, with owner-only rows gated inside -->
        <div class="relative">
            <button
                type="button"
                class="p-1 rounded-full bg-base-content/10 hover:bg-base-content/20 transition-colors cursor-pointer"
                aria-label="More actions"
                title="More actions"
                @click.stop="emit('toggle-action-menu')"
            >
                <LucideIcons name="ellipsis-vertical" class="h-4 w-4 opacity-60" />
            </button>
            <div
                v-if="showActionMenu"
                class="absolute top-0 z-40 min-w-32 rounded-xl border border-base-300 bg-base-100 p-1 shadow-xl"
                :class="mine ? 'right-full mr-1' : 'left-full ml-1'"
            >
                <button type="button" class="flex w-full items-center gap-1.5 rounded-lg px-2 py-1.5 text-left text-xs hover:bg-base-200" @click="emit('copy')">
                    <LucideIcons name="copy" class="h-3.5 w-3.5" />
                    Copy
                </button>
                <button type="button" class="flex w-full items-center gap-1.5 rounded-lg px-2 py-1.5 text-left text-xs hover:bg-base-200" @click="emit('forward')">
                    <LucideIcons name="forward" class="h-3.5 w-3.5" />
                    Forward
                </button>
                <button type="button" class="flex w-full items-center gap-1.5 rounded-lg px-2 py-1.5 text-left text-xs hover:bg-base-200" @click="emit('toggle-pin')">
                    <LucideIcons :name="isPinned ? 'pin-off' : 'pin'" class="h-3.5 w-3.5" />
                    {{ isPinned ? 'Unpin' : 'Pin' }}
                </button>
                <button type="button" class="flex w-full items-center gap-1.5 rounded-lg px-2 py-1.5 text-left text-xs hover:bg-base-200" @click="emit('select')">
                    <LucideIcons name="square-check" class="h-3.5 w-3.5" />
                    Select messages
                </button>
                <div v-if="canEdit || canDelete" class="my-1 border-t border-base-300"></div>
                <button v-if="canEdit" type="button" class="flex w-full items-center gap-1.5 rounded-lg px-2 py-1.5 text-left text-xs hover:bg-base-200" @click="emit('edit')">
                    <LucideIcons name="pencil" class="h-3.5 w-3.5" />
                    Edit
                </button>
                <button v-if="canDelete" type="button" class="flex w-full items-center gap-1.5 rounded-lg px-2 py-1.5 text-left text-xs text-error hover:bg-base-200" @click="emit('delete')">
                    <LucideIcons name="trash-2" class="h-3.5 w-3.5" />
                    Delete
                </button>
            </div>
        </div>

        <!-- Reply -->
        <button
            type="button"
            class="p-1 rounded-full bg-base-content/10 hover:bg-base-content/20 transition-colors cursor-pointer"
            aria-label="Reply"
            title="Reply"
            @click.stop="emit('reply')"
        >
            <LucideIcons name="reply" class="h-4 w-4 opacity-60" />
        </button>

        <!-- Reaction -->
        <div class="relative">
            <button
                type="button"
                class="p-1 rounded-full bg-base-content/10 hover:bg-base-content/20 transition-colors cursor-pointer"
                aria-label="Add reaction"
                title="Add reaction"
                @click.stop="emit('toggle-emoji-picker')"
            >
                <LucideIcons name="smile" class="h-4 w-4 opacity-60" />
            </button>
            <!-- Desktop emoji picker dropdown -->
            <div
                v-if="showEmojiPicker"
                class="absolute bottom-full mb-1 z-50 flex items-center gap-1 rounded-xl border border-base-300 bg-base-100 p-1.5 shadow-xl"
                :class="mine ? 'right-0' : 'left-0'"
            >
                <button
                    v-for="emoji in quickEmojis"
                    :key="emoji"
                    type="button"
                    class="text-lg hover:scale-125 transition-transform px-0.5"
                    @click="emit('react', emoji)"
                >{{ emoji }}</button>
                <button
                    type="button"
                    class="ml-0.5 flex h-6 w-6 items-center justify-center rounded-full border border-base-300 text-base leading-none text-base-content/70 transition hover:bg-base-200"
                    aria-label="More reactions"
                    title="More reactions"
                    @click.stop="emit('open-reaction-picker')"
                >+</button>
            </div>
        </div>
    </div>
</template>
