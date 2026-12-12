/**
 * Read the title/artist/album tags embedded in an audio file.
 *
 * Browsers do not expose ID3 or container tags through the media element, so
 * this parses the common formats before the upload starts: MP3 (ID3v2), FLAC
 * and Ogg/Opus (Vorbis comments), M4A (MP4 atoms) and WAV (RIFF INFO).
 * Unknown formats simply return null and the UI falls back to "not provided".
 */

const MAX_SCAN_BYTES = 2 * 1024 * 1024;

const AUDIO_EXTENSIONS = /\.(mp3|mpeg|wav|flac|aac|m4a|alac|ogg|oga|opus|aiff|aif|wma)$/i;

const TEXT_FIELDS = ['title', 'artist', 'album', 'album_artist', 'year', 'genre', 'track'];

const VORBIS_FIELDS = {
    TITLE: 'title',
    ARTIST: 'artist',
    ALBUM: 'album',
    ALBUMARTIST: 'album_artist',
    ALBUM_ARTIST: 'album_artist',
    DATE: 'year',
    YEAR: 'year',
    GENRE: 'genre',
    TRACKNUMBER: 'track',
};

const ID3_FIELDS = {
    TIT2: 'title',
    TT2: 'title',
    TPE1: 'artist',
    TP1: 'artist',
    TALB: 'album',
    TAL: 'album',
    TPE2: 'album_artist',
    TP2: 'album_artist',
    TDRC: 'year',
    TYER: 'year',
    TYE: 'year',
    TCON: 'genre',
    TCO: 'genre',
    TRCK: 'track',
    TRK: 'track',
};

const MP4_FIELDS = {
    '\u00a9nam': 'title',
    '\u00a9ART': 'artist',
    '\u00a9alb': 'album',
    aART: 'album_artist',
    '\u00a9day': 'year',
    '\u00a9gen': 'genre',
    trkn: 'track',
};

const WAV_FIELDS = {
    INAM: 'title',
    IART: 'artist',
    IPRD: 'album',
    ICRD: 'year',
    IGNR: 'genre',
    ITRK: 'track',
};

const normalizeText = (value) => {
    const text = String(value ?? '')
        .replace(/\u0000+/g, '')
        .replace(/\s+/g, ' ')
        .trim();

    return text || null;
};

const ascii = (bytes, start, length) => {
    let out = '';

    for (let i = 0; i < length && start + i < bytes.length; i++) {
        out += String.fromCharCode(bytes[start + i]);
    }

    return out;
};

const startsWith = (bytes, offset, value) => {
    if (offset + value.length > bytes.length) return false;

    return value.every((byte, index) => bytes[offset + index] === byte);
};

const indexOfBytes = (bytes, needle, from = 0, to = bytes.length) => {
    const limit = Math.min(to, bytes.length) - needle.length;

    for (let i = Math.max(0, from); i <= limit; i++) {
        if (needle.every((byte, index) => bytes[i + index] === byte)) return i;
    }

    return -1;
};

const syncSafe = (view, offset) => (
    ((view.getUint8(offset) & 0x7f) << 21)
    | ((view.getUint8(offset + 1) & 0x7f) << 14)
    | ((view.getUint8(offset + 2) & 0x7f) << 7)
    | (view.getUint8(offset + 3) & 0x7f)
);

const decodeId3Text = (bytes) => {
    if (!bytes.length) return null;

    const encoding = bytes[0];
    const body = bytes.subarray(1);

    if (encoding === 1 || encoding === 2) {
        let littleEndian = encoding === 1;

        if (body[0] === 0xff && body[1] === 0xfe) littleEndian = true;
        if (body[0] === 0xfe && body[1] === 0xff) littleEndian = false;

        return normalizeText(new TextDecoder(littleEndian ? 'utf-16le' : 'utf-16be').decode(body));
    }

    if (encoding === 3) {
        return normalizeText(new TextDecoder('utf-8').decode(body));
    }

    return normalizeText(new TextDecoder('windows-1252').decode(body));
};

const readId3 = (bytes) => {
    if (ascii(bytes, 0, 3) !== 'ID3') return null;

    const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
    const major = view.getUint8(3);
    const flags = view.getUint8(5);
    const size = syncSafe(view, 6);

    let offset = 10;

    if (flags & 0x40) {
       // Extended header: a 4-byte size on v2.3, syncsafe on v2.4.
        offset += major === 4 ? syncSafe(view, offset) : view.getUint32(offset) + 4;
    }

    const end = Math.min(bytes.length, offset + size);
    const result = {};
    const headerSize = major === 2 ? 6 : 10;

    while (offset + headerSize <= end) {
        const id = ascii(bytes, offset, major === 2 ? 3 : 4);

        if (!/^[A-Z0-9]{3,4}$/.test(id)) break;

        const frameSize = major === 4
            ? syncSafe(view, offset + 4)
            : ((bytes[offset + 4] << 24) | (bytes[offset + 5] << 16) | (bytes[offset + 6] << 8) | bytes[offset + 7]) >>> 0;

        if (frameSize <= 0) break;

        const frameStart = offset + headerSize;
        const frameEnd = Math.min(frameStart + frameSize, end);
        const field = ID3_FIELDS[id];

        if (field && !result[field]) {
            result[field] = decodeId3Text(bytes.subarray(frameStart, frameEnd));
        }

        offset = frameStart + frameSize;
    }

    return result;
};

const parseVorbisComments = (bytes, start, end) => {
    const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
    const result = {};

    if (start + 4 > end) return result;

    const vendorLength = view.getUint32(start, true);
    let offset = start + 4 + vendorLength;

    if (offset + 4 > end) return result;

    const count = view.getUint32(offset, true);
    offset += 4;

    for (let i = 0; i < count && offset + 4 <= end; i++) {
        const length = view.getUint32(offset, true);
        offset += 4;

        if (offset + length > end) break;

        const entry = new TextDecoder('utf-8').decode(bytes.subarray(offset, offset + length));
        offset += length;

        const equals = entry.indexOf('=');

        if (equals <= 0) continue;

        const field = VORBIS_FIELDS[entry.slice(0, equals).toUpperCase()];
        const value = normalizeText(entry.slice(equals + 1));

        if (field && value && !result[field]) {
            result[field] = value;
        }
    }

    return result;
};

const readFlac = (bytes) => {
    if (ascii(bytes, 0, 4) !== 'fLaC') return null;

    const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
    let offset = 4;
    const result = {};

    while (offset + 4 <= bytes.length) {
        const header = bytes[offset];
        const last = Boolean(header & 0x80);
        const type = header & 0x7f;
        const length = (bytes[offset + 1] << 16) | (bytes[offset + 2] << 8) | bytes[offset + 3];

        offset += 4;

        if (type === 4) {
            Object.assign(result, parseVorbisComments(bytes, offset, Math.min(offset + length, bytes.length)));
        }

        offset += length;

        if (last) break;
    }

    return result;
};

const readOgg = (bytes) => {
    if (ascii(bytes, 0, 4) !== 'OggS') return null;

    const vorbis = [0x03, 0x76, 0x6f, 0x72, 0x62, 0x69, 0x73];
    const opus = [0x4f, 0x70, 0x75, 0x73, 0x54, 0x61, 0x67, 0x73];

    const vorbisAt = indexOfBytes(bytes, vorbis);
    const opusAt = indexOfBytes(bytes, opus);

    if (opusAt >= 0 && (vorbisAt < 0 || opusAt < vorbisAt)) {
        return parseVorbisComments(bytes, opusAt + opus.length, bytes.length);
    }

    if (vorbisAt >= 0) {
        return parseVorbisComments(bytes, vorbisAt + vorbis.length, bytes.length);
    }

    return null;
};

const readWav = (bytes) => {
    if (ascii(bytes, 0, 4) !== 'RIFF' || ascii(bytes, 8, 4) !== 'WAVE') return null;

    const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
    let offset = 12;
    const result = {};

    while (offset + 8 <= bytes.length) {
        const id = ascii(bytes, offset, 4);
        const size = view.getUint32(offset + 4, true);
        const body = offset + 8;
        const end = Math.min(body + size, bytes.length);

        if (id === 'LIST' && ascii(bytes, body, 4) === 'INFO') {
            let cursor = body + 4;

            while (cursor + 8 <= end) {
                const subId = ascii(bytes, cursor, 4);
                const subSize = view.getUint32(cursor + 4, true);
                const subBody = cursor + 8;
                const subEnd = Math.min(subBody + subSize, end);
                const field = WAV_FIELDS[subId];

                if (field && !result[field]) {
                    result[field] = normalizeText(new TextDecoder('utf-8').decode(bytes.subarray(subBody, subEnd)));
                }

                cursor = subBody + subSize + (subSize % 2);
            }
        }

        offset = body + size + (size % 2);
    }

    return result;
};

const readMp4 = (bytes) => {
    const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
    const result = {};
    const containers = new Set(['moov', 'udta', 'trak', 'mdia']);

    const walk = (start, end, depth) => {
        if (depth > 6) return;

        let offset = start;

        while (offset + 8 <= end && offset + 8 <= bytes.length) {
            let size = view.getUint32(offset);
            const type = ascii(bytes, offset + 4, 4);
            let header = 8;

            if (size === 1) {
                if (offset + 16 > end) break;

                size = Number(view.getBigUint64(offset + 8));
                header = 16;
            } else if (size === 0) {
                size = end - offset;
            }

            if (size < header || offset + size > end) break;

            const bodyStart = offset + header;
            const bodyEnd = offset + size;

            if (type === 'ilst') {
                readIlst(bodyStart, bodyEnd);
            } else if (type === 'meta') {
                walk(bodyStart + 4, bodyEnd, depth + 1);
            } else if (containers.has(type)) {
                walk(bodyStart, bodyEnd, depth + 1);
            }

            offset += size;
        }
    };

    const readIlst = (start, end) => {
        let offset = start;

        while (offset + 8 <= end) {
            const size = view.getUint32(offset);
            const type = ascii(bytes, offset + 4, 4);

            if (size < 8 || offset + size > end) break;

            const field = MP4_FIELDS[type];
            const itemStart = offset + 8;
            const itemEnd = offset + size;

            if (field) {
                let cursor = itemStart;

                while (cursor + 8 <= itemEnd) {
                    const dataSize = view.getUint32(cursor);
                    const dataType = ascii(bytes, cursor + 4, 4);

                    if (dataSize < 8 || cursor + dataSize > itemEnd) break;

                    if (dataType === 'data') {
                        const payloadStart = cursor + 16; // version/flags + locale
                        const payloadEnd = cursor + dataSize;

                        if (payloadStart <= payloadEnd) {
                            if (field === 'track') {
                                const payload = bytes.subarray(cursor + 8, payloadEnd);
                                const track = payload.length >= 4
                                    ? (payload[payload.length - 4] << 8) | payload[payload.length - 3]
                                    : 0;

                                if (track > 0) result.track = String(track);
                            } else {
                                result[field] = normalizeText(
                                    new TextDecoder('utf-8').decode(bytes.subarray(payloadStart, payloadEnd)),
                                );
                            }
                        }

                        break;
                    }

                    cursor += dataSize;
                }
            }

            offset += size;
        }
    };

    walk(0, bytes.length, 0);

    return result;
};

const sanitize = (metadata) => {
    if (!metadata) return null;

    const result = {};

    TEXT_FIELDS.forEach((field) => {
        const value = normalizeText(metadata[field]);

        if (value) result[field] = value.slice(0, 255);
    });

    return Object.keys(result).length ? result : null;
};

export async function readAudioMetadata(file) {
    if (!file || typeof file.slice !== 'function') return null;

    const isAudio = file.type?.startsWith('audio/') || AUDIO_EXTENSIONS.test(file.name || '');

    if (!isAudio) return null;

    let bytes = null;

    try {
        const buffer = await file.slice(0, MAX_SCAN_BYTES).arrayBuffer();
        bytes = new Uint8Array(buffer);
    } catch {
        return null;
    }

    if (!bytes.length) return null;

    try {
        let metadata = null;
        const head = ascii(bytes, 0, 4);

        if (head.startsWith('ID3')) {
            metadata = readId3(bytes);
        } else if (head === 'fLaC') {
            metadata = readFlac(bytes);
        } else if (head === 'RIFF') {
            metadata = readWav(bytes);
        } else if (head === 'OggS') {
            metadata = readOgg(bytes);
        } else {
            metadata = readMp4(bytes);
        }

        return sanitize(metadata);
    } catch {
        return null;
    }
}
