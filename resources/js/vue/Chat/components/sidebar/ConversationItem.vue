<script setup>
import { computed } from 'vue';

const props = defineProps({
	conversation: {
		type: Object,
		required: true,
	},
	active: {
		type: Boolean,
		default: false,
	},
});

const preview = computed(() => {
	const last = props.conversation.last_message;
	if (!last) return 'No messages yet';
	if (last.is_deleted) return 'Message deleted';
	if (last.shared_bleep) return 'Sent a bleep post';
	if (last.media_kind === 'voice') return 'Voice message';
	if (last.media_kind === 'audio') return 'Audio file';
	if (last.media_kind === 'media' && !last.body) return 'Attachment';
	return last.body || 'Media';
});

const unreadCount = computed(() => Number(props.conversation.unread_count || 0));

const timeLabel = computed(() => {
	const value = props.conversation.last_message?.created_at;
	if (!value) return '';

	const date = new Date(value);
	if (Number.isNaN(date.getTime())) return '';

	const now = new Date();
	if (date.toDateString() === now.toDateString()) {
		return date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
	}

	return date.toLocaleDateString([], { month: 'short', day: 'numeric' });
});
</script>

<template>
	<button
		class="flex w-full items-start gap-3 rounded-lg border p-3 text-left transition"
		:class="active ? 'border-primary bg-base-200' : 'border-base-300 bg-base-100 hover:bg-base-200/60'"
	>
		<span class="min-w-0 flex-1">
			<span class="flex items-center gap-2">
				<span class="truncate text-sm" :class="unreadCount ? 'font-bold' : 'font-semibold'">
					{{ conversation.title }}
				</span>
				<span v-if="timeLabel" class="ml-auto shrink-0 text-[0.625rem] text-base-content/50">
					{{ timeLabel }}
				</span>
			</span>
			<span class="mt-0.5 block truncate text-xs" :class="unreadCount ? 'font-medium text-base-content' : 'text-base-content/70'">
				{{ preview }}
			</span>
		</span>

		<!-- Unread badge: a count, not just a dot, so busy threads are obvious. -->
		<span
			v-if="unreadCount"
			class="mt-1 flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-red-500 px-1.5 text-[0.625rem] font-bold text-white"
			:aria-label="`${unreadCount} unread message${unreadCount === 1 ? '' : 's'}`"
		>
			{{ unreadCount > 99 ? '99+' : unreadCount }}
		</span>
	</button>
</template>
