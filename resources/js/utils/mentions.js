/**
 * Plain-text @mention helpers.
 *
 * Bodies stay plain text in the database. These helpers only decide which runs
 * look like a mention so the UI can bold them without ever binding HTML.
 */

const MENTION_PATTERN = /@[A-Za-z0-9_.-]{1,32}/g;

/**
 * Split text into `{ text, mention }` runs.
 *
 * @param {string} text
 * @returns {Array<{ text: string, mention: boolean }>}
 */
export function mentionSegments(text) {
    const body = String(text || '');

    if (!body) {
        return [];
    }

    const runs = [];
    const pattern = new RegExp(MENTION_PATTERN.source, 'g');
    let cursor = 0;
    let match;

    while ((match = pattern.exec(body)) !== null) {
        const start = match.index;

        // Ignore an @ inside a word or an email address.
        if (start > 0 && /[A-Za-z0-9_.-]/.test(body[start - 1])) {
            continue;
        }

        if (start > cursor) {
            runs.push({ text: body.slice(cursor, start), mention: false });
        }

        runs.push({ text: match[0], mention: true });
        cursor = start + match[0].length;
    }

    if (cursor < body.length) {
        runs.push({ text: body.slice(cursor), mention: false });
    }

    return runs;
}
