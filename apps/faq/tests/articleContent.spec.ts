import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { createTestI18n } from './helpers';
import ArticleBody from '../app/components/ArticleBody.vue';
import { isSafeHref, parseArticleContent, parseInline } from '../app/utils/articleContent';

const XSS_PAYLOAD = [
    '<script>window.__pwned = true</script>',
    '<img src=x onerror="window.__pwned = true">',
    '[click me](javascript:window.__pwned=true)',
    '[data](data:text/html;base64,PHNjcmlwdD4=)',
    '<a href="javascript:alert(1)" onclick="alert(2)">x</a>',
].join('\n\n');

describe('parseArticleContent', () => {
    it('returns no blocks for empty content', () => {
        expect(parseArticleContent('')).toEqual([]);
        expect(parseArticleContent(null)).toEqual([]);
        expect(parseArticleContent('   \n ')).toEqual([]);
    });

    it('splits paragraphs, headings and lists', () => {
        const blocks = parseArticleContent('# Title\n\nFirst line\nsecond line\n\n- one\n- two\n\n1. a\n2. b');

        expect(blocks.map((block) => block.type)).toEqual(['heading', 'paragraph', 'list', 'list']);
        expect(blocks[2]).toMatchObject({ ordered: false });
        expect(blocks[3]).toMatchObject({ ordered: true });
    });

    it('keeps fenced code as plain text', () => {
        const blocks = parseArticleContent('```\n<b>raw</b>\n```');

        expect(blocks).toEqual([{ type: 'code', text: '<b>raw</b>' }]);
    });

    it('parses bold, code and safe links inline', () => {
        const nodes = parseInline('a **b** `c` [d](https://x.test) https://y.test');

        expect(nodes.map((node) => node.type)).toEqual([
            'text',
            'bold',
            'text',
            'code',
            'text',
            'link',
            'text',
            'link',
        ]);
    });

    it('rejects unsafe protocols', () => {
        expect(isSafeHref('javascript:alert(1)')).toBe(false);
        expect(isSafeHref('data:text/html,x')).toBe(false);
        expect(isSafeHref('https://ok.test/a')).toBe(true);
        expect(isSafeHref('mailto:help@ok.test')).toBe(true);
    });
});

describe('ArticleBody sanitization', () => {
    it('renders the XSS payload as inert text', () => {
        const wrapper = mount(ArticleBody, {
            props: { content: XSS_PAYLOAD },
            global: { plugins: [createTestI18n()] },
        });
        const root = wrapper.element as HTMLElement;

        expect(root.querySelector('script')).toBeNull();
        expect(root.querySelector('img')).toBeNull();
        expect(root.querySelectorAll('[onerror], [onclick]')).toHaveLength(0);
        expect(root.querySelectorAll('a')).toHaveLength(0);
        expect(root.textContent).toContain('<script>window.__pwned = true</script>');
        expect((window as unknown as Record<string, unknown>).__pwned).toBeUndefined();
    });

    it('renders safe links with rel attributes and formatting', () => {
        const wrapper = mount(ArticleBody, {
            props: { content: 'Use **bold** and [docs](https://docs.test/a).\n\n- item' },
        });

        const link = wrapper.get('a');

        expect(link.attributes('href')).toBe('https://docs.test/a');
        expect(link.attributes('rel')).toContain('noopener');
        expect(wrapper.get('strong').text()).toBe('bold');
        expect(wrapper.findAll('li')).toHaveLength(1);
    });
});
