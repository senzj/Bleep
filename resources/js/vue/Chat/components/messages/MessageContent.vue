<script setup>
import { computed } from 'vue';
import MessageMedia from './MessageMedia.vue';
import { mentionSegments } from '../../../../utils/mentions.js';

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

// A shared bleep's body is the /s/{token} link. The card below already opens
// the post, so the raw link stays hidden.
const displayBody = computed(() => Boolean(props.message.body) && !props.message.shared_bleep);

// Split the plain-text body into text and @mention runs. No HTML is generated:
// each run is rendered as text or <strong>, so the body stays escaped.
const segments = computed(() => mentionSegments(props.message.body));
</script>

<template>
    <!-- Deleted message placeholder -->
    <div v-if="message.is_deleted" class="flex justify-center text-xs text-base-content/50 italic py-1">
        This message was deleted
    </div>

    <!-- Normal message content -->
    <template v-else>
        <p v-if="displayBody" class="text-sm wrap-break-word">
            <template v-for="(run, index) in segments" :key="index">
                <strong v-if="run.mention" class="font-semibold">{{ run.text }}</strong>
                <template v-else>{{ run.text }}</template>
            </template>
        </p>
        <MessageMedia :message="message" filter="voice" :mine="mine" />
    </template>
</template>
