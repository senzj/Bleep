<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import LucideIcons from '../../../LucideIcons.vue';
import { useMessageStore } from '../../store/useMessageStore';
import {
    BUBBLE_STYLES,
    CHAT_BACKGROUNDS,
    CHAT_THEME_PRESETS,
    DEFAULT_THEME,
    GRADIENT_PRESETS,
    IMAGE_BACKGROUND_PRESETS,
    normalizeTheme,
    setActiveTheme,
    useChatPreferences,
} from '../../composables/useChatPreferences';

const props = defineProps({
    conversation: {
        type: Object,
        default: null,
    },
    initialTab: {
        type: String,
        default: 'settings',
    },
});

const emit = defineEmits(['close', 'jump-to-message']);

const store = useMessageStore();
const {
    preferences,
    displayName,
    noteFor,
    setNickname,
    setNote,
} = useChatPreferences();

// Declared before the pinned watchers below: an immediate watcher on a computed
// reads its value during setup, so a later declaration would throw a
// temporal-dead-zone ReferenceError and stop the panel from rendering.
const conversationId = computed(() => Number(props.conversation?.id || 0));

// Settings holds identity and people, Theme owns every appearance control and
// Media collects shared attachments behind four sub-filters.
const tabs = [
    { key: 'settings', label: 'Settings', icon: 'settings' },
    { key: 'media', label: 'Media', icon: 'image' },
    { key: 'theme', label: 'Theme', icon: 'palette' },
];

const mediaFilters = ['images', 'videos', 'files', 'links'];
const mediaFilterMeta = {
    images: { label: 'Images', icon: 'image' },
    videos: { label: 'Videos', icon: 'video' },
    files: { label: 'Files', icon: 'file' },
    links: { label: 'Links', icon: 'link-2' },
};
const mediaFilterOptions = [
    { value: 'all', label: 'All', icon: 'layout-grid' },
    ...mediaFilters.map((value) => ({ value, ...mediaFilterMeta[value] })),
];

const activeTab = ref(props.initialTab === 'pinned' ? 'pinned' : 'settings');
const mediaFilter = ref('all');
const mediaFilterOpen = ref(false);
const mediaFilterMenu = ref(null);
const gallery = reactive({ images: [], videos: [], files: [], links: [] });
const galleryLoading = ref(false);

const activeMediaFilter = computed(() => mediaFilterOptions.find((option) => option.value === mediaFilter.value) || mediaFilterOptions[0]);

const selectMediaFilter = (value) => {
    mediaFilter.value = value;
    mediaFilterOpen.value = false;
};

const closeMediaFilterMenu = (event) => {
    if (mediaFilterMenu.value && !mediaFilterMenu.value.contains(event.target)) {
        mediaFilterOpen.value = false;
    }
};

const searchTerm = ref('');
const searchType = ref('all');
const searchFrom = ref('');
const searchTo = ref('');
const searchResults = ref([]);
const searchLoading = ref(false);

const openSearchTab = () => {
    activeTab.value = 'search';
};

// ── Pinned messages ──
const pinnedTerm = ref('');
const pinnedType = ref('all');
const pinnedFrom = ref('');
const pinnedTo = ref('');
const pinnedResults = ref([]);
const pinnedLoading = ref(false);
const pinnedTypeOptions = ['all', 'text', 'voice', 'images', 'videos', 'files', 'links'];

const openPinnedTab = () => {
    activeTab.value = 'pinned';
    loadPinned();
};

const loadPinned = async () => {
    if (!conversationId.value) return;

    pinnedLoading.value = true;
    try {
        pinnedResults.value = await store.fetchPinnedMessages(conversationId.value, {
            term: pinnedTerm.value.trim(),
            type: pinnedType.value,
            from: pinnedFrom.value,
            to: pinnedTo.value,
        });
    } catch (err) {
        fail(err, 'Could not load pinned messages.');
    } finally {
        pinnedLoading.value = false;
    }
};

const unpinMessage = async (message) => {
    if (!message?.id) return;

    try {
        await store.toggleMessagePin(message.id, false);
        pinnedResults.value = pinnedResults.value.filter((item) => Number(item.id) !== Number(message.id));
    } catch (err) {
        fail(err, 'Could not unpin that message.');
    }
};

const pinnedGroups = computed(() => groupMessagesByDate(pinnedResults.value));

const pinnedRevision = computed(() => Number(store.state.pinnedRevisionByConversation[conversationId.value] || 0));

watch(pinnedRevision, () => {
    if (activeTab.value === 'pinned') loadPinned();
});

const showAddMember = ref(false);
const showInvite = ref(false);

const renameValue = ref('');
const memberQuery = ref('');
const busy = ref('');
const notice = ref('');
const errorText = ref('');
const copied = ref(false);

const isGroup = computed(() => Boolean(props.conversation?.is_group));
const isAdmin = computed(() => Boolean(props.conversation?.is_admin));
const hasLeft = computed(() => Boolean(props.conversation?.has_left));
const participants = computed(() => props.conversation?.participants || []);
const pendingInvites = computed(() => props.conversation?.pending_invites || []);
const otherParticipants = computed(() => participants.value.filter(
    (participant) => Number(participant.id) !== Number(store.state.currentUserId),
));

const memberableFriends = computed(() => {
    const inGroup = new Set(participants.value.map((p) => Number(p.id)));
    const term = memberQuery.value.trim().toLowerCase();

    return (store.state.userDirectory || [])
        .filter((user) => !inGroup.has(Number(user.id)))
        .filter((user) => {
            if (!term) return true;
            return (user.dname || '').toLowerCase().includes(term)
                || (user.username || '').toLowerCase().includes(term);
        })
        .slice(0, 8);
});

const setBusy = (key, value) => {
    busy.value = value ? key : '';
};

const flash = (message) => {
    notice.value = message;
    window.setTimeout(() => {
        if (notice.value === message) notice.value = '';
    }, 2600);
};

const fail = (err, fallback) => {
    errorText.value = err?.response?.data?.message || fallback;
    window.setTimeout(() => { errorText.value = ''; }, 3200);
};

// ── Conversation identity ──
const conversationAvatar = computed(() => {
    if (props.conversation?.avatar_url) return props.conversation.avatar_url;
    const other = otherParticipants.value[0];
    return other?.profile_picture_url || '/images/avatar/default.jpg';
});

const uploadTarget = ref(null);

const changeConversationAvatar = () => {
    uploadTarget.value?.click();
};

const onAvatarChosen = async (event) => {
    const file = event.target.files?.[0];
    event.target.value = '';
    if (!file) return;

    setBusy('avatar', true);
    try {
        await store.uploadConversationAvatar(conversationId.value, file);
        flash('Chat photo updated.');
    } catch (err) {
        fail(err, 'Could not update the chat photo.');
    } finally {
        setBusy('', false);
    }
};

// ── Draft theme editor ──
const cloneTheme = (theme) => JSON.parse(JSON.stringify(normalizeTheme(theme || DEFAULT_THEME)));

const savedTheme = ref(cloneTheme(store.state.personalTheme || DEFAULT_THEME));
const draftTheme = ref(cloneTheme(savedTheme.value));
const themeSaving = ref(false);

const previewTheme = (theme) => store.setThemePreview(theme);
const syncDraft = () => previewTheme(draftTheme.value);

const ensureGradient = () => {
    if (!draftTheme.value.background.gradient) {
        const preset = GRADIENT_PRESETS[0];
        draftTheme.value.background.gradient = {
            angle: preset.angle,
            from: preset.from,
            to: preset.to,
        };
    }
};

const setBackgroundType = (type) => {
    draftTheme.value.background.type = type;
    if (type === 'gradient') ensureGradient();
    syncDraft();
};

const chooseGradient = (preset) => {
    draftTheme.value.background.type = 'gradient';
    draftTheme.value.background.gradient = {
        angle: preset.angle,
        from: preset.from,
        to: preset.to,
    };
    syncDraft();
};

const setGradientField = (field, value) => {
    ensureGradient();
    draftTheme.value.background.gradient[field] = field === 'angle' ? Number(value) : value;
    syncDraft();
};

const chooseImagePreset = (path) => {
    draftTheme.value.background.type = 'image';
    draftTheme.value.background.image_path = path;
    syncDraft();
};

const uploadBackground = async (event) => {
    const file = event.target.files?.[0];
    event.target.value = '';
    if (!file) return;

    setBusy('background', true);
    try {
        const result = await store.uploadThemeBackground(file);
        draftTheme.value.background.type = 'image';
        draftTheme.value.background.image_path = result?.path || null;
        syncDraft();
        flash('Background uploaded.');
    } catch (err) {
        fail(err, 'Could not upload that background.');
    } finally {
        setBusy('', false);
    }
};

const chooseBubbleStyle = (style) => {
    draftTheme.value.bubbleStyle = style;
    syncDraft();
};

const isPresetActive = (preset) =>
    draftTheme.value.background.type === preset.background
    && draftTheme.value.bubbleStyle === preset.bubbleStyle;

const usePreset = (preset) => {
    draftTheme.value.background.type = preset.background;
    if (preset.background === 'gradient') {
        draftTheme.value.background.gradient = {
            angle: preset.gradient?.angle ?? 135,
            from: preset.gradient?.from ?? GRADIENT_PRESETS[0].from,
            to: preset.gradient?.to ?? GRADIENT_PRESETS[0].to,
        };
    }
    draftTheme.value.bubbleStyle = preset.bubbleStyle;
    syncDraft();
};

const saveTheme = async () => {
    if (themeSaving.value) return;

    themeSaving.value = true;
    try {
        await store.savePersonalTheme(draftTheme.value, conversationId.value);
        savedTheme.value = cloneTheme(draftTheme.value);
        setActiveTheme(savedTheme.value);
        flash('Theme saved.');
    } catch (err) {
        fail(err, 'Could not save that theme.');
    } finally {
        themeSaving.value = false;
    }
};

const undoTheme = () => {
    draftTheme.value = cloneTheme(savedTheme.value);
    previewTheme(draftTheme.value);
};

const resetMediaFilter = () => {
    mediaFilter.value = 'all';
    mediaFilterOpen.value = false;
};

const cancelTheme = () => {
    draftTheme.value = cloneTheme(savedTheme.value);
    store.clearThemePreview();
    resetMediaFilter();
    emit('close');
};

const closePanel = () => {
    store.clearThemePreview();
    resetMediaFilter();
    emit('close');
};

const copyMemberTheme = async (participant) => {
    setBusy(`copy-${participant.id}`, true);
    try {
        const theme = await store.fetchMemberTheme(conversationId.value, participant.id);
        if (!theme) {
            flash('That person has not picked a theme yet.');
            return;
        }
        draftTheme.value = cloneTheme(theme);
        syncDraft();
        flash(`Previewing ${displayName(participant, participant.username)}'s theme. Save to keep it.`);
    } catch (err) {
        fail(err, 'Could not load that theme.');
    } finally {
        setBusy('', false);
    }
};

const shareTheme = async () => {
    setBusy('shareTheme', true);
    try {
        await store.shareTheme(conversationId.value);
        flash('Theme shared in this chat.');
    } catch (err) {
        fail(err, 'Could not share your theme.');
    } finally {
        setBusy('', false);
    }
};

const applyThemeToEveryone = async () => {
    setBusy('applyTheme', true);
    try {
        await store.applySharedTheme(conversationId.value, draftTheme.value);
        flash('Theme applied to everyone.');
    } catch (err) {
        fail(err, 'Could not apply the theme.');
    } finally {
        setBusy('', false);
    }
};

const toggleOwnTheme = async () => {
    setBusy('optOut', true);
    try {
        await store.optOutOfSharedTheme(conversationId.value, !props.conversation?.theme_opt_out);
        flash(props.conversation?.theme_opt_out ? 'Shared theme turned back on.' : 'Using your own theme.');
    } catch (err) {
        fail(err, 'Could not change the theme.');
    } finally {
        setBusy('', false);
    }
};

const sharedThemeName = computed(() => {
    const setter = props.conversation?.shared_theme_set_by;
    return displayName(setter, 'an admin');
});

// ── Media gallery ──
const loadGallery = async (filter) => {
    if (!conversationId.value) return;

    // "All" is a view over both photo and video galleries, so warm both.
    const targets = filter === 'all' ? ['images', 'videos'] : [filter];
    const pending = targets.filter((key) => !gallery[key]?.length);
    if (!pending.length) return;

    galleryLoading.value = true;
    try {
        const results = await Promise.all(
            pending.map((key) => store.fetchSharedContent(conversationId.value, key)),
        );
        pending.forEach((key, index) => {
            gallery[key] = results[index];
        });
    } catch (err) {
        fail(err, 'Could not load shared content.');
    } finally {
        galleryLoading.value = false;
    }
};

watch(activeTab, (tab) => {
    if (tab === 'media') loadGallery(mediaFilter.value);
    if (tab === 'pinned') loadPinned();
});

watch(mediaFilter, (filter) => {
    if (activeTab.value === 'media') loadGallery(filter);
});

watch(
    () => conversationId.value,
    () => {
        gallery.images = [];
        gallery.videos = [];
        gallery.files = [];
        gallery.links = [];
        searchTerm.value = '';
        searchType.value = 'all';
        searchFrom.value = '';
        searchTo.value = '';
        searchResults.value = [];
        renameValue.value = props.conversation?.name || '';
        activeTab.value = props.initialTab === 'pinned' ? 'pinned' : 'settings';
        resetMediaFilter();
        savedTheme.value = cloneTheme(store.state.personalTheme || DEFAULT_THEME);
        draftTheme.value = cloneTheme(savedTheme.value);
        store.clearThemePreview();
    },
    { immediate: true }
);

// Keep the editor in sync if the server theme arrives after the panel opened.
watch(
    () => store.state.personalTheme,
    (theme) => {
        if (!theme) return;
        savedTheme.value = cloneTheme(theme);
        draftTheme.value = cloneTheme(theme);
    }
);

onMounted(() => {
    document.addEventListener('pointerdown', closeMediaFilterMenu);
    if (activeTab.value === 'pinned') loadPinned();
});

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', closeMediaFilterMenu);
    store.clearThemePreview();
});

const runSearch = async () => {
    const term = searchTerm.value.trim();
    const hasFilters = searchType.value === 'voice' || Boolean(searchFrom.value) || Boolean(searchTo.value);

    if ((!term && !hasFilters) || !conversationId.value) {
        searchResults.value = [];
        return;
    }

    searchLoading.value = true;
    try {
        searchResults.value = await store.searchConversation(conversationId.value, {
            term,
            type: searchType.value,
            from: searchFrom.value,
            to: searchTo.value,
        });
    } catch (err) {
        fail(err, 'Search failed.');
    } finally {
        searchLoading.value = false;
    }
};

// ── Group controls ──
const renameGroup = async () => {
    const name = renameValue.value.trim();
    if (!name || name === props.conversation?.name) return;

    setBusy('rename', true);
    try {
        await store.updateGroupConversation(conversationId.value, { name });
        flash('Group renamed.');
    } catch (err) {
        fail(err, 'Could not rename the group.');
    } finally {
        setBusy('rename', false);
    }
};

const toggleInviteOnly = async (event) => {
    const value = event.target.checked;
    setBusy('inviteOnly', true);
    try {
        await store.updateGroupConversation(conversationId.value, { invite_only: value });
        flash(value ? 'New members now need approval.' : 'Anyone with the link can join.');
    } catch (err) {
        event.target.checked = !value;
        fail(err, 'Could not update the invite setting.');
    } finally {
        setBusy('', false);
    }
};

const createInviteLink = async () => {
    setBusy('inviteLink', true);
    try {
        await store.refreshGroupInviteLink(conversationId.value);
        flash('New invite link created.');
    } catch (err) {
        fail(err, 'Could not create an invite link.');
    } finally {
        setBusy('', false);
    }
};

const copyInviteLink = async () => {
    const url = props.conversation?.invite_url;
    if (!url) return;

    try {
        await navigator.clipboard.writeText(url);
        copied.value = true;
        window.setTimeout(() => { copied.value = false; }, 1800);
    } catch {
        fail(null, 'Copy failed. Select the link and copy it manually.');
    }
};

const addMember = async (user) => {
    setBusy(`add-${user.id}`, true);
    try {
        const result = await store.addGroupMember(conversationId.value, user.id);
        flash(result?.message || 'Member added.');
        memberQuery.value = '';
    } catch (err) {
        fail(err, 'Could not add that person.');
    } finally {
        setBusy('', false);
    }
};

const kickMember = async (participant) => {
    if (!window.confirm(`Remove ${displayName(participant, participant.username)} from this group?`)) return;

    setBusy(`kick-${participant.id}`, true);
    try {
        await store.removeGroupMember(conversationId.value, participant.id);
        flash('Member removed.');
    } catch (err) {
        fail(err, 'Could not remove that member.');
    } finally {
        setBusy('', false);
    }
};

const approveInvite = async (invite) => {
    setBusy(`invite-${invite.id}`, true);
    try {
        await store.approveGroupInvite(conversationId.value, invite.id);
        flash('Member approved.');
    } catch (err) {
        fail(err, 'Could not approve that request.');
    } finally {
        setBusy('', false);
    }
};

const declineInvite = async (invite) => {
    setBusy(`invite-${invite.id}`, true);
    try {
        await store.declineGroupInvite(conversationId.value, invite.id);
        flash('Request declined.');
    } catch (err) {
        fail(err, 'Could not decline that request.');
    } finally {
        setBusy('', false);
    }
};

const profileUrl = (username) => (username ? `/bleeper/${username}` : '#');

const formatTime = (isoString) => {
    if (!isoString) return '';
    const date = new Date(isoString);
    if (Number.isNaN(date.getTime())) return '';
    return date.toLocaleDateString([], { month: 'short', day: 'numeric' });
};

const mediaItems = (message) => message?.media_items || [];
const isImageItem = (item) => (item.media_type || '').startsWith('image/');
const isVoiceItem = (item) => item.media_kind === 'voice';
// Voice notes are recorded as video/webm, so media_kind is what separates them
// from real video clips in the gallery.
const isVideoItem = (item) => item.media_kind !== 'voice' && (item.media_type || '').startsWith('video/');

// A video frame is a cheap thumbnail: point the browser at the first tenth of
// a second instead of downloading the whole clip.
const mediaThumbSrc = (item) => {
    const url = item.media_url || (item.media_path ? `/media/stream/${item.media_path}` : '');
    if (!url) return '';
    return `${url}${url.includes('#') ? '' : '#t=0.1'}`;
};

const fileItems = (message) => mediaItems(message).filter((item) => {
    const type = item.media_type || '';
    return !type.startsWith('image/') && !type.startsWith('video/') && !type.startsWith('audio/');
});

const messageExcerpt = (message) => (message?.body || '').slice(0, 120);

const jumpToMessage = (message) => {
    if (!message?.id) return;
    emit('jump-to-message', {
        messageId: message.id,
        conversationId: conversationId.value,
    });
};

const formatClock = (value) => {
    const date = new Date(value || Date.now());
    if (Number.isNaN(date.getTime())) return '';
    return date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
};

const resultMedia = (message) => mediaItems(message).slice(0, 4);

const resultSummary = (message) => {
    if (message.body) return message.body;

    const items = mediaItems(message);
    if (!items.length) return 'Message';

    return items
        .map((item) => {
            if (isVoiceItem(item)) return 'Voice message';
            return item.media_kind === 'media' ? 'Attachment' : 'Media';
        })
        .join(', ');
};

const groupMessagesByDate = (messages) => {
    const groups = [];
    const indexByKey = new Map();

    messages.forEach((message) => {
        const key = dateKey(message.created_at);

        if (!indexByKey.has(key)) {
            indexByKey.set(key, groups.length);
            groups.push({ key, label: dateLabel(message.created_at), messages: [] });
        }

        groups[indexByKey.get(key)].messages.push(message);
    });

    return groups;
};

const searchGroups = computed(() => groupMessagesByDate(searchResults.value));

const dateLabel = (value) => {
    const date = new Date(value || Date.now());
    if (Number.isNaN(date.getTime())) return 'Unknown date';
    return date.toLocaleDateString([], { month: 'long', day: 'numeric', year: 'numeric' });
};

const dateKey = (value) => {
    const date = new Date(value || Date.now());
    if (Number.isNaN(date.getTime())) return 'unknown';
    return `${date.getFullYear()}-${date.getMonth() + 1}-${date.getDate()}`;
};

const entriesByDate = (messages, pick) => {
    const groups = [];
    const indexByKey = new Map();

    (messages || []).forEach((message) => {
        pick(message).forEach((item) => {
            const key = dateKey(message.created_at);

            if (!indexByKey.has(key)) {
                indexByKey.set(key, groups.length);
                groups.push({ key, label: dateLabel(message.created_at), entries: [] });
            }

            groups[indexByKey.get(key)].entries.push({
                key: `${message.id}-${item.id ?? item.media_path}`,
                message,
                item,
            });
        });
    });

    return groups;
};

const mediaMessages = computed(() => {
    if (mediaFilter.value === 'images') return gallery.images;
    if (mediaFilter.value === 'videos') return gallery.videos;

    const byId = new Map();
    [...gallery.images, ...gallery.videos].forEach((message) => byId.set(message.id, message));

    return [...byId.values()].sort((a, b) => new Date(b.created_at) - new Date(a.created_at));
});

const mediaEntriesByDate = computed(() => entriesByDate(
    mediaMessages.value,
    (message) => mediaItems(message).filter((item) => {
        if (mediaFilter.value === 'all') return isImageItem(item) || isVideoItem(item);
        return mediaFilter.value === 'images' ? isImageItem(item) : isVideoItem(item);
    }),
));

const fileEntriesByDate = computed(() => entriesByDate(gallery.files, fileItems));

const filteredEntries = computed(() => {
    if (mediaFilter.value === 'files') return fileEntriesByDate.value;
    return mediaEntriesByDate.value;
});

// The shared media viewer reads a flat, document-ordered index, so tiles keep
// their position across the per-day groups.
const mediaTileIndexByKey = computed(() => {
    const indexByKey = new Map();
    let index = 0;

    filteredEntries.value.forEach((group) => {
        group.entries.forEach((entry) => {
            indexByKey.set(entry.key, index);
            index += 1;
        });
    });

    return indexByKey;
});

const mediaTileSrc = (item) => item.media_url || `/storage/${item.media_path}`;

const mediaTileType = (item) => (isVideoItem(item) ? 'video' : 'image');

// The page-wide media modal listens for clicks on [data-media-index]. The tile
// itself is a div (the viewer ignores button clicks), so keyboard activation
// replays the click for it.
const openMediaTile = (event) => {
    event.currentTarget.dispatchEvent(new MouseEvent('click', {
        bubbles: true,
        cancelable: true,
        view: window,
    }));
};

const emptyGalleryText = computed(() => {
    switch (mediaFilter.value) {
        case 'videos': return 'No videos shared yet.';
        case 'files': return 'No files shared yet.';
        case 'links': return 'No links shared yet.';
        default: return 'No photos or videos shared yet.';
    }
});

const backgroundActive = (type) => draftTheme.value.background.type === type;
</script>

<template>
    <aside class="flex h-full min-h-0 w-full flex-col border-l border-base-300 bg-base-100">
        <header class="flex items-center justify-between gap-2 border-b border-base-300 px-4 py-3">
            <div class="flex min-w-0 items-center gap-2.5">
                <button
                    type="button"
                    data-settings-avatar
                    class="group relative h-9 w-9 shrink-0 overflow-hidden rounded-full bg-base-200"
                    aria-label="Change chat photo"
                    title="Change chat photo"
                    :disabled="busy === 'avatar'"
                    @click="changeConversationAvatar"
                >
                    <img :src="conversationAvatar" alt="Chat photo" class="h-full w-full object-cover">
                    <span class="absolute inset-0 grid place-items-center bg-black/35 text-white opacity-0 transition group-hover:opacity-100">
                        <LucideIcons name="camera" class="h-3.5 w-3.5" />
                    </span>
                </button>

                <div class="min-w-0">
                    <h2 class="truncate text-sm font-semibold">Chat settings</h2>
                    <p class="truncate text-xs text-base-content/60">{{ conversation?.title || 'Conversation' }}</p>
                </div>
            </div>

            <button type="button" class="btn btn-ghost btn-sm btn-circle" aria-label="Close settings" title="Close settings" @click="closePanel">
                <LucideIcons name="x" class="h-4 w-4" />
            </button>
        </header>

        <nav class="grid grid-cols-3 gap-1.5 border-b border-base-300 px-2 py-2" aria-label="Settings sections">
            <button
                v-for="tab in tabs"
                :key="tab.key"
                type="button"
                class="flex min-w-0 items-center justify-center gap-1.5 rounded-lg border px-2.5 py-2 text-xs font-semibold transition"
                :class="activeTab === tab.key
                    ? 'border-primary bg-primary/10 text-primary'
                    : 'border-base-300 bg-base-100 text-base-content/70 hover:bg-base-200'"
                :aria-pressed="activeTab === tab.key"
                @click="activeTab = tab.key"
            >
                <LucideIcons :name="tab.icon" class="h-3.5 w-3.5" />
                {{ tab.label }}
            </button>
        </nav>

        <div class="min-h-0 flex-1 overflow-y-auto p-4">
            <p v-if="notice" class="mb-3 rounded-lg bg-success/15 px-3 py-2 text-xs text-success-content">{{ notice }}</p>
            <p v-if="errorText" class="mb-3 rounded-lg bg-error/15 px-3 py-2 text-xs text-error">{{ errorText }}</p>

            <!-- ── Settings ── -->
            <section v-if="activeTab === 'settings'" class="space-y-6">
                <!-- Conversation identity card -->
                <div class="space-y-3 rounded-xl border border-base-300 p-3">
                    <input ref="uploadTarget" type="file" accept="image/*" class="hidden" @change="onAvatarChosen">

                    <div class="min-w-0">
                        <label v-if="isGroup && isAdmin" class="block">
                            <span class="mb-1 block text-xs font-medium text-base-content/60">Group name</span>
                            <div class="flex gap-2">
                                <input
                                    v-model="renameValue"
                                    data-settings-group-name
                                    type="text"
                                    maxlength="100"
                                    class="input input-bordered input-sm flex-1"
                                    @keyup.enter="renameGroup"
                                >
                                <button
                                    type="button"
                                    class="btn btn-primary btn-sm"
                                    :disabled="busy === 'rename'"
                                    aria-label="Save group name"
                                    title="Save group name"
                                    @click="renameGroup"
                                >
                                    <span v-if="busy === 'rename'" class="loading loading-spinner loading-xs"></span>
                                    <LucideIcons v-else name="check" class="h-4 w-4" />
                                    <span class="responsive-label">Save</span>
                                </button>
                            </div>
                        </label>
                        <p v-else class="truncate text-sm font-semibold">{{ conversation?.title || 'Conversation' }}</p>

                        <p class="mt-1 text-xs text-base-content/60">
                            {{ isGroup ? `${participants.length} members` : 'Direct message' }}
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-1.5">
                        <button
                            type="button"
                            data-settings-search
                            class="btn btn-ghost btn-sm gap-1.5"
                            aria-label="Search messages"
                            title="Search messages"
                            @click="openSearchTab"
                        >
                            <LucideIcons name="search" class="h-4 w-4" />
                            <span class="responsive-label">Search</span>
                        </button>

                        <button
                            type="button"
                            data-settings-pinned
                            class="btn btn-ghost btn-sm gap-1.5"
                            aria-label="Pinned messages"
                            title="Pinned messages"
                            @click="openPinnedTab"
                        >
                            <LucideIcons name="pin" class="h-4 w-4" />
                            <span class="responsive-label">Pinned</span>
                        </button>

                        <button
                            v-if="isGroup && isAdmin && !hasLeft"
                            type="button"
                            data-settings-add-member
                            class="btn btn-ghost btn-sm gap-1.5"
                            aria-label="Add members"
                            title="Add members"
                            @click="showAddMember = !showAddMember"
                        >
                            <LucideIcons name="user-plus" class="h-4 w-4" />
                            <span class="responsive-label">Add</span>
                        </button>

                        <button
                            v-if="isGroup && isAdmin && !hasLeft"
                            type="button"
                            data-settings-invite
                            class="btn btn-ghost btn-sm gap-1.5"
                            aria-label="Invite link"
                            title="Invite link"
                            @click="showInvite = !showInvite"
                        >
                            <LucideIcons name="link-2" class="h-4 w-4" />
                            <span class="responsive-label">Invite</span>
                        </button>
                    </div>

                    <!-- Invite link -->
                    <div v-if="showInvite && isGroup && isAdmin" class="space-y-2 rounded-lg bg-base-200/60 p-2">
                        <label class="flex cursor-pointer items-center justify-between gap-3">
                            <span class="text-sm">
                                Invite only
                                <span class="block text-xs text-base-content/60">New joiners wait for approval.</span>
                            </span>
                            <input
                                type="checkbox"
                                class="toggle toggle-primary toggle-sm"
                                :checked="Boolean(conversation?.invite_only)"
                                :disabled="busy === 'inviteOnly'"
                                @change="toggleInviteOnly"
                            >
                        </label>

                        <div class="flex gap-2">
                            <input
                                :value="conversation?.invite_url || ''"
                                type="text"
                                readonly
                                class="input input-bordered input-sm flex-1 text-xs"
                                placeholder="Create a link to share"
                                aria-label="Invite link"
                            >
                            <button type="button" class="btn btn-ghost btn-sm" :disabled="!conversation?.invite_url" aria-label="Copy invite link" title="Copy invite link" @click="copyInviteLink">
                                <LucideIcons :name="copied ? 'check' : 'copy'" class="h-4 w-4" />
                            </button>
                            <button type="button" class="btn btn-ghost btn-sm" :disabled="busy === 'inviteLink'" aria-label="Create a new invite link" title="Create a new invite link" @click="createInviteLink">
                                <LucideIcons name="refresh-cw" class="h-4 w-4" />
                            </button>
                        </div>
                    </div>

                    <!-- Add people -->
                    <div v-if="showAddMember && isGroup && isAdmin" class="space-y-2 rounded-lg bg-base-200/60 p-2">
                        <input
                            v-model="memberQuery"
                            type="search"
                            class="input input-bordered input-sm w-full"
                            placeholder="Search your friends"
                            aria-label="Search people to add"
                        >
                        <div class="space-y-1">
                            <div v-for="friend in memberableFriends" :key="friend.id" class="flex items-center gap-2 rounded-lg px-1 py-1.5">
                                <img :src="friend.profile_picture_url || '/images/avatar/default.jpg'" alt="" class="h-7 w-7 rounded-full object-cover">
                                <span class="min-w-0 flex-1 truncate text-sm">{{ displayName(friend, friend.username) }}</span>
                                <button
                                    type="button"
                                    class="btn btn-primary btn-xs gap-1"
                                    :disabled="busy === `add-${friend.id}`"
                                    @click="addMember(friend)"
                                >
                                    <LucideIcons :name="conversation?.invite_only ? 'send' : 'user-plus'" class="h-3 w-3" />
                                    {{ conversation?.invite_only ? 'Invite' : 'Add' }}
                                </button>
                            </div>
                            <p v-if="!memberableFriends.length" class="text-xs text-base-content/50">No friends left to add.</p>
                        </div>
                    </div>
                </div>

                <!-- Nicknames and private notes -->
                <div>
                    <h3 class="mb-1 text-xs font-semibold uppercase tracking-wide text-base-content/60">Nicknames &amp; notes</h3>
                    <p class="mb-2 text-xs text-base-content/60">Private to you; only changes what you see.</p>

                    <div class="space-y-2">
                        <div v-for="participant in participants" :key="`nick-${participant.id}`" class="space-y-1.5 rounded-lg border border-base-300 px-2 py-2">
                            <div class="flex items-center gap-2">
                                <img :src="participant.profile_picture_url || '/images/avatar/default.jpg'" alt="" class="h-8 w-8 rounded-full object-cover">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-xs font-semibold">{{ participant.dname || participant.username }}</p>
                                    <input
                                        :value="preferences.nicknames[participant.id] || ''"
                                        type="text"
                                        maxlength="40"
                                        class="input input-ghost input-xs h-6 w-full px-0"
                                        :placeholder="participant.dname || participant.username"
                                        data-private-nickname
                                        @change="setNickname(participant.id, $event.target.value)"
                                    >
                                </div>
                            </div>

                            <input
                                :value="noteFor(participant)"
                                type="text"
                                maxlength="120"
                                class="input input-ghost input-xs h-6 w-full px-0 text-[11px]"
                                placeholder="Add a private note"
                                data-private-note
                                @change="setNote(participant.id, $event.target.value)"
                            >
                        </div>
                    </div>
                </div>

                <!-- People -->
                <div>
                    <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-base-content/60">People</h3>
                    <div class="space-y-1.5">
                        <div v-for="participant in participants" :key="participant.id" class="flex items-center gap-2 rounded-lg px-1 py-1.5">
                            <img :src="participant.profile_picture_url || '/images/avatar/default.jpg'" alt="" class="h-8 w-8 rounded-full object-cover">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm">
                                    {{ displayName(participant, participant.username) }}
                                    <span v-if="participant.role === 'admin'" class="badge badge-primary badge-xs ml-1">Admin</span>
                                </p>
                                <p v-if="noteFor(participant)" class="truncate text-[11px] text-base-content/50">{{ noteFor(participant) }}</p>
                                <a v-if="participant.username" :href="profileUrl(participant.username)" class="text-xs text-primary hover:underline">View bleep profile</a>
                            </div>

                            <button
                                v-if="Number(participant.id) !== Number(store.state.currentUserId)"
                                type="button"
                                class="btn btn-ghost btn-xs gap-1"
                                :disabled="busy === `copy-${participant.id}`"
                                aria-label="Use this person's theme"
                                title="Use this person's theme"
                                @click="copyMemberTheme(participant)"
                            >
                                <LucideIcons name="palette" class="h-3.5 w-3.5" />
                                <span class="responsive-label">Use theme</span>
                            </button>

                            <button
                                v-if="isGroup && isAdmin && Number(participant.id) !== Number(store.state.currentUserId) && !hasLeft"
                                type="button"
                                class="btn btn-ghost btn-xs text-error"
                                :disabled="busy === `kick-${participant.id}`"
                                aria-label="Remove member"
                                title="Remove member"
                                @click="kickMember(participant)"
                            >
                                <LucideIcons name="user-minus" class="h-3.5 w-3.5" />
                                <span class="responsive-label">Remove</span>
                            </button>
                        </div>
                    </div>

                    <p v-if="!isAdmin && isGroup" class="mt-2 text-xs text-base-content/60">
                        Only group admins can rename, invite or remove members.
                    </p>
                </div>

                <!-- Pending invites -->
                <div v-if="pendingInvites.length">
                    <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-base-content/60">Pending requests</h3>
                    <div class="space-y-2">
                        <div v-for="invite in pendingInvites" :key="invite.id" class="flex items-center gap-2 rounded-lg border border-base-300 px-2 py-2">
                            <img :src="invite.profile_picture_url || '/images/avatar/default.jpg'" alt="" class="h-8 w-8 rounded-full object-cover">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm">{{ displayName(invite, invite.username) }}</p>
                                <p class="text-xs text-base-content/50">{{ formatTime(invite.requested_at) }}</p>
                            </div>
                            <button type="button" class="btn btn-success btn-xs gap-1" :disabled="busy === `invite-${invite.id}`" aria-label="Approve request" title="Approve request" @click="approveInvite(invite)">
                                <LucideIcons name="check" class="h-3 w-3" />
                                <span class="responsive-label">Approve</span>
                            </button>
                            <button type="button" class="btn btn-ghost btn-xs gap-1" :disabled="busy === `invite-${invite.id}`" aria-label="Decline request" title="Decline request" @click="declineInvite(invite)">
                                <LucideIcons name="x" class="h-3 w-3" />
                                <span class="responsive-label">Decline</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Chat toggles -->
                <div>
                    <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-base-content/60">Chat</h3>
                    <label class="flex cursor-pointer items-center justify-between gap-3 rounded-lg border border-base-300 px-3 py-2">
                        <span class="text-sm">Show seen indicators</span>
                        <input
                            type="checkbox"
                            class="toggle toggle-primary toggle-sm"
                            :checked="preferences.showSeen"
                            @change="preferences.showSeen = $event.target.checked"
                        >
                    </label>
                </div>

                <!-- Tools: search and pinned are actions, not sections. -->
                <div>
                    <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-base-content/60">Tools</h3>
                    <div class="grid gap-2">
                        <button
                            type="button"
                            class="flex items-center gap-2 rounded-lg border border-base-300 px-3 py-2 text-left text-sm transition hover:bg-base-200"
                            @click="openSearchTab"
                        >
                            <LucideIcons name="search" class="h-4 w-4 text-base-content/60" />
                            <span class="flex-1">Search messages</span>
                            <LucideIcons name="chevron-right" class="h-4 w-4 text-base-content/40" />
                        </button>
                        <button
                            type="button"
                            class="flex items-center gap-2 rounded-lg border border-base-300 px-3 py-2 text-left text-sm transition hover:bg-base-200"
                            @click="openPinnedTab"
                        >
                            <LucideIcons name="pin" class="h-4 w-4 text-base-content/60" />
                            <span class="flex-1">Pinned messages</span>
                            <LucideIcons name="chevron-right" class="h-4 w-4 text-base-content/40" />
                        </button>
                    </div>
                </div>
            </section>

            <!-- ── Theme ── -->
            <section v-else-if="activeTab === 'theme'" class="space-y-6">
                <!-- Shared theme banner -->
                <div v-if="conversation?.shared_theme" class="rounded-xl border border-primary/30 bg-primary/5 p-3">
                    <p class="text-sm font-medium">
                        <LucideIcons name="palette" class="mr-1 inline h-4 w-4" />
                        Shared theme by {{ sharedThemeName }}
                    </p>
                    <p class="mt-1 text-xs text-base-content/60">
                        Everyone in this chat uses it unless they choose their own.
                    </p>
                    <button
                        type="button"
                        class="btn btn-ghost btn-xs mt-2"
                        :disabled="busy === 'optOut'"
                        @click="toggleOwnTheme"
                    >
                        <LucideIcons name="user" class="h-3.5 w-3.5" />
                        <span>{{ conversation?.theme_opt_out ? 'Use shared theme' : 'Use my own theme' }}</span>
                    </button>
                </div>

                <!-- Appearance -->
                <div class="space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-base-content/60">Appearance</h3>
                        <p class="text-[11px] text-base-content/50">Preview updates live</p>
                    </div>

                    <div>
                        <h4 class="mb-2 text-xs font-medium text-base-content/70">Theme presets</h4>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="preset in CHAT_THEME_PRESETS"
                                :key="preset.value"
                            type="button"
                            class="flex items-center gap-2 rounded-full border px-3 py-1.5 text-xs font-medium transition"
                            :class="isPresetActive(preset) ? 'border-primary bg-primary/10 text-primary' : 'border-base-300 hover:bg-base-200'"
                            @click="usePreset(preset)"
                        >
                            <span class="chat-surface h-4 w-4 rounded-full border border-base-300" :data-chat-bg="preset.background"></span>
                            {{ preset.label }}
                        </button>
                        </div>
                    </div>

                    <div>
                        <h4 class="mb-2 text-xs font-medium text-base-content/70">Chat background</h4>
                        <div class="grid grid-cols-2 gap-2">
                            <button
                                v-for="bg in CHAT_BACKGROUNDS"
                                :key="bg.value"
                                type="button"
                                class="flex items-center gap-2 rounded-lg border px-3 py-2 text-left text-sm transition"
                                :class="backgroundActive(bg.value) ? 'border-primary bg-primary/10' : 'border-base-300 hover:bg-base-200'"
                                @click="setBackgroundType(bg.value)"
                            >
                                <span class="chat-surface h-6 w-6 rounded-md border border-base-300" :data-chat-bg="bg.value"></span>
                                <span class="responsive-label">{{ bg.label }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- Gradient controls -->
                    <div v-if="backgroundActive('gradient')" class="space-y-2 rounded-lg border border-base-300 p-2">
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="preset in GRADIENT_PRESETS"
                                :key="preset.value"
                                type="button"
                                class="rounded-full border border-base-300 px-2.5 py-1 text-xs"
                                :style="{ background: `linear-gradient(${preset.angle}deg, ${preset.from}, ${preset.to})` }"
                                @click="chooseGradient(preset)"
                            >
                                {{ preset.label }}
                            </button>
                        </div>

                        <label class="block">
                            <span class="mb-1 block text-xs text-base-content/60">Angle</span>
                            <input
                                data-theme-gradient-angle
                                type="range"
                                min="0"
                                max="360"
                                class="range range-primary range-xs"
                                :value="draftTheme.background.gradient?.angle ?? 135"
                                @input="setGradientField('angle', $event.target.value)"
                            >
                        </label>

                        <div class="flex items-center gap-3">
                            <label class="flex items-center gap-2 text-xs">
                                From
                                <input
                                    data-theme-gradient-from
                                    type="color"
                                    class="h-7 w-9 cursor-pointer rounded border border-base-300"
                                    :value="draftTheme.background.gradient?.from || '#fef3c7'"
                                    @input="setGradientField('from', $event.target.value)"
                                >
                            </label>
                            <label class="flex items-center gap-2 text-xs">
                                To
                                <input
                                    data-theme-gradient-to
                                    type="color"
                                    class="h-7 w-9 cursor-pointer rounded border border-base-300"
                                    :value="draftTheme.background.gradient?.to || '#f5d0a9'"
                                    @input="setGradientField('to', $event.target.value)"
                                >
                            </label>
                        </div>
                    </div>

                    <!-- Image controls -->
                    <div v-if="backgroundActive('image')" class="space-y-2 rounded-lg border border-base-300 p-2">
                        <div class="grid grid-cols-3 gap-2">
                            <button
                                v-for="path in IMAGE_BACKGROUND_PRESETS"
                                :key="path"
                                type="button"
                                class="aspect-square overflow-hidden rounded-lg border-2"
                                :class="draftTheme.background.image_path === path ? 'border-primary' : 'border-transparent'"
                                @click="chooseImagePreset(path)"
                            >
                                <img :src="path" alt="" class="h-full w-full object-cover">
                            </button>
                        </div>

                        <label class="btn btn-ghost btn-sm w-full" data-theme-background-upload>
                            <LucideIcons name="upload" class="h-4 w-4" />
                            <span class="responsive-label">{{ busy === 'background' ? 'Uploading…' : 'Upload image' }}</span>
                            <input type="file" accept="image/*" class="hidden" :disabled="busy === 'background'" @change="uploadBackground">
                        </label>
                    </div>

                    <div>
                        <h4 class="mb-2 text-xs font-medium text-base-content/70">Bubble colour</h4>
                        <div class="space-y-2">
                            <button
                                v-for="style in BUBBLE_STYLES"
                                :key="style.value"
                                type="button"
                                class="flex w-full items-center justify-between gap-3 rounded-lg border px-3 py-2 text-sm transition"
                                :class="draftTheme.bubbleStyle === style.value ? 'border-primary bg-primary/10' : 'border-base-300 hover:bg-base-200'"
                                @click="chooseBubbleStyle(style.value)"
                            >
                                <span>{{ style.label }}</span>
                                <span class="flex items-center gap-1">
                                    <span class="h-4 w-6 rounded-full" :class="style.mine"></span>
                                    <span class="h-4 w-6 rounded-full" :class="style.theirs"></span>
                                </span>
                            </button>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <button type="button" data-theme-save class="btn btn-primary btn-sm gap-1.5" :disabled="themeSaving" aria-label="Save theme" title="Save theme" @click="saveTheme">
                            <span v-if="themeSaving" class="loading loading-spinner loading-xs"></span>
                            <LucideIcons v-else name="check" class="h-4 w-4" />
                            <span class="responsive-label">Save</span>
                        </button>
                        <button type="button" data-theme-undo class="btn btn-ghost btn-sm gap-1.5" aria-label="Undo changes" title="Undo changes" @click="undoTheme">
                            <LucideIcons name="rotate-ccw" class="h-4 w-4" />
                            <span class="responsive-label">Undo</span>
                        </button>
                        <button type="button" data-theme-cancel class="btn btn-ghost btn-sm gap-1.5" aria-label="Cancel and close" title="Cancel and close" @click="cancelTheme">
                            <LucideIcons name="x" class="h-4 w-4" />
                            <span class="responsive-label">Cancel</span>
                        </button>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <button v-if="isGroup && isAdmin" type="button" class="btn btn-outline btn-sm gap-1.5" :disabled="busy === 'applyTheme'" aria-label="Apply theme to everyone" title="Apply theme to everyone" @click="applyThemeToEveryone">
                            <LucideIcons name="users" class="h-4 w-4" />
                            <span class="responsive-label">Apply to everyone</span>
                        </button>
                        <button type="button" class="btn btn-ghost btn-sm gap-1.5" :disabled="busy === 'shareTheme'" aria-label="Share my theme" title="Share my theme" @click="shareTheme">
                            <LucideIcons name="share-2" class="h-4 w-4" />
                            <span class="responsive-label">Share my theme</span>
                        </button>
                    </div>
                </div>
            </section>

            <!-- ── Search ── -->
            <section v-else-if="activeTab === 'search'" class="space-y-4">
                <button type="button" class="btn btn-ghost btn-xs -ml-1 gap-1" @click="activeTab = 'settings'">
                    <LucideIcons name="chevron-left" class="h-3.5 w-3.5" />
                    Back to settings
                </button>

                <div>
                    <h3 class="text-sm font-semibold">Search messages</h3>
                    <p class="text-xs text-base-content/60">Find text, attachments or voice notes by date.</p>
                </div>

                <form class="space-y-2" @submit.prevent="runSearch">
                    <input
                        v-model="searchTerm"
                        type="search"
                        class="input input-bordered input-sm w-full"
                        placeholder="Search this conversation"
                        aria-label="Search messages"
                    >

                    <div class="flex gap-1 rounded-lg border border-base-300 p-1" role="group" aria-label="Search type">
                        <button
                            type="button"
                            class="flex-1 rounded-md px-2 py-1 text-xs font-medium transition"
                            :class="searchType === 'all' ? 'bg-primary/10 text-primary' : 'text-base-content/70 hover:bg-base-200'"
                            :aria-pressed="searchType === 'all'"
                            @click="searchType = 'all'"
                        >
                            All
                        </button>
                        <button
                            type="button"
                            class="flex-1 rounded-md px-2 py-1 text-xs font-medium transition"
                            :class="searchType === 'voice' ? 'bg-primary/10 text-primary' : 'text-base-content/70 hover:bg-base-200'"
                            :aria-pressed="searchType === 'voice'"
                            @click="searchType = 'voice'"
                        >
                            Voice messages
                        </button>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <label class="block">
                            <span class="mb-1 block text-xs font-medium text-base-content/60">From</span>
                            <input v-model="searchFrom" type="date" class="input input-bordered input-sm w-full" aria-label="From date">
                        </label>
                        <label class="block">
                            <span class="mb-1 block text-xs font-medium text-base-content/60">To</span>
                            <input v-model="searchTo" type="date" class="input input-bordered input-sm w-full" aria-label="To date">
                        </label>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm w-full gap-1.5" :disabled="searchLoading">
                        <span v-if="searchLoading" class="loading loading-spinner loading-xs"></span>
                        <LucideIcons v-else name="search" class="h-4 w-4" />
                        Search
                    </button>
                </form>

                <p v-if="!searchResults.length && (searchTerm || searchType === 'voice' || searchFrom || searchTo) && !searchLoading" class="text-xs text-base-content/60">
                    No messages matched.
                </p>

                <div v-for="group in searchGroups" :key="group.key" class="space-y-1.5">
                    <p class="sticky top-0 bg-base-100 py-1 text-[11px] font-semibold uppercase tracking-wide text-base-content/50">
                        {{ group.label }}
                    </p>

                    <button
                        v-for="message in group.messages"
                        :key="message.id"
                        type="button"
                        class="flex w-full items-start gap-2 rounded-lg border border-base-300 px-2.5 py-2 text-left transition hover:bg-base-200"
                        @click="jumpToMessage(message)"
                    >
                        <img
                            :src="message.sender?.profile_picture_url || '/images/avatar/default.jpg'"
                            alt=""
                            class="mt-0.5 h-7 w-7 shrink-0 rounded-full object-cover"
                            loading="lazy"
                        >

                        <span class="min-w-0 flex-1">
                            <span class="flex items-baseline justify-between gap-2">
                                <span class="truncate text-xs font-semibold">{{ displayName(message.sender, 'Unknown') }}</span>
                                <span class="shrink-0 text-[11px] text-base-content/50">{{ formatClock(message.created_at) }}</span>
                            </span>
                            <span class="mt-0.5 line-clamp-2 block text-sm text-base-content/80">{{ resultSummary(message) }}</span>

                            <span v-if="resultMedia(message).length" class="mt-1 flex flex-wrap gap-1">
                                <span
                                    v-for="item in resultMedia(message)"
                                    :key="item.id || item.media_path"
                                    class="rounded bg-base-300/60 px-1.5 py-0.5 text-[10px] text-base-content/70"
                                >
                                    {{ isVoiceItem(item) ? 'Voice' : (item.media_kind === 'media' ? 'Attachment' : 'Media') }}
                                </span>
                            </span>
                        </span>
                    </button>
                </div>
            </section>

            <!-- ── Pinned ── -->
            <section v-else-if="activeTab === 'pinned'" class="space-y-4">
                <button type="button" class="btn btn-ghost btn-xs -ml-1 gap-1" @click="activeTab = 'settings'">
                    <LucideIcons name="chevron-left" class="h-3.5 w-3.5" />
                    Back to settings
                </button>

                <div>
                    <h3 class="text-sm font-semibold">Pinned messages</h3>
                    <p class="text-xs text-base-content/60">Pinned messages are visible to everyone in this conversation.</p>
                </div>

                <form class="space-y-2" @submit.prevent="loadPinned">
                    <input
                        v-model="pinnedTerm"
                        type="search"
                        class="input input-bordered input-sm w-full"
                        placeholder="Search pinned messages"
                        aria-label="Search pinned messages"
                    >

                    <div class="grid grid-cols-2 gap-2">
                        <label class="block">
                            <span class="mb-1 block text-xs font-medium text-base-content/60">Type</span>
                            <select v-model="pinnedType" class="select select-bordered select-sm w-full" aria-label="Pinned type">
                                <option v-for="type in pinnedTypeOptions" :key="type" :value="type">
                                    {{ type === 'all' ? 'All types' : type }}
                                </option>
                            </select>
                        </label>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="block">
                                <span class="mb-1 block text-xs font-medium text-base-content/60">From</span>
                                <input v-model="pinnedFrom" type="date" class="input input-bordered input-sm w-full" aria-label="Pinned from date">
                            </label>
                            <label class="block">
                                <span class="mb-1 block text-xs font-medium text-base-content/60">To</span>
                                <input v-model="pinnedTo" type="date" class="input input-bordered input-sm w-full" aria-label="Pinned to date">
                            </label>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm w-full gap-1.5" :disabled="pinnedLoading">
                        <span v-if="pinnedLoading" class="loading loading-spinner loading-xs"></span>
                        <LucideIcons v-else name="filter" class="h-4 w-4" />
                        Apply filters
                    </button>
                </form>

                <p v-if="!pinnedResults.length && !pinnedLoading" class="text-xs text-base-content/60">
                    No pinned messages yet.
                </p>

                <div data-pinned-results class="space-y-3">
                    <div v-for="group in pinnedGroups" :key="group.key" class="space-y-1.5">
                        <p class="sticky top-0 bg-base-100 py-1 text-[11px] font-semibold uppercase tracking-wide text-base-content/50">
                            {{ group.label }}
                        </p>

                        <div
                            v-for="message in group.messages"
                            :key="message.id"
                            class="flex items-start gap-2 rounded-lg border border-base-300 px-2.5 py-2"
                        >
                            <img
                                :src="message.sender?.profile_picture_url || '/images/avatar/default.jpg'"
                                alt=""
                                class="mt-0.5 h-7 w-7 shrink-0 rounded-full object-cover"
                                loading="lazy"
                            >

                            <div class="min-w-0 flex-1">
                                <div class="flex items-baseline justify-between gap-2">
                                    <span class="truncate text-xs font-semibold">{{ displayName(message.sender, 'Unknown') }}</span>
                                    <span class="shrink-0 text-[11px] text-base-content/50">{{ formatClock(message.created_at) }}</span>
                                </div>
                                <span class="mt-0.5 line-clamp-2 block text-sm text-base-content/80">{{ resultSummary(message) }}</span>

                                <span v-if="resultMedia(message).length" class="mt-1 flex flex-wrap gap-1">
                                    <span
                                        v-for="item in resultMedia(message)"
                                        :key="item.id || item.media_path"
                                        class="rounded bg-base-300/60 px-1.5 py-0.5 text-[10px] text-base-content/70"
                                    >
                                        {{ isVoiceItem(item) ? 'Voice' : (item.media_kind === 'media' ? 'Attachment' : 'Media') }}
                                    </span>
                                </span>

                                <div class="mt-2 flex gap-1">
                                    <button type="button" class="btn btn-ghost btn-xs gap-1" @click="jumpToMessage(message)">
                                        <LucideIcons name="arrow-up-right" class="h-3.5 w-3.5" />
                                        Jump
                                    </button>
                                    <button
                                        type="button"
                                        data-pinned-unpin
                                        class="btn btn-ghost btn-xs gap-1 text-error"
                                        @click="unpinMessage(message)"
                                    >
                                        <LucideIcons name="pin-off" class="h-3.5 w-3.5" />
                                        Unpin
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- ── Media ── -->
            <section v-else-if="activeTab === 'media'" class="space-y-4">
                <div ref="mediaFilterMenu" class="relative inline-flex" data-media-filter>
                    <button
                        type="button"
                        class="btn btn-ghost btn-sm gap-1.5 border border-base-300"
                        aria-haspopup="menu"
                        :aria-expanded="mediaFilterOpen"
                        @click="mediaFilterOpen = !mediaFilterOpen"
                    >
                        <LucideIcons :name="activeMediaFilter.icon" class="h-3.5 w-3.5" />
                        <span class="text-xs font-medium">{{ activeMediaFilter.label }}</span>
                        <LucideIcons name="chevron-down" class="h-3.5 w-3.5" />
                    </button>

                    <div
                        v-if="mediaFilterOpen"
                        class="absolute left-0 top-full z-20 mt-1 w-40 overflow-hidden rounded-xl border border-base-300 bg-base-100 p-1 shadow-xl"
                        role="menu"
                        aria-label="Media filters"
                    >
                        <button
                            v-for="option in mediaFilterOptions"
                            :key="option.value"
                            type="button"
                            role="menuitemradio"
                            :aria-checked="mediaFilter === option.value"
                            class="flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-left text-xs transition"
                            :class="mediaFilter === option.value ? 'bg-primary/10 text-primary' : 'hover:bg-base-200'"
                            @click="selectMediaFilter(option.value)"
                        >
                            <LucideIcons :name="option.icon" class="h-3.5 w-3.5" />
                            {{ option.label }}
                            <LucideIcons v-if="mediaFilter === option.value" name="check" class="ml-auto h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>

                <p v-if="galleryLoading" class="text-xs text-base-content/60">Loading media…</p>
                <p v-else-if="mediaFilter === 'links' && !gallery.links.length" class="text-xs text-base-content/60">{{ emptyGalleryText }}</p>
                <p v-else-if="mediaFilter !== 'links' && !filteredEntries.length" class="text-xs text-base-content/60">{{ emptyGalleryText }}</p>

                <!-- Photos and videos -->
                <template v-if="mediaFilter === 'all' || mediaFilter === 'images' || mediaFilter === 'videos'">
                    <div data-bleep-media class="space-y-3">
                        <div v-for="group in filteredEntries" :key="group.key" class="space-y-1.5">
                            <p class="sticky top-0 z-1 rounded-full bg-base-100/90 px-2 py-1 text-[11px] font-medium text-base-content/60 backdrop-blur">
                                {{ group.label }}
                            </p>

                            <div class="grid grid-cols-3 gap-1.5">
                                <div
                                    v-for="entry in group.entries"
                                    :key="entry.key"
                                    role="button"
                                    tabindex="0"
                                    class="group relative aspect-square cursor-pointer overflow-hidden rounded-lg bg-base-200 transition hover:ring-2 hover:ring-primary/50 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                    :title="`Open media from ${formatTime(entry.message.created_at)}`"
                                    :data-media-index="mediaTileIndexByKey.get(entry.key)"
                                    :data-media-type="mediaTileType(entry.item)"
                                    :data-media-src="mediaTileSrc(entry.item)"
                                    :data-media-original="mediaTileSrc(entry.item)"
                                    :data-media-alt="entry.item.media_type || 'Chat attachment'"
                                    @keydown.enter.prevent="openMediaTile"
                                    @keydown.space.prevent="openMediaTile"
                                >
                                    <img
                                        v-if="isImageItem(entry.item)"
                                        :src="mediaTileSrc(entry.item)"
                                        alt=""
                                        loading="lazy"
                                        class="pointer-events-none h-full w-full object-cover"
                                    >
                                    <template v-else>
                                        <video
                                            :src="mediaThumbSrc(entry.item)"
                                            class="pointer-events-none h-full w-full object-cover"
                                            preload="metadata"
                                            muted
                                            playsinline
                                            aria-hidden="true"
                                        ></video>
                                        <span class="pointer-events-none absolute inset-0 grid place-items-center bg-black/20 text-white">
                                            <LucideIcons name="play" class="h-5 w-5 drop-shadow" />
                                        </span>
                                    </template>

                                    <img
                                        v-if="entry.message.sender?.profile_picture_url"
                                        :src="entry.message.sender.profile_picture_url"
                                        alt=""
                                        class="pointer-events-none absolute left-1 top-1 z-1 h-5 w-5 rounded-full object-cover ring-1 ring-black/40"
                                    >
                                    <span
                                        v-else
                                        class="pointer-events-none absolute left-1 top-1 z-1 grid h-5 w-5 place-items-center rounded-full bg-black/55 text-white"
                                    >
                                        <LucideIcons name="user" class="h-3 w-3" />
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>

                <!-- Files -->
                <template v-else-if="mediaFilter === 'files'">
                    <div v-for="group in filteredEntries" :key="group.key" class="space-y-1.5">
                        <p class="sticky top-0 z-1 rounded-full bg-base-100/90 px-2 py-1 text-[11px] font-medium text-base-content/60 backdrop-blur">
                            {{ group.label }}
                        </p>

                        <button
                            v-for="entry in group.entries"
                            :key="entry.key"
                            type="button"
                            class="flex w-full items-center gap-2 rounded-lg border border-base-300 px-3 py-2 text-left text-sm hover:bg-base-200"
                            @click="jumpToMessage(entry.message)"
                        >
                            <LucideIcons name="file" class="h-4 w-4 shrink-0 text-base-content/60" />
                            <span class="min-w-0 flex-1 truncate">{{ entry.item.media_path?.split('/').pop() || 'Attachment' }}</span>
                            <span class="text-xs text-base-content/50">{{ formatTime(entry.message.created_at) }}</span>
                        </button>
                    </div>
                </template>

                <!-- Links -->
                <template v-else-if="mediaFilter === 'links'">
                    <a
                        v-for="message in gallery.links"
                        :key="message.id"
                        :href="message.shared_bleep?.url || '#'"
                        class="block rounded-lg border border-base-300 px-3 py-2 text-sm hover:bg-base-200"
                        :target="message.shared_bleep ? '_blank' : undefined"
                        rel="noopener"
                    >
                        <span class="block truncate font-medium">
                            {{ message.shared_bleep ? `Bleep by ${message.shared_bleep.author_name}` : messageExcerpt(message) }}
                        </span>
                        <span class="text-xs text-base-content/50">
                            {{ displayName(message.sender, 'Unknown') }} · {{ formatTime(message.created_at) }}
                        </span>
                    </a>
                </template>
            </section>
        </div>
    </aside>
</template>
