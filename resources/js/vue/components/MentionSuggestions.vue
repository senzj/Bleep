<script setup>
defineProps({
    open: {
        type: Boolean,
        default: false,
    },
    suggestions: {
        type: Array,
        default: () => [],
    },
    highlighted: {
        type: Number,
        default: 0,
    },
});

defineEmits(['choose']);
</script>

<template>
    <!-- The list floats above the composer, matching the chat mention picker. -->
    <ul
        v-if="open"
        class="absolute bottom-full left-0 z-40 mb-1 w-64 overflow-hidden rounded-lg border border-base-300 bg-base-100 py-1 shadow-lg"
        role="listbox"
        aria-label="Mention someone"
    >
        <li v-for="(user, index) in suggestions" :key="user.id">
            <button
                type="button"
                class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-sm"
                :class="index === highlighted ? 'bg-primary/10 text-primary' : 'hover:bg-base-200'"
                role="option"
                :aria-selected="index === highlighted"
                @mousedown.prevent="$emit('choose', user)"
            >
                <img
                    :src="user.profile_picture_url || '/images/avatar/default.jpg'"
                    alt=""
                    class="h-6 w-6 rounded-full object-cover"
                >
                <span class="min-w-0 flex-1 truncate">{{ user.dname || user.username }}</span>
                <span class="text-xs text-base-content/50">@{{ user.username }}</span>
            </button>
        </li>
    </ul>
</template>
