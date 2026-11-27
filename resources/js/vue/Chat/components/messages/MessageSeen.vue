<script setup>
import { computed, ref } from 'vue';

const props = defineProps({
    message: {
        type: Object,
        required: true,
    },
    seenAvatars: {
        type: Array,
        default: () => [],
    },
    deliveredAvatars: {
        type: Array,
        default: () => [],
    },
    mine: {
        type: Boolean,
        default: false,
    },
});

const showSeenPopover = ref(false);
const showDeliveredPopover = ref(false);

const visibleSeenBy = computed(() => props.seenAvatars.slice(0, 5));
const hiddenSeenBy = computed(() => props.seenAvatars.slice(4));

// A seen receipt is stronger than a delivered one, so delivered avatars only
// render for messages nobody has opened yet.
const deliveredOnly = computed(() =>
    props.seenAvatars.length ? [] : props.deliveredAvatars,
);
const visibleDeliveredBy = computed(() => deliveredOnly.value.slice(0, 5));
const hiddenDeliveredBy = computed(() => deliveredOnly.value.slice(4));

const messageStatus = computed(() => {
    if (!props.mine) return null;
    if (props.seenAvatars.length >= 1) return 'seen';
    if (deliveredOnly.value.length >= 1) return 'delivered';
    if (props.message.status === 'delivered') return 'delivered';
    if (props.message.status === 'seen') return 'seen';
    return 'sent';
});

const statusLabel = computed(() => {
    if (!props.mine) return '';
    if (messageStatus.value === 'seen') {
        return '';
    }
    if (messageStatus.value === 'delivered') return 'Delivered';
    if (messageStatus.value === 'sent') return 'Sent';
    return '';
});

const hasReceipts = computed(
    () => props.seenAvatars.length >= 1 || deliveredOnly.value.length >= 1,
);

const formatTime = (value) => {
    if (!value) return '';

    return new Date(value).toLocaleTimeString([], {
        hour: '2-digit',
        minute: '2-digit',
    });
};
</script>

<template>
    <div
        v-if="(mine && statusLabel) || hasReceipts"
        class="flex items-center px-12 mb-1"
        :class="mine ? 'justify-end' : 'justify-end ml-5'"
    >
        <span v-if="statusLabel" class="text-[0.625rem] opacity-50 mr-1.5">
            {{ statusLabel }}
        </span>

        <div v-for="(person, index) in visibleSeenBy"
            :key="`seen-${person.id}`"
            class="relative group"
            :class="index > 0 ? 'ml-0.5' : ''">

            <img :src="person.profile_picture_url || '/images/avatar/default.jpg'"
                :alt="person.dname || person.username"
                class="h-4.5 w-4.5 rounded-full object-cover ring-2 ring-base-200 cursor-default"
            />

            <div class="absolute bottom-full mb-1.5 left-1/2 -translate-x-1/2 z-50 pointer-events-none opacity-0 group-hover:opacity-100 transition-opacity duration-150 whitespace-nowrap">

                <div class="bg-base-content text-base-100 text-[0.625rem] rounded-lg px-2 py-1 shadow-lg">
                    <p class="font-semibold">
                        {{ person.dname || person.username }}
                        <template v-if="person.last_read_at">
                            <span class="opacity-70"> seen at {{ formatTime(person.last_read_at) }}</span>
                        </template>
                    </p>
                </div>

                <div class="absolute top-full left-1/2 -translate-x-1/2 h-0 w-0 border-l-4 border-l-transparent border-r-4 border-r-transparent border-t-4 border-t-base-content"></div>
            </div>
        </div>

        <div v-for="(person, index) in visibleDeliveredBy"
            :key="`delivered-${person.id}`"
            class="relative group"
            :class="(index > 0 || visibleSeenBy.length) ? 'ml-0.5' : ''">

            <img :src="person.profile_picture_url || '/images/avatar/default.jpg'"
                :alt="person.dname || person.username"
                class="h-4.5 w-4.5 rounded-full object-cover opacity-60 ring-2 ring-base-300 cursor-default"
            />

            <div class="absolute bottom-full mb-1.5 left-1/2 -translate-x-1/2 z-50 pointer-events-none opacity-0 group-hover:opacity-100 transition-opacity duration-150 whitespace-nowrap">

                <div class="bg-base-content text-base-100 text-[0.625rem] rounded-lg px-2 py-1 shadow-lg">
                    <p class="font-semibold">
                        {{ person.dname || person.username }}
                        <template v-if="person.delivered_at">
                            <span class="opacity-70"> delivered at {{ formatTime(person.delivered_at) }}</span>
                        </template>
                    </p>
                </div>

                <div class="absolute top-full left-1/2 -translate-x-1/2 h-0 w-0 border-l-4 border-l-transparent border-r-4 border-r-transparent border-t-4 border-t-base-content"></div>
            </div>
        </div>

        <div v-if="hiddenSeenBy.length" class="relative -ml-0.5">
            <button
                class="h-4.5 w-4.5 rounded-full bg-base-300 text-[0.5rem] font-bold flex items-center justify-center ring-2 ring-base-200 cursor-pointer hover:bg-base-200"
                @click.stop="showSeenPopover = !showSeenPopover"
            >
                +{{ hiddenSeenBy.length }}
            </button>

            <Teleport to="body">
                <div v-if="showSeenPopover" class="fixed inset-0 z-40" @click="showSeenPopover = false"></div>
            </Teleport>

            <div
                v-if="showSeenPopover"
                class="absolute bottom-full mb-3 min-w-44 rounded-2xl border border-base-300 bg-base-100 p-2 shadow-xl z-50"
                :class="mine ? 'right-0' : 'left-0'"
            >
                <div class="absolute -bottom-2 h-0 w-0 border-l-[0.4375rem] border-l-transparent border-r-[0.4375rem] border-r-transparent border-t-8 border-t-base-300" :class="mine ? 'right-2' : 'left-2'" />
                <div class="absolute -bottom-2 h-0 w-0 border-l-[0.375rem] border-l-transparent border-r-[0.375rem] border-r-transparent border-t-[0.4375rem] border-t-base-100" :class="mine ? 'right-2' : 'left-2'" />

                <p class="mb-1 px-1 text-[0.625rem] font-semibold opacity-50">
                    Seen by
                </p>

                <div v-for="person in hiddenSeenBy"
                    :key="person.id"
                    class="flex items-center gap-2 rounded-lg px-1 py-1 hover:bg-base-200"
                >
                    <img :src="person.profile_picture_url || '/images/avatar/default.jpg'" class="h-5 w-5 shrink-0 rounded-full object-cover" />
                    <div class="flex flex-col min-w-0">
                        <span class="max-w-28 truncate text-xs font-medium">{{ person.dname || person.username }}</span>
                        <span v-if="person.last_read_at" class="text-[0.625rem] opacity-60">
                            {{ formatTime(person.last_read_at) }}
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <div v-if="hiddenDeliveredBy.length" class="relative -ml-0.5">
            <button
                class="h-4.5 w-4.5 rounded-full bg-base-300 text-[0.5rem] font-bold flex items-center justify-center opacity-70 ring-2 ring-base-300 cursor-pointer hover:opacity-100"
                @click.stop="showDeliveredPopover = !showDeliveredPopover"
            >
                +{{ hiddenDeliveredBy.length }}
            </button>

            <Teleport to="body">
                <div v-if="showDeliveredPopover" class="fixed inset-0 z-40" @click="showDeliveredPopover = false"></div>
            </Teleport>

            <div
                v-if="showDeliveredPopover"
                class="absolute bottom-full mb-3 min-w-44 rounded-2xl border border-base-300 bg-base-100 p-2 shadow-xl z-50"
                :class="mine ? 'right-0' : 'left-0'"
            >
                <div class="absolute -bottom-2 h-0 w-0 border-l-[0.4375rem] border-l-transparent border-r-[0.4375rem] border-r-transparent border-t-8 border-t-base-300" :class="mine ? 'right-2' : 'left-2'" />
                <div class="absolute -bottom-2 h-0 w-0 border-l-[0.375rem] border-l-transparent border-r-[0.375rem] border-r-transparent border-t-[0.4375rem] border-t-base-100" :class="mine ? 'right-2' : 'left-2'" />

                <p class="mb-1 px-1 text-[0.625rem] font-semibold opacity-50">
                    Delivered to
                </p>

                <div v-for="person in hiddenDeliveredBy"
                    :key="person.id"
                    class="flex items-center gap-2 rounded-lg px-1 py-1 hover:bg-base-200"
                >
                    <img :src="person.profile_picture_url || '/images/avatar/default.jpg'" class="h-5 w-5 shrink-0 rounded-full object-cover opacity-70" />
                    <div class="flex flex-col min-w-0">
                        <span class="max-w-28 truncate text-xs font-medium">{{ person.dname || person.username }}</span>
                        <span v-if="person.delivered_at" class="text-[0.625rem] opacity-60">
                            {{ formatTime(person.delivered_at) }}
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
