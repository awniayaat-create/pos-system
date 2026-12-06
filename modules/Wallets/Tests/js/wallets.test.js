import { describe, expect, it } from 'vitest';
import { needsPrompt } from '../../resources/js/pos/wallets';

describe('wallet prompt', () => {
    it('opens for a QR, a required transfer number or a gateway set up on the server', () => {
        expect(needsPrompt({ type: 'transfer' }, {})).toBe(false);
        expect(needsPrompt({ type: 'transfer', merchant_qr: '0780' }, {})).toBe(true);
        expect(needsPrompt({ type: 'transfer', require_reference: true }, {})).toBe(true);
        expect(needsPrompt({ type: 'transfer', wallet: 'zaincash' }, { zaincash: false })).toBe(false);
        expect(needsPrompt({ type: 'transfer', wallet: 'zaincash' }, { zaincash: true })).toBe(true);
        expect(needsPrompt({ type: 'transfer', wallet: 'qicard' }, { zaincash: true, qicard: false })).toBe(false);
        expect(needsPrompt({ type: 'transfer', wallet: 'qicard' }, { qicard: true })).toBe(true);
    });
});
