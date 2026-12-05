import { describe, expect, it } from 'vitest';
import { fill, link, normalize } from '../../resources/js/whatsapp';

describe('whatsapp', () => {
    it('writes Iraqi numbers with the country code', () => {
        for (const n of ['0770 123 4567', '+964 770 123 4567', '00964-770-123-4567', '7701234567', '9647701234567']) {
            expect(normalize(n)).toBe('9647701234567');
        }
        expect(normalize('123')).toBeNull();
        expect(normalize('')).toBeNull();
    });

    it('builds a wa.me link with the text', () => {
        expect(link('07701234567', 'وصل 12')).toBe('https://wa.me/9647701234567?text=%D9%88%D8%B5%D9%84%2012');
        expect(link('x', 'hi')).toBeNull();
        expect(fill('{name} owes {balance}', { name: 'Ali', balance: '5,000' })).toBe('Ali owes 5,000');
    });
});
