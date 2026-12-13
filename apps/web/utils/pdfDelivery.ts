/**
 * Hands a generated PDF to the user: a download/open link, or the native share sheet when the device supports it.
 */
export function deliverPdf(blob: Blob, filename: string): void {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');

    link.href = url;
    link.download = filename;
    link.rel = 'noopener';
    link.target = '_blank';

    document.body.appendChild(link);
    link.click();
    link.remove();

    // The browser needs a moment to start the download before the object URL is released.
    setTimeout(() => URL.revokeObjectURL(url), 60_000);
}

export function canSharePdf(blob: Blob, filename: string): boolean {
    if (typeof navigator === 'undefined' || typeof navigator.canShare !== 'function') {
        return false;
    }

    return navigator.canShare({ files: [new File([blob], filename, { type: 'application/pdf' })] });
}

/**
 * Returns false when the user dismissed the share sheet (AbortError); other failures are thrown.
 */
export async function sharePdf(blob: Blob, filename: string, title: string): Promise<boolean> {
    const file = new File([blob], filename, { type: 'application/pdf' });

    try {
        await navigator.share({ files: [file], title });
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            return false;
        }

        throw error;
    }

    return true;
}
