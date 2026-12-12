import { describe, expect, it } from 'vitest';
import { buildAppLinks, DEFAULT_APP_URLS, normalizeUrl } from '../app/utils/appLinks';

describe('normalizeUrl', () => {
    it('returns the trimmed url without trailing slashes', () => {
        expect(normalizeUrl('  https://app.example.com/// ', 'fallback')).toBe('https://app.example.com');
    });

    it.each([undefined, null, 42, '', '   ', 'app.example.com', 'javascript:alert(1)'])(
        'falls back for invalid value %s',
        (value) => {
            expect(normalizeUrl(value, 'http://fallback')).toBe('http://fallback');
        }
    );
});

describe('buildAppLinks', () => {
    it('builds every link from the runtime config', () => {
        const links = buildAppLinks({
            webUrl: 'https://desk.example.com/',
            faqUrl: 'https://faq.example.com',
            adminUrl: 'https://admin.example.com',
            mobileUrl: 'https://tech.example.com',
            apiUrl: 'https://api.example.com',
        });

        expect(links.web).toBe('https://desk.example.com');
        expect(links.portal).toBe('https://desk.example.com/portal');
        expect(links.login).toBe('https://desk.example.com/login');
        expect(links.register).toBe('https://desk.example.com/register');
        expect(links.faq).toBe('https://faq.example.com');
        expect(links.admin).toBe('https://admin.example.com');
        expect(links.mobile).toBe('https://tech.example.com');
        expect(links.api).toBe('https://api.example.com');
    });

    it('uses the development defaults when variables are missing', () => {
        const links = buildAppLinks({});

        expect(links.web).toBe(DEFAULT_APP_URLS.web);
        expect(links.admin).toBe('http://localhost:1802');
        expect(links.web).toBe('http://localhost:1803');
        expect(links.mobile).toBe('http://localhost:1804');
        expect(links.faq).toBe('http://localhost:1805');
        expect(links.api).toBe('http://localhost:1800');
        expect(links.portal).toBe('http://localhost:1803/portal');
    });

    it('uses the defaults when the config is null or undefined', () => {
        expect(buildAppLinks(null).faq).toBe(DEFAULT_APP_URLS.faq);
        expect(buildAppLinks(undefined).faq).toBe(DEFAULT_APP_URLS.faq);
    });

    it('falls back only for the invalid entries', () => {
        const links = buildAppLinks({ webUrl: 'https://desk.example.com', faqUrl: 'not-a-url' });

        expect(links.web).toBe('https://desk.example.com');
        expect(links.faq).toBe(DEFAULT_APP_URLS.faq);
    });
});
