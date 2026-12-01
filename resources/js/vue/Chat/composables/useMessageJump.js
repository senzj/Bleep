import { ref } from 'vue';

// A request to scroll to (and briefly highlight) one message. It survives the
// conversation switch and the transcript remount, so the settings panel can
// jump into a chat without knowing when the new list finishes rendering.
const pendingJump = ref(null);

export { pendingJump };

export const requestMessageJump = (messageId, conversationId) => {
    if (!messageId) return;

    pendingJump.value = {
        messageId: Number(messageId),
        conversationId: Number(conversationId || 0),
    };
};

export const consumeMessageJump = (conversationId) => {
    if (!pendingJump.value) return null;

    const { messageId, conversationId: target } = pendingJump.value;
    if (target && Number(target) !== Number(conversationId)) return null;

    pendingJump.value = null;

    return { messageId, conversationId: target };
};

export const useMessageJump = () => ({
    pendingJump,
    requestMessageJump,
    consumeMessageJump,
});
