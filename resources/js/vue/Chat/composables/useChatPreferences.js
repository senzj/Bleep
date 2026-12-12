import { reactive, ref, watch } from 'vue';

const STORAGE_KEY = 'bleep_chat_prefs_v1';

export const BUBBLE_STYLES = [
    { value: 'default', label: 'Default', mine: 'chat-bubble-primary', theirs: 'chat-bubble-secondary' },
    { value: 'mint', label: 'Mint', mine: 'chat-bubble-success', theirs: 'chat-bubble-neutral' },
    { value: 'grape', label: 'Grape', mine: 'chat-bubble-secondary', theirs: 'chat-bubble-accent' },
    { value: 'mono', label: 'Monochrome', mine: 'chat-bubble-neutral', theirs: 'chat-bubble-base-300' },
    { value: 'ember', label: 'Ember', mine: 'chat-bubble-error', theirs: 'chat-bubble-base-300' },
];

export const CHAT_BACKGROUNDS = [
    { value: 'plain', label: 'Plain' },
    { value: 'dots', label: 'Dots' },
    { value: 'grid', label: 'Grid' },
    { value: 'lines', label: 'Notebook lines' },
    { value: 'gradient', label: 'Gradient' },
    { value: 'image', label: 'Image' },
];

export const GRADIENT_PRESETS = [
    { value: 'sunset', label: 'Sunset', angle: 135, from: '#fef3c7', to: '#f5d0a9' },
    { value: 'ocean', label: 'Ocean', angle: 160, from: '#cffafe', to: '#a5b4fc' },
    { value: 'forest', label: 'Forest', angle: 120, from: '#dcfce7', to: '#86efac' },
    { value: 'candy', label: 'Candy', angle: 145, from: '#fce7f3', to: '#ddd6fe' },
    { value: 'midnight', label: 'Midnight', angle: 180, from: '#1e293b', to: '#0f172a' },
];

export const IMAGE_BACKGROUND_PRESETS = [
    '/images/chat-backgrounds/aurora.jpg',
    '/images/chat-backgrounds/beach.jpg',
    '/images/chat-backgrounds/forest.jpg',
    '/images/chat-backgrounds/paper.jpg',
    '/images/chat-backgrounds/sky.jpg',
    '/images/chat-backgrounds/stars.jpg',
];

// One-tap combinations of background + bubble colour.
export const CHAT_THEME_PRESETS = [
    { value: 'classic', label: 'Classic', background: 'plain', bubbleStyle: 'default' },
    { value: 'midnight', label: 'Midnight', background: 'gradient', gradient: GRADIENT_PRESETS[4], bubbleStyle: 'mono' },
    { value: 'sand', label: 'Sand', background: 'gradient', gradient: GRADIENT_PRESETS[0], bubbleStyle: 'ember' },
    { value: 'mint', label: 'Mint', background: 'dots', bubbleStyle: 'mint' },
    { value: 'graph', label: 'Graph', background: 'grid', bubbleStyle: 'grape' },
];

export const DEFAULT_THEME = {
    version: 1,
    background: {
        type: 'plain',
        color: null,
        gradient: null,
        image_path: null,
    },
    bubbleStyle: 'default',
};

export const normalizeTheme = (theme) => ({
    ...DEFAULT_THEME,
    ...(theme || {}),
    background: {
        ...DEFAULT_THEME.background,
        ...(theme?.background || {}),
    },
});

const defaults = () => ({
    showSeen: true,
    nicknames: {},
    notes: {},
});

const read = () => {
    try {
        const stored = JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}');
        return {
            ...defaults(),
            ...stored,
            nicknames: { ...(stored.nicknames || {}) },
            notes: { ...(stored.notes || {}) },
        };
    } catch {
        return defaults();
    }
};

const preferences = reactive(read());

// The bubble colour follows whichever theme is currently painted (personal,
// shared, or a live draft preview). The chat surface publishes it here.
const activeTheme = ref(DEFAULT_THEME);

export const setActiveTheme = (theme) => {
    activeTheme.value = normalizeTheme(theme);
};

watch(
    preferences,
    (value) => {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify({
                showSeen: value.showSeen,
                nicknames: value.nicknames,
                notes: value.notes,
            }));
        } catch {
            // Storage can be unavailable in private mode; preferences still apply
            // for this tab.
        }
    },
    { deep: true }
);

const bubbleStyle = (name) => BUBBLE_STYLES.find((style) => style.value === name) || BUBBLE_STYLES[0];

/**
 * Resolve the theme a conversation should paint right now.
 *
 * Preview (a draft in settings) wins, then an admin-applied group theme unless
 * the member opted out, then the viewer's personal theme.
 */
export const activeThemeFor = (conversation, personalTheme = null, themePreview = null) => {
    if (themePreview) return normalizeTheme(themePreview);

    if (conversation?.shared_theme && !conversation?.theme_opt_out) {
        return normalizeTheme(conversation.shared_theme);
    }

    if (personalTheme) return normalizeTheme(personalTheme);

    return DEFAULT_THEME;
};

const imageUrl = (path) => {
    if (!path) return '';
    if (/^(https?:)?\/\//i.test(path) || path.startsWith('/')) return path;
    return `/storage/${String(path).replace(/^\/+/, '')}`;
};

export const themeStyle = (theme) => {
    const value = normalizeTheme(theme);
    const background = value.background || {};
    const style = {};

    if (background.color) {
        style['--chat-bg-color'] = background.color;
    }

    if (background.type === 'gradient' && background.gradient) {
        style['--chat-gradient-angle'] = `${background.gradient.angle ?? 135}deg`;
        style['--chat-gradient-from'] = background.gradient.from || '#fef3c7';
        style['--chat-gradient-to'] = background.gradient.to || '#f5d0a9';
    }

    if (background.type === 'image' && background.image_path) {
        style['--chat-bg-image'] = `url('${imageUrl(background.image_path)}')`;
    }

    return style;
};

export const useChatPreferences = () => {
    const bubbleClass = (mine, theme = activeTheme.value) => {
        const style = bubbleStyle(normalizeTheme(theme).bubbleStyle);
        return mine ? style.mine : style.theirs;
    };

    const nicknameFor = (user) => {
        if (!user) return '';
        const nickname = preferences.nicknames[user.id] ?? preferences.nicknames[String(user.id)];
        return (nickname || '').trim();
    };

    const displayName = (user, fallback = '') => nicknameFor(user) || user?.dname || user?.username || fallback;

    const setNickname = (userId, nickname) => {
        const trimmed = (nickname || '').trim();
        if (trimmed) {
            preferences.nicknames[String(userId)] = trimmed;
        } else {
            delete preferences.nicknames[String(userId)];
        }
    };

    const noteFor = (user) => {
        if (!user) return '';
        return (preferences.notes[user.id] ?? preferences.notes[String(user.id)] ?? '').trim();
    };

    const setNote = (userId, note) => {
        const trimmed = (note || '').trim();
        if (trimmed) {
            preferences.notes[String(userId)] = trimmed;
        } else {
            delete preferences.notes[String(userId)];
        }
    };

    const applyThemePreset = (preset) => {
        if (!preset) return;

        setActiveTheme({
            ...DEFAULT_THEME,
            background: preset.background === 'gradient'
                ? {
                    type: 'gradient',
                    gradient: {
                        angle: preset.gradient?.angle ?? 135,
                        from: preset.gradient?.from ?? '#fef3c7',
                        to: preset.gradient?.to ?? '#f5d0a9',
                    },
                }
                : { type: preset.background },
            bubbleStyle: preset.bubbleStyle,
        });
    };

    const reset = () => {
        preferences.showSeen = true;
        preferences.nicknames = {};
        preferences.notes = {};
        setActiveTheme(DEFAULT_THEME);
    };

    return {
        preferences,
        activeTheme,
        bubbleClass,
        nicknameFor,
        noteFor,
        displayName,
        setNickname,
        setNote,
        applyThemePreset,
        reset,
        setActiveTheme,
    };
};
