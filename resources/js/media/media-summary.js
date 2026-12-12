/**
 * Shared helpers for turning a message's attachments into the short phrase a
 * conversation list or notification shows.
 */

export const messageMediaItems = (message) => {
    if (!message) return [];

    if (Array.isArray(message.media_items) && message.media_items.length) {
        return message.media_items;
    }

    return message.media_path || message.media_url
        ? [{ media_kind: message.media_kind, media_type: message.media_type }]
        : [];
};

export const mediaKindOf = (item) => {
    const type = item?.media_type || '';
    const kind = item?.media_kind || '';

    if (kind === 'voice' || type.startsWith('audio/webm')) return 'voice';
    if (type.startsWith('image/')) return 'image';
    if (type.startsWith('video/')) return 'video';
    if (kind === 'audio' || type.startsWith('audio/')) return 'audio';

    return 'file';
};

const NOUNS = {
    voice: 'voice message',
    image: 'photo',
    video: 'video',
    audio: 'audio file',
    file: 'file',
};

/**
 * "Sent a voice message", "Sent a photo", "Sent 3 photos", and so on.
 */
export const sentMediaSummary = (message) => {
    const items = messageMediaItems(message);
    if (!items.length) return null;

    const kinds = items.map(mediaKindOf);
    const count = kinds.length;

    if (count > 1) {
        const allSame = kinds.every((kind) => kind === kinds[0]);

        if (allSame) {
            return `Sent ${count} ${NOUNS[kinds[0]]}s`;
        }

        return `Sent ${count} attachments`;
    }

    const kind = kinds[0];

    if (kind === 'audio') return 'Sent an audio file';
    if (kind === 'image') return 'Sent a photo';
    if (kind === 'video') return 'Sent a video';
    if (kind === 'voice') return 'Sent a voice message';

    return 'Sent a file';
};
