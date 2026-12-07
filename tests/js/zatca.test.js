import { describe, expect, it } from 'vitest';
import { zatcaQr } from '../../resources/js/zatca';

describe('zatcaQr', () => {
    it('matches the ZATCA sample', () => {
        expect(zatcaQr('Bobs Records', '310122393500003', '2022-04-25T15:30:00Z', 100000, 15000)).toBe(
            'AQxCb2JzIFJlY29yZHMCDzMxMDEyMjM5MzUwMDAwMwMUMjAyMi0wNC0yNVQxNTozMDowMFoEBzEwMDAuMDAFBjE1MC4wMA==',
        );
    });
    it('counts Arabic names in UTF-8 bytes', () => {
        const raw = atob(zatcaQr('مطعم', '300000000000003', '2026-12-07T10:00:00Z', 11500, 1500));
        expect(raw.charCodeAt(0)).toBe(1);
        expect(raw.charCodeAt(1)).toBe(8); // 4 Arabic letters, 2 bytes each
    });
});
