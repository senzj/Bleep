<script setup>
import { computed } from 'vue';
import { useMessageStore } from '../../store/useMessageStore';

const props = defineProps({
    message: {
        type: Object,
        required: true,
    },
    mine: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['open-details']);

const store = useMessageStore();

const groupedReactions = computed(() => {
    const reactions = props.message.reactions || [];
    const groups = {};
    reactions.forEach((r) => {
        if (!groups[r.emoji]) {
            groups[r.emoji] = { emoji: r.emoji, count: 0, users: [], userReacted: false };
        }
        groups[r.emoji].count++;
        groups[r.emoji].users.push(r.user || { id: r.user_id });
        if (Number(r.user_id) === Number(store.state.currentUserId)) {
            groups[r.emoji].userReacted = true;
        }
    });
    return Object.values(groups);
});
</script>

<template>
    <!-- Reactions only. The clock lives in MessageBubble so it can sit at the
         trailing edge after the seen receipt on own messages. -->
    <div
        v-if="groupedReactions.length"
        class="flex flex-wrap items-center gap-1.5"
        :class="mine ? 'justify-end' : 'justify-start'"
    >
        <button
            v-for="group in groupedReactions"
            :key="group.emoji"
            type="button"
            class="inline-flex items-center gap-0.5 rounded-full border px-1.5 py-0.5 text-xs shadow-sm transition duration-150 active:scale-95"
            :class="group.userReacted
                ? 'border-primary bg-primary text-primary-content'
                : 'border-base-content/20 bg-base-100 text-base-content hover:bg-base-200'"
            :aria-label="`${group.count} ${group.emoji} reaction${group.count === 1 ? '' : 's'}`"
            title="See who reacted"
            @click="emit('open-details', group.emoji)"
        >
            <span>{{ group.emoji }}</span>
            <span class="text-xs font-medium">{{ group.count }}</span>
        </button>
    </div>
</template>
