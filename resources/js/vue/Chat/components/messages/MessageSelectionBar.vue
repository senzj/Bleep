<script setup>
import LucideIcons from '../../../LucideIcons.vue';

defineProps({
    count: {
        type: Number,
        default: 0,
    },
});

defineEmits(['forward', 'delete']);
</script>

<template>
    <!-- Selection actions are the only thing at the bottom: two big targets.
         Cancel lives in the conversation header so the bar stays action-only. -->
    <div
        data-message-selection-bar
        class="flex items-stretch gap-2 border-t border-base-300 bg-base-100 px-3 py-2"
    >
        <button
            type="button"
            class="flex flex-1 items-center justify-center gap-2 rounded-xl py-2 text-sm font-semibold transition hover:bg-base-200 disabled:opacity-40"
            :disabled="count === 0"
            @click="$emit('forward')"
        >
            <LucideIcons name="forward" class="h-5 w-5" />
            <span class="hidden sm:inline">Forward</span>
        </button>
        <button
            type="button"
            class="flex flex-1 items-center justify-center gap-2 rounded-xl py-2 text-sm font-semibold text-error transition hover:bg-error/10 disabled:opacity-40"
            :disabled="count === 0"
            @click="$emit('delete')"
        >
            <LucideIcons name="trash-2" class="h-5 w-5" />
            <span class="hidden sm:inline">Delete</span>
        </button>
    </div>
</template>
