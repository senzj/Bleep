<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import LucideIcons from '../LucideIcons.vue';

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
    title: {
        type: String,
        default: 'Add a reaction',
    },
    options: {
        type: Array,
        default: () => [],
    },
    selected: {
        type: String,
        default: null,
    },
});

const emit = defineEmits(['select', 'close']);

const query = ref('');
const searchRef = ref(null);

watch(() => props.open, (open) => {
    if (!open) return;

    query.value = '';
    nextTick(() => searchRef.value?.focus?.());
});

const filteredOptions = computed(() => {
    const needle = query.value.trim().toLowerCase();

    if (!needle) return props.options;

    return props.options.filter((option) => [
        option.emoji,
        option.label,
        option.key,
        option.keywords,
    ].some((value) => String(value ?? '').toLowerCase().includes(needle)));
});

const close = () => emit('close');

const choose = (option) => {
    emit('select', option);
    close();
};
</script>

<template>
    <Teleport to="body">
        <Transition name="emoji-picker">
            <div
                v-if="open"
                class="modal modal-open z-[80]"
                role="dialog"
                aria-modal="true"
                :aria-label="title"
                data-emoji-picker
                @click.self="close"
            >
                <div class="modal-box w-[calc(100%-2rem)] max-w-md overflow-hidden p-0">
                    <div class="flex items-center justify-between gap-3 border-b border-base-300 px-4 py-3">
                        <h3 class="text-sm font-semibold">{{ title }}</h3>
                        <button
                            type="button"
                            class="btn btn-ghost btn-xs btn-circle"
                            aria-label="Close reaction picker"
                            @click="close"
                        >
                            <LucideIcons name="x" class="h-4 w-4" />
                        </button>
                    </div>

                    <div class="p-4">
                        <label class="input input-bordered flex items-center gap-2">
                            <LucideIcons name="search" class="h-4 w-4 opacity-50" />
                            <input
                                ref="searchRef"
                                v-model="query"
                                type="search"
                                class="grow"
                                placeholder="Search reactions"
                                aria-label="Search reactions"
                                @keydown.esc.prevent="close"
                            >
                        </label>

                        <div
                            v-if="filteredOptions.length"
                            class="mt-4 grid max-h-64 grid-cols-3 gap-2 overflow-y-auto pr-1 sm:grid-cols-4"
                        >
                            <button
                                v-for="option in filteredOptions"
                                :key="option.key || option.emoji"
                                type="button"
                                class="flex min-w-0 flex-col items-center gap-1 rounded-xl border p-2 transition hover:bg-base-200 active:scale-95"
                                :class="selected === (option.key || option.emoji)
                                    ? 'border-primary bg-primary/10'
                                    : 'border-base-300 bg-base-100'"
                                :aria-label="option.label ? `${option.label} (${option.emoji})` : option.emoji"
                                @click="choose(option)"
                            >
                                <span class="text-2xl leading-none" aria-hidden="true">{{ option.emoji }}</span>
                                <span v-if="option.label" class="w-full truncate text-center text-[0.625rem] font-medium text-base-content/60">
                                    {{ option.label }}
                                </span>
                            </button>
                        </div>

                        <p v-else class="py-8 text-center text-sm text-base-content/50">
                            No reactions match "{{ query }}".
                        </p>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.emoji-picker-enter-active,
.emoji-picker-leave-active {
    transition: opacity 0.16s ease;
}

.emoji-picker-enter-active .modal-box,
.emoji-picker-leave-active .modal-box {
    transition: transform 0.16s ease;
}

.emoji-picker-enter-from,
.emoji-picker-leave-to {
    opacity: 0;
}

.emoji-picker-enter-from .modal-box,
.emoji-picker-leave-to .modal-box {
    transform: translateY(8px) scale(0.97);
}

@media (prefers-reduced-motion: reduce) {
    .emoji-picker-enter-active,
    .emoji-picker-leave-active,
    .emoji-picker-enter-active .modal-box,
    .emoji-picker-leave-active .modal-box {
        transition: none;
    }
}
</style>
