import { describe, expect, it } from 'vitest';
import en from '../i18n/locales/en.json';
import ptBR from '../i18n/locales/pt-BR.json';

function collectKeys(node: Record<string, unknown>, prefix = ''): string[] {
    const keys: string[] = [];

    for (const [key, value] of Object.entries(node)) {
        const path = prefix ? `${prefix}.${key}` : key;

        if (typeof value === 'object' && value !== null) {
            keys.push(...collectKeys(value as Record<string, unknown>, path));
            continue;
        }

        keys.push(path);
    }

    return keys;
}

function collectValues(node: Record<string, unknown>): string[] {
    const values: string[] = [];

    for (const value of Object.values(node)) {
        if (typeof value === 'object' && value !== null) {
            values.push(...collectValues(value as Record<string, unknown>));
            continue;
        }

        values.push(String(value));
    }

    return values;
}

describe('site locales', () => {
    it('exposes the same keys in pt-BR and en', () => {
        expect(collectKeys(ptBR).sort()).toEqual(collectKeys(en).sort());
    });

    it('has no empty translations', () => {
        expect(collectValues(en).every((value) => value.trim() !== '')).toBe(true);
        expect(collectValues(ptBR).every((value) => value.trim() !== '')).toBe(true);
    });
});
