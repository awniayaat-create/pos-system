import { describe, expect, it } from 'vitest';
import { needsPrompt } from '../../resources/js/pos/wallets';

describe('wallet prompt', () => {
    it('opens for a QR, a required transfer number or an online ZainCash', () => {
        expect(needsPrompt({ type: 'transfer' }, false)).toBe(false);
        expect(needsPrompt({ type: 'transfer', merchant_qr: '0780' }, false)).toBe(true);
        expect(needsPrompt({ type: 'transfer', require_reference: true }, false)).toBe(true);
        expect(needsPrompt({ type: 'transfer', wallet: 'zaincash' }, false)).toBe(false);
        expect(needsPrompt({ type: 'transfer', wallet: 'zaincash' }, true)).toBe(true);
    });
});
