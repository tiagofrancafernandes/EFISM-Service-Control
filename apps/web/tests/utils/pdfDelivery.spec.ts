import { afterEach, describe, expect, it, vi } from 'vitest';
import { canSharePdf, deliverPdf, sharePdf } from '../../utils/pdfDelivery';

const blob = new Blob(['%PDF-1.4'], { type: 'application/pdf' });

afterEach(() => {
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
    vi.useRealTimers();
});

describe('deliverPdf', () => {
    it('clicks a temporary download link with the filename and releases the object URL later', () => {
        vi.useFakeTimers();

        const create = vi.fn(() => 'blob:report');
        const revoke = vi.fn();

        vi.stubGlobal('URL', { createObjectURL: create, revokeObjectURL: revoke });

        const clicked: Array<{ href: string; download: string }> = [];

        vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) {
            clicked.push({ href: this.getAttribute('href') ?? '', download: this.download });
        });

        deliverPdf(blob, 'OS-0003.pdf');

        expect(create).toHaveBeenCalledWith(blob);
        expect(clicked).toEqual([{ href: 'blob:report', download: 'OS-0003.pdf' }]);
        expect(document.querySelector('a[download]')).toBeNull();
        expect(revoke).not.toHaveBeenCalled();

        vi.advanceTimersByTime(60_000);

        expect(revoke).toHaveBeenCalledWith('blob:report');
    });
});

describe('sharePdf', () => {
    it('reports whether the device can share files', () => {
        vi.stubGlobal('navigator', { canShare: () => true });

        expect(canSharePdf(blob, 'a.pdf')).toBe(true);

        vi.stubGlobal('navigator', {});

        expect(canSharePdf(blob, 'a.pdf')).toBe(false);
    });

    it('shares the file and returns true', async () => {
        const share = vi.fn().mockResolvedValue(undefined);

        vi.stubGlobal('navigator', { share });

        await expect(sharePdf(blob, 'a.pdf', 'OS-1')).resolves.toBe(true);
        expect(share.mock.calls[0][0].files[0].name).toBe('a.pdf');
    });

    it('returns false when the user dismisses the sheet and rethrows other failures', async () => {
        vi.stubGlobal('navigator', {
            share: vi.fn().mockRejectedValue(new DOMException('cancelled', 'AbortError')),
        });

        await expect(sharePdf(blob, 'a.pdf', 'OS-1')).resolves.toBe(false);

        vi.stubGlobal('navigator', { share: vi.fn().mockRejectedValue(new Error('boom')) });

        await expect(sharePdf(blob, 'a.pdf', 'OS-1')).rejects.toThrow('boom');
    });
});
