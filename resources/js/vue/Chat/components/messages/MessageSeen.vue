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
    mine: {
        type: Boolean,
        default: false,
    },
});

const showSeenPopover = ref(false);

const visibleSeenBy = computed(() => props.seenAvatars.slice(0, 5));
const hiddenSeenBy = computed(() => props.seenAvatars.slice(5));

// "Seen 4m ago" instead of an absolute clock time: a read receipt is about how
// long ago the reader looked, not the exact minute.
const relativeAgo = (value) => {
    if (!value) return '';

    const then = new Date(value).getTime();
    if (Number.isNaN(then)) return '';

    const seconds = Math.max(0, Math.floor((Date.now() - then) / 1000));

    if (seconds < 45) return 'just now';
    if (seconds < 90) return '1m ago';
    if (seconds < 3600) return `${Math.round(seconds / 60)}m ago`;
    if (seconds < 5400) return '1h ago';
    if (seconds < 86400) return `${Math.round(seconds / 3600)}h ago`;
    if (seconds < 172800) return 'yesterday';

    return `${Math.round(seconds / 86400)}d ago`;
};

const seenAgoLabel = computed(() => {
    if (!visibleSeenBy.value.length) return '';

    const stamps = visibleSeenBy.value
        .map((person) => person.last_read_at)
        .filter(Boolean)
        .map((stamp) => new Date(stamp).getTime())
        .filter((stamp) => !Number.isNaN(stamp));

    if (!stamps.length) return 'Seen';

    return `Seen ${relativeAgo(new Date(Math.max(...stamps)).toISOString())}`;
});
</script>

<template>
    <!-- Only read receipts are shown; "delivered" is not a user-facing state. -->
    <Transition name="seen-drop" appear>
        <div
            v-if="visibleSeenBy.length"
            class="chat-seen-receipt flex items-center justify-end px-12 mb-1"
        >
            <span v-if="seenAgoLabel" class="mr-1.5 text-[0.625rem] opacity-50">
                {{ seenAgoLabel }}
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
                                <span class="opacity-70"> · {{ relativeAgo(person.last_read_at) }}</span>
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
                    class="absolute bottom-full mb-3 right-0 min-w-44 rounded-2xl border border-base-300 bg-base-100 p-2 shadow-xl z-50"
                >
                    <div class="absolute -bottom-2 right-2 h-0 w-0 border-l-[0.4375rem] border-l-transparent border-r-[0.4375rem] border-r-transparent border-t-8 border-t-base-300" />
                    <div class="absolute -bottom-2 right-2 h-0 w-0 border-l-[0.375rem] border-l-transparent border-r-[0.375rem] border-r-transparent border-t-[0.4375rem] border-t-base-100" />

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
                                {{ relativeAgo(person.last_read_at) }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </Transition>
</template>
