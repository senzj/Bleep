// Text/Markdown summary of a chat message for the clipboard. Media-only and
// shared-bleep messages have nothing selectable, so they fall back to a short
// readable label instead of copying an empty string.
import { copyTextToClipboard } from '../../../utils/clipboard.js';

const mediaLabel = (item) => {
    if (!item) return '[Media]';
    if (item.media_kind === 'voice') return '[Voice message]';

    const type = String(item.media_type || '');
    if (type.startsWith('image/')) return '[Image]';
    if (type.startsWith('video/')) return '[Video]';
    if (type.startsWith('audio/')) return '[Audio]';
    if (type) return '[File]';

    return '[Media]';
};

const messageMediaItems = (message) => {
    if (Array.isArray(message?.media_items) && message.media_items.length) {
        return message.media_items;
    }

    if (message?.media_path || message?.media_url) {
        return [{
            media_path: message.media_path,
            media_url: message.media_url,
            media_type: message.media_type,
            media_kind: message.media_kind,
        }];
    }

    return [];
};

export const messageClipboardText = (message) => {
    const body = String(message?.body ?? '').trim();
    if (body !== '') return body;

    const labels = messageMediaItems(message)
        .map((item) => mediaLabel(item))
        .filter(Boolean);

    if (labels.length) {
        return [...new Set(labels)].join('\n');
    }

    if (message?.shared_bleep) {
        return '[Shared bleep]';
    }

    return '';
};

export const copyMessageText = async (message) => {
    const text = messageClipboardText(message);
    if (!text) return false;

    return copyTextToClipboard(text);
};
