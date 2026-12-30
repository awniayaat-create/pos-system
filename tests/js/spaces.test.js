import { describe, expect, it } from 'vitest';
import { activeItem, findScreens, groupMenu } from '../../resources/js/ui/spaces';
import { brandPalette, contrast } from '../../resources/js/ui/brand';

const menu = [
    { key: 'dashboard', label: 'لوحة التحكم', route: 'dashboard', group: 'main', section: null },
    { key: 'products', label: 'المنتجات', route: 'admin.products.index', group: 'catalog', section: null },
    { key: 'pricelists', label: 'قوائم الأسعار', route: 'admin.pricelists.index', group: 'catalog', section: 'الأسعار والعروض' },
    { key: 'stock', label: 'المخزون', route: 'admin.stock.index', group: 'inventory', section: null },
    { key: 'expiry', label: 'قريبة الانتهاء', route: 'admin.stock.expiry', group: 'inventory', section: null },
];

describe('spaces of the back office', () => {
    it('groups the menu into spaces and sections, in the order given', () => {
        const spaces = groupMenu(menu);
        expect(spaces.map((s) => s.key)).toEqual(['main', 'catalog', 'inventory']);
        expect(spaces[1].sections.map((s) => [s.label, s.items.length])).toEqual([[null, 1], ['الأسعار والعروض', 1]]);
    });

    it('lights exactly one item: the same route first, else the closest one around it', () => {
        expect(activeItem(menu, 'admin.stock.expiry').key).toBe('expiry');
        expect(activeItem(menu, 'admin.stock.moves').key).toBe('stock');
        expect(activeItem(menu, 'admin.products.edit').key).toBe('products');
        expect(activeItem(menu, 'profile.edit')).toBeNull();
        expect(activeItem(menu, undefined)).toBeNull();
    });

    it('finds screens however hamzas and ة are typed, by name before by space', () => {
        expect(findScreens(menu, 'قوايم الاسعار')).toEqual([]);
        expect(findScreens(menu, 'قوائم الاسعار').map((i) => i.key)).toEqual(['pricelists']);
        expect(findScreens(menu, 'لوحه').map((i) => i.key)).toEqual(['dashboard']);
        const labels = { catalog: 'المنتجات', inventory: 'المخزون', main: '' };
        expect(findScreens(menu, 'المنتجات', (g) => labels[g]).map((i) => i.key)).toEqual(['products', 'pricelists']);
        expect(findScreens(menu, '  ')).toEqual([]);
    });
});

describe('brand colour', () => {
    it.each(['#2340d9', '#000000', '#ffffff', '#ffd400', '#0f766e', '#b5402a'])('%s stays readable by day and by night', (hex) => {
        const p = brandPalette(hex);
        expect(contrast(p.brand, p['brand-fg'])).toBeGreaterThanOrEqual(3);
        expect(contrast(p['brand-night'], [20, 26, 51])).toBeGreaterThanOrEqual(4.3);
        expect(contrast(p['brand-deep'], [255, 255, 255])).toBeGreaterThanOrEqual(7);
        expect(contrast(p.brand, p['brand-spark'])).toBeGreaterThanOrEqual(2.5);
    });

    it('ignores what is not a colour', () => {
        expect(brandPalette('red')).toBeNull();
        expect(brandPalette(null)).toBeNull();
    });
});
