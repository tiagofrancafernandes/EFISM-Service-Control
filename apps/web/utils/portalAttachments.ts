import { MAX_REPLY_FILES } from '../composables/useTicketTimeline';

/** Mirrors `config/attachments.php` (10 MB, images / audio / PDF). The API stays the source of truth. */
export const MAX_FILE_BYTES = 10240 * 1024;

export const ALLOWED_MIME_TYPES = [
    'image/jpeg',
    'image/png',
    'image/gif',
    'image/webp',
    'application/pdf',
    'audio/mpeg',
    'audio/mp4',
    'audio/x-m4a',
    'audio/wav',
    'audio/x-wav',
    'audio/ogg',
    'audio/webm',
];

export type FileIssue = 'tooMany' | 'tooLarge' | 'type';

/**
 * Returns the i18n key of the first problem found in the selection, or null when every file can be sent.
 */
export function findFileIssue(files: File[]): string | null {
    if (files.length > MAX_REPLY_FILES) {
        return 'portal.validation.filesTooMany';
    }

    for (const file of files) {
        if (file.size > MAX_FILE_BYTES) {
            return 'portal.validation.fileTooLarge';
        }

        if (file.type !== '' && !ALLOWED_MIME_TYPES.includes(file.type)) {
            return 'portal.validation.fileType';
        }
    }

    return null;
}
