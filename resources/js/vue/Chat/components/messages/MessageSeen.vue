<script setup>
import { computed } from 'vue';
import LucideIcons from '../../../LucideIcons.vue';
import { useChatPreferences } from '../../composables/useChatPreferences';
import { useMessageStore } from '../../store/useMessageStore';

const props = defineProps({
    message: {
        type: Object,
        required: true,
    },
    seenAvatars: {
        type: Array,
        default: () => [],
    },
    mine: {
        type: Boolean,
        default: false,
    },
});

const store = useMessageStore();
const { displayName } = useChatPreferences();

// Show every reader by name. Only very large groups fall back to a +N tail.
const MAX_NAMES = 8;

const seenViewers = computed(() => {
    // The server list is the truth for this exact message. The fallback covers
    // optimistic messages that only carry a realtime reader push.
    const fromMessage = Array.isArray(props.message?.seen_by) ? props.message.seen_by : [];
    const source = fromMessage.length ? fromMessage : props.seenAvatars;

    const senderId = Number(props.message?.sender_id);
    const viewerId = Number(store.state.currentUserId);
    const seen = new Set();

    return source
        .map((person) => ({
            id: Number(person.id),
            profile_picture_url: person.profile_picture_url || null,
            dname: person.dname || null,
            username: person.username || null,
            last_read_at: person.read_at || person.last_read_at || null,
        }))
        .filter((person) => {
            if (!Number.isFinite(person.id)) return false;
            if (person.id === senderId || person.id === viewerId) return false;
            if (seen.has(person.id)) return false;
            seen.add(person.id);
            return true;
        });
});

const visibleViewers = computed(() => seenViewers.value.slice(0, MAX_NAMES));
const hiddenViewerCount = computed(() => Math.max(0, seenViewers.value.length - MAX_NAMES));

const namesOf = (people) => people
    .map((person) => displayName(person, person.username))
    .join(', ');

const readerNames = computed(() => {
    if (!seenViewers.value.length) return '';
    const names = namesOf(visibleViewers.value);
    return hiddenViewerCount.value ? `${names} +${hiddenViewerCount.value}` : names;
});

const allReaderNames = computed(() => namesOf(seenViewers.value));

// Delivery is the state between "sent" and "seen". The formatter mirrors it in
// delivered_to so groups can show the same double-check as a direct chat.
const deliveredPeople = computed(() => {
    const rows = Array.isArray(props.message?.delivered_to) ? props.message.delivered_to : [];
    const senderId = Number(props.message?.sender_id);
    const viewerId = Number(store.state.currentUserId);

    return rows
        .filter((person) => Number(person.id) !== senderId && Number(person.id) !== viewerId)
        .slice(0, MAX_NAMES);
});

const deliveredNames = computed(() => namesOf(deliveredPeople.value));

const receiptState = computed(() => {
    if (seenViewers.value.length) return 'seen';
    if (props.message?.status === 'seen') return 'seen';
    if (deliveredPeople.value.length || props.message?.status === 'delivered') return 'delivered';

    return 'sent';
});

const isSending = computed(() => ['sending', 'pending'].includes(props.message?.status));

const receiptTitle = computed(() => {
    if (seenViewers.value.length) return `Seen by ${allReaderNames.value}`;
    if (receiptState.value === 'seen') return 'Seen';
    if (receiptState.value === 'delivered') {
        return deliveredNames.value ? `Delivered to ${deliveredNames.value}` : 'Delivered';
    }

    return 'Sent';
});

const showReceipt = computed(() => seenViewers.value.length > 0 || (props.mine && !isSending.value));
</script>

<template>
    <!-- Sent: single check. Delivered: double check. Seen: the full list of
         readers. The receipt follows the newest message in the thread, not
         just the viewer's own last message. -->
    <Transition name="seen-drop" appear>
        <div
            v-if="showReceipt"
            class="chat-seen-receipt max-w-full text-[0.6875rem] font-medium leading-snug text-base-content/55"
            :title="receiptTitle"
        >
            <template v-if="seenViewers.length">
                <span class="break-words">
                    Seen by {{ readerNames }}
                </span>
            </template>

            <template v-else>
                <span class="inline-flex items-center gap-1">
                    <span>{{ receiptState === 'delivered' ? 'Delivered' : 'Sent' }}</span>
                    <LucideIcons
                        :name="receiptState === 'delivered' ? 'check-check' : 'check'"
                        class="h-3.5 w-3.5 shrink-0"
                    />
                </span>
            </template>
        </div>
    </Transition>
</template>
