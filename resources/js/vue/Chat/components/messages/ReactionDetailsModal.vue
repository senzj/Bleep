<script setup>
import { computed } from 'vue';
import LucideIcons from '../../../LucideIcons.vue';
import { useMessageStore } from '../../store/useMessageStore';
import { useChatPreferences } from '../../composables/useChatPreferences';

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
    message: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['close', 'remove']);

const store = useMessageStore();
const { displayName } = useChatPreferences();

const senderName = computed(() => {
    const sender = props.message?.sender;
    return displayName(sender, sender?.username || 'Someone');
});

// The modal leads with what was reacted to, so the reader knows which message
// the list belongs to without scrolling back through the transcript.
const messageQuote = computed(() => {
    const body = String(props.message?.body || '').trim();
    if (body) return body;

    if (props.message?.shared_bleep) return 'Shared a bleep';

    const items = props.message?.media_items || [];
    if (items.some((item) => item?.media_kind === 'voice')) return 'Voice message';
    if (items.length) return 'Attachment';

    return 'Message';
});

const reactors = computed(() => {
    const reactions = Array.isArray(props.message?.reactions) ? props.message.reactions : [];

    return reactions
        .map((reaction) => {
            const userId = Number(reaction.user_id);
            const user = reaction.user || { id: reaction.user_id };

            return {
                id: reaction.id ?? `${reaction.user_id}-${reaction.emoji}`,
                emoji: reaction.emoji,
                userId,
                user,
                isMine: userId === Number(store.state.currentUserId),
                name: displayName(user, user.username || 'Someone'),
            };
        })
        .sort((a, b) => Number(b.isMine) - Number(a.isMine));
});

const close = () => emit('close');

const remove = (reactor) => {
    if (!reactor?.isMine) return;
    emit('remove', reactor.emoji);
};
</script>

<template>
    <Teleport to="body">
        <Transition name="reaction-details">
            <div
                v-if="open"
                class="modal modal-open z-[80]"
                role="dialog"
                aria-modal="true"
                aria-label="Reactions"
                data-reaction-details
                @click.self="close"
            >
                <div class="modal-box w-[calc(100%-2rem)] max-w-sm overflow-hidden p-0">
                    <div class="flex items-center justify-between gap-3 border-b border-base-300 px-4 py-3">
                        <h3 class="text-sm font-semibold">
                            Reactions
                        </h3>
                        <button
                            type="button"
                            class="btn btn-ghost btn-xs btn-circle"
                            aria-label="Close reactions"
                            @click="close"
                        >
                            <LucideIcons name="x" class="h-4 w-4" />
                        </button>
                    </div>

                    <div class="px-4 pt-4">
                        <div class="rounded-xl border border-base-300 bg-base-200/60 p-3">
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-base-content/50">
                                {{ senderName }}'s message
                            </p>
                            <p class="mt-1 line-clamp-3 break-words text-sm text-base-content/80">
                                {{ messageQuote }}
                            </p>
                        </div>
                    </div>

                    <ul v-if="reactors.length" class="max-h-64 space-y-1 overflow-y-auto px-2 py-3">
                        <li
                            v-for="reactor in reactors"
                            :key="reactor.id"
                            class="flex items-center gap-2.5 rounded-xl px-2 py-1.5 hover:bg-base-200/70"
                        >
                            <img
                                :src="reactor.user.profile_picture_url || '/images/avatar/default.jpg'"
                                :alt="`${reactor.name} avatar`"
                                class="h-8 w-8 shrink-0 rounded-full object-cover"
                            >
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium">
                                    {{ reactor.name }}
                                    <span v-if="reactor.isMine" class="text-base-content/50">(you)</span>
                                </p>
                            </div>
                            <span class="shrink-0 text-base leading-none" aria-hidden="true">{{ reactor.emoji }}</span>
                            <button
                                v-if="reactor.isMine"
                                type="button"
                                class="btn btn-ghost btn-xs gap-1 text-error"
                                aria-label="Remove your reaction"
                                @click="remove(reactor)"
                            >
                                <LucideIcons name="trash-2" class="h-3.5 w-3.5" />
                                Remove
                            </button>
                        </li>
                    </ul>

                    <p v-else class="px-4 py-6 text-center text-sm text-base-content/50">
                        No reactions yet.
                    </p>

                    <div class="border-t border-base-300 px-4 py-3">
                        <button type="button" class="btn btn-sm btn-block" @click="close">
                            Close
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.reaction-details-enter-active,
.reaction-details-leave-active {
    transition: opacity 0.16s ease;
}

.reaction-details-enter-active .modal-box,
.reaction-details-leave-active .modal-box {
    transition: transform 0.16s ease;
}

.reaction-details-enter-from,
.reaction-details-leave-to {
    opacity: 0;
}

.reaction-details-enter-from .modal-box,
.reaction-details-leave-to .modal-box {
    transform: translateY(8px) scale(0.97);
}

@media (prefers-reduced-motion: reduce) {
    .reaction-details-enter-active,
    .reaction-details-leave-active,
    .reaction-details-enter-active .modal-box,
    .reaction-details-leave-active .modal-box {
        transition: none;
    }
}
</style>
