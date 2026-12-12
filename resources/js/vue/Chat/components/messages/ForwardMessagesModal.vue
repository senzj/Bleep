<script setup>
import { computed, ref, watch } from 'vue';
import LucideIcons from '../../../LucideIcons.vue';

const MAX_FORWARD_TARGETS = 23;

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
    conversations: {
        type: Array,
        default: () => [],
    },
    currentUserId: {
        type: Number,
        default: 0,
    },
    count: {
        type: Number,
        default: 0,
    },
    sending: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['close', 'submit']);

const selectedIds = ref([]);
const search = ref('');

watch(
    () => props.open,
    (open) => {
        if (open) {
            selectedIds.value = [];
            search.value = '';
        }
    },
);

const labelFor = (conversation) => {
    if (conversation?.title) return conversation.title;

    const other = (conversation?.participants || [])
        .find((participant) => Number(participant.id) !== Number(props.currentUserId));

    return other?.dname || other?.username || 'Conversation';
};

const filteredConversations = computed(() => {
    const keyword = search.value.trim().toLowerCase();
    if (!keyword) return props.conversations;

    return props.conversations.filter((conversation) => labelFor(conversation).toLowerCase().includes(keyword));
});

const isSelected = (id) => selectedIds.value.map(Number).includes(Number(id));

const toggle = (id) => {
    const numericId = Number(id);
    const index = selectedIds.value.findIndex((selected) => Number(selected) === numericId);

    if (index >= 0) {
        selectedIds.value.splice(index, 1);
        return;
    }

    if (selectedIds.value.length >= MAX_FORWARD_TARGETS) return;

    selectedIds.value.push(numericId);
};

const atLimit = computed(() => selectedIds.value.length >= MAX_FORWARD_TARGETS);
const canSubmit = computed(() => selectedIds.value.length > 0 && selectedIds.value.length <= MAX_FORWARD_TARGETS);

const submit = () => {
    if (!canSubmit.value || props.sending) return;
    emit('submit', [...selectedIds.value]);
};
</script>

<template>
    <div
        v-if="open"
        data-forward-messages
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
        @click.self="emit('close')"
    >
        <div class="flex max-h-[80vh] w-full max-w-md flex-col overflow-hidden rounded-2xl border border-base-300 bg-base-100 shadow-2xl">
            <header class="flex items-start justify-between gap-2 border-b border-base-300 px-4 py-3">
                <div>
                    <h3 class="font-semibold">Forward messages</h3>
                    <p class="text-xs text-base-content/70">
                        {{ count }} selected · up to {{ MAX_FORWARD_TARGETS }} chats
                    </p>
                </div>
                <button type="button" class="btn btn-ghost btn-sm btn-circle" aria-label="Close" @click="emit('close')">
                    <LucideIcons name="x" class="h-4 w-4" />
                </button>
            </header>

            <div class="border-b border-base-300 px-4 py-2">
                <input
                    v-model="search"
                    type="text"
                    class="input input-sm input-bordered w-full"
                    placeholder="Search chats"
                >
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto p-2">
                <p v-if="!filteredConversations.length" class="px-3 py-6 text-center text-sm text-base-content/70">
                    No chats found.
                </p>

                <button
                    v-for="conversation in filteredConversations"
                    :key="conversation.id"
                    type="button"
                    class="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-left transition hover:bg-base-200"
                    :class="{
                        'opacity-50': atLimit && !isSelected(conversation.id),
                    }"
                    :disabled="atLimit && !isSelected(conversation.id)"
                    @click="toggle(conversation.id)"
                >
                    <span
                        class="flex h-5 w-5 shrink-0 items-center justify-center rounded border"
                        :class="isSelected(conversation.id) ? 'border-primary bg-primary text-primary-content' : 'border-base-content/40'"
                    >
                        <LucideIcons v-if="isSelected(conversation.id)" name="check" class="h-3.5 w-3.5" />
                    </span>
                    <img
                        :src="conversation.avatar_url || '/images/avatar/default.jpg'"
                        alt=""
                        class="h-8 w-8 rounded-full object-cover"
                    >
                    <span class="min-w-0 flex-1 truncate text-sm">{{ labelFor(conversation) }}</span>
                </button>
            </div>

            <footer class="flex items-center justify-between gap-2 border-t border-base-300 px-4 py-3">
                <span class="text-xs text-base-content/70">
                    {{ selectedIds.length }} / {{ MAX_FORWARD_TARGETS }} selected
                </span>
                <button
                    type="button"
                    class="btn btn-primary btn-sm gap-1"
                    :disabled="!canSubmit || sending"
                    @click="submit"
                >
                    <span v-if="sending" class="loading loading-spinner loading-xs"></span>
                    <LucideIcons v-else name="forward" class="h-4 w-4" />
                    Forward
                </button>
            </footer>
        </div>
    </div>
</template>
