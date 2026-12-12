import { computed, nextTick, ref } from 'vue';

/**
 * Drives an "@" autocomplete for a plain `<textarea>` bound with v-model.
 *
 * The picker only manages its own state: the textarea owner keeps the text and
 * passes getters so choosing a suggestion writes through normal v-model flow.
 *
 * @param {{
 *   textareaRef: import('vue').Ref<HTMLTextAreaElement|null>,
 *   getValue: () => string,
 *   setValue: (value: string) => void,
 *   endpoint?: string,
 *   limit?: number,
 * }} options
 */
export function useMentionPicker({
    textareaRef,
    getValue,
    setValue,
    endpoint = '/api/mentions/suggest',
    limit = 6,
}) {
    const query = ref(null);
    const suggestions = ref([]);
    const highlighted = ref(0);
    const loading = ref(false);

    let requestId = 0;
    let debounce = null;

    const isOpen = computed(() => query.value !== null && suggestions.value.length > 0);

    const load = async (term) => {
        const current = requestId + 1;
        requestId = current;
        loading.value = true;

        try {
            const response = await fetch(`${endpoint}?q=${encodeURIComponent(term)}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                suggestions.value = [];
                return;
            }

            const data = await response.json();

            if (current !== requestId) {
                return;
            }

            suggestions.value = (data.data || []).slice(0, limit);
            highlighted.value = 0;
        } catch (error) {
            if (current === requestId) {
                suggestions.value = [];
            }
        } finally {
            if (current === requestId) {
                loading.value = false;
            }
        }
    };

    const detect = () => {
        const input = textareaRef.value;

        if (!input) {
            query.value = null;
            return;
        }

        const value = getValue();
        const caret = input.selectionStart ?? value.length;
        const match = value.slice(0, caret).match(/(^|\s)@([a-z0-9_.-]*)$/i);

        query.value = match ? match[2] : null;

        if (query.value === null) {
            suggestions.value = [];
            return;
        }

        window.clearTimeout(debounce);
        debounce = window.setTimeout(() => load(query.value), 120);
    };

    const choose = (user) => {
        const input = textareaRef.value;

        if (!input || !user) {
            return;
        }

        const value = getValue();
        const caret = input.selectionStart ?? value.length;
        const match = value.slice(0, caret).match(/@([a-z0-9_.-]*)$/i);
        const start = match ? caret - match[1].length - 1 : caret;
        const nextValue = `${value.slice(0, start)}@${user.username} ${value.slice(caret)}`;

        setValue(nextValue);
        query.value = null;
        suggestions.value = [];

        nextTick(() => {
            const position = start + user.username.length + 2;
            input.focus();
            input.setSelectionRange(position, position);
        });
    };

    const onKeydown = (event) => {
        if (!isOpen.value) {
            return false;
        }

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            highlighted.value = (highlighted.value + 1) % suggestions.value.length;
            return true;
        }

        if (event.key === 'ArrowUp') {
            event.preventDefault();
            highlighted.value = (highlighted.value - 1 + suggestions.value.length) % suggestions.value.length;
            return true;
        }

        if (event.key === 'Enter' || event.key === 'Tab') {
            event.preventDefault();
            choose(suggestions.value[highlighted.value]);
            return true;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            query.value = null;
            suggestions.value = [];
            return true;
        }

        return false;
    };

    const onBlur = () => {
        // Let a click on a suggestion land before the list disappears.
        window.setTimeout(() => {
            query.value = null;
        }, 120);
    };

    const close = () => {
        query.value = null;
        suggestions.value = [];
    };

    return {
        query,
        suggestions,
        highlighted,
        loading,
        isOpen,
        detect,
        choose,
        onKeydown,
        onBlur,
        close,
    };
}
