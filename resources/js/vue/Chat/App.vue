<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import Message from './layout/Message.vue';
import Nav from './layout/Nav.vue';
import CreateGroupChat from './components/modals/CreateGroupChat.vue';
import ChatSettings from './components/settings/ChatSettings.vue';
import { useMessageStore } from './store/useMessageStore';
import { requestMessageJump } from './composables/useMessageJump';

const store = useMessageStore();

// The server already knows whether the URL points at a conversation, so the
// mobile pane starts on the right side instead of flashing the list first.
const initialView = document.body.dataset.chatView === 'chat' ? 'chat' : 'nav';
const mobileView = ref(initialView);
const showCreateGroup = ref(false);
const settingsOpen = ref(false);
const settingsInitialTab = ref('settings');

watch(mobileView, (view) => {
    // Blade keeps the menu FAB out of a conversation; the list keeps it.
    document.body.dataset.chatView = view;
}, { immediate: true });

const gridClass = computed(() => {
    if (settingsOpen.value) {
        return 'grid-cols-1 md:grid-cols-[340px_1fr] lg:grid-cols-[300px_1fr_320px] xl:grid-cols-[340px_1fr_340px]';
    }

    return 'grid-cols-1 md:grid-cols-[360px_1fr]';
});

const activeConversation = computed(() => store.activeConversation.value);

const openChat = () => {
    mobileView.value = 'chat';
};

const goBackToNav = () => {
    // Only step back when this entry was pushed from the chat list; otherwise
    // browser history would leave the chat page entirely (direct link load).
    if (window.history.state?.fromChatList) {
        window.history.back();
        return;
    }

    mobileView.value = 'nav';
    window.history.replaceState({}, '', '/chat');
};

// Jump from a settings gallery/search result to the original message. The
// settings panel stays open; only the transcript moves and highlights.
const onJumpToMessage = async ({ messageId, conversationId } = {}) => {
    if (!messageId) return;

    if (conversationId && Number(conversationId) !== Number(store.state.activeConversationId)) {
        await store.selectConversation(Number(conversationId), { historyMode: 'replace' });
        openChat();
        await nextTick();
    }

    requestMessageJump(messageId, conversationId);
};

const onPopState = () => {
    handleUrlNavigation(true);
};

onMounted(async () => {
    const root = document.getElementById('chat-app');
    const currentUserId = Number(root?.dataset.userId || 0);
    const currentUsername = root?.dataset.username || 'You';
    const sendSound = root?.dataset.sendSound || null;
    const receiveSound = root?.dataset.receiveSound || null;

    if (currentUserId) {
        await store.init({ currentUserId, currentUsername, sendSound, receiveSound });
    }

    // Handle URL-based conversation selection
    await handleUrlNavigation();

    // Listen for browser back/forward navigation
    window.addEventListener('popstate', onPopState);
});

onBeforeUnmount(() => {
    window.removeEventListener('popstate', onPopState);
});

// Extract conversation ID from URL path or user_id from query parameter
const handleUrlNavigation = async (isPopState = false) => {
    const path = window.location.pathname;
    const searchParams = new URLSearchParams(window.location.search);

    // Check for direct conversation ID in URL path (/chat/123)
    const pathMatch = path.match(/\/chat\/(\d+)$/);
    if (pathMatch && pathMatch[1]) {
        const conversationId = Number(pathMatch[1]);
        const messageId = Number(searchParams.get('message') || 0);
        // The URL already points here, so replace the entry instead of pushing a copy.
        await store.selectConversation(conversationId, { historyMode: 'replace' });
        mobileView.value = 'chat';

        if (messageId) {
            await nextTick();
            requestMessageJump(messageId, conversationId);
        }

        return;
    }

    // Check for user_id query parameter (/chat?user_id=123)
    const userId = searchParams.get('user_id');
    if (userId) {
        try {
            const conversationId = await store.createDirectConversation(Number(userId));
            mobileView.value = 'chat';
            const messageId = Number(searchParams.get('message') || 0);

            // Drop the one-off query parameter but keep the conversation URL.
            if (conversationId) {
                window.history.replaceState(
                    { conversationId: Number(conversationId) },
                    '',
                    `/chat/${conversationId}${messageId ? `?message=${messageId}` : ''}`
                );

                if (messageId) {
                    await nextTick();
                    requestMessageJump(messageId, conversationId);
                }
            } else {
                window.history.replaceState({}, '', '/chat');
            }
        } catch (error) {
            console.error('Failed to create conversation:', error);
        }
        return;
    }

    // Back/forward navigation landed on the plain chat list: show the nav pane
    // and leave the previously selected conversation untouched on desktop.
    if (isPopState) {
        mobileView.value = 'nav';
        return;
    }

    // Default: restore from localStorage or select first conversation.
    // Phones open on the list; restoring in the background would clear unread
    // badges for a conversation the member has not actually opened.
    const desktop = window.matchMedia('(min-width: 768px)').matches;
    const storedId = desktop ? Number(localStorage.getItem('chat_active_conversation_id') || 0) : 0;
    if (storedId && store.state.conversations.length > 0) {
        const conversationExists = store.state.conversations.some(c => Number(c.id) === storedId);
        if (conversationExists) {
            // Push so the browser Back button returns to the chat list.
            await store.selectConversation(storedId);
        }
    }
};
</script>

<template>
    <div
        class="bg-base-100 rounded-lg grid h-full min-h-0 w-full min-w-0 grid-rows-1"
        :class="gridClass"
    >
        <Nav
            class="min-h-0"
            :class="mobileView === 'nav' ? 'flex' : 'hidden md:flex'"
            @open-chat="openChat"
            @create-group="showCreateGroup = true"
        />
        <Message
            class="min-h-0"
            :class="mobileView === 'chat' ? 'flex' : 'hidden md:flex'"
            @go-back="goBackToNav"
            @open-settings="(payload) => { settingsInitialTab = payload?.tab || 'settings'; settingsOpen = true; }"
        />

        <div
            v-if="settingsOpen"
            class="fixed inset-0 z-40 bg-black/40 lg:hidden"
            aria-hidden="true"
            @click="settingsOpen = false"
        ></div>

        <div
            v-if="settingsOpen && activeConversation"
            class="chat-settings-panel fixed inset-y-0 right-0 z-50 w-[92vw] max-w-sm shadow-2xl lg:static lg:z-auto lg:w-auto lg:max-w-none lg:shadow-none"
        >
            <ChatSettings :conversation="activeConversation" :initial-tab="settingsInitialTab" @close="settingsOpen = false" @jump-to-message="onJumpToMessage" />
        </div>

        <CreateGroupChat
            v-if="showCreateGroup"
            @close="showCreateGroup = false"
            @created="showCreateGroup = false"
        />
    </div>
</template>
