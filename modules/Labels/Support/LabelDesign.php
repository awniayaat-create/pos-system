<?php

namespace Modules\Labels\Support;

/**
 * What a label shows and how. The cashier-side twin that draws it is
 * resources/js/layout.js; both read the same keys.
 */
final class LabelDesign
{
    /** Layouts: standard sticker, big price, shelf edge, tiny (jewellery/cosmetics), weighed goods, clothing tag. */
    public const LAYOUTS = ['standard', 'price', 'shelf', 'small', 'weighed', 'tag'];

    public const FIELDS = ['shop', 'name', 'name_alt', 'variant', 'price', 'old_price', 'usd', 'barcode', 'barcode_text', 'sku', 'unit', 'date', 'text', 'category'];

    public const SYMBOLOGIES = ['auto', 'ean13', 'ean8', 'code128', 'qr'];

    /** @return array<string, mixed> */
    public static function defaults(string $layout = 'standard'): array
    {
        $on = fn (array $keys) => array_fill_keys($keys, true) + array_fill_keys(self::FIELDS, false);

        $fields = match ($layout) {
            'price' => $on(['name', 'price', 'old_price', 'barcode']),
            'shelf' => $on(['name', 'name_alt', 'variant', 'price', 'old_price', 'usd', 'barcode', 'barcode_text', 'unit', 'sku']),
            'small' => $on(['name', 'price', 'barcode']),
            'weighed' => $on(['shop', 'name', 'price', 'barcode', 'barcode_text', 'unit', 'date']),
            'tag' => $on(['shop', 'name', 'variant', 'price', 'old_price', 'barcode', 'barcode_text', 'sku']),
            default => $on(['shop', 'name', 'variant', 'price', 'old_price', 'barcode', 'barcode_text']),
        };

        return [
            'layout' => in_array($layout, self::LAYOUTS, true) ? $layout : 'standard',
            'fields' => array_merge(...array_map(fn ($k) => [$k => $fields[$k]], self::FIELDS)),
            'symbology' => 'auto',
            'font' => 1.0,
            'border' => $layout === 'shelf',
            'currency' => true,
            'text' => '',
            'date_label' => $layout === 'weighed' ? 'Packed on' : 'Expiry',
        ];
    }

    /** Keeps known keys with sane values; anything missing comes from the layout's defaults. */
    public static function normalize(array $design): array
    {
        $base = self::defaults((string) ($design['layout'] ?? 'standard'));
        $fields = [];
        foreach (self::FIELDS as $key) {
            $fields[$key] = (bool) ($design['fields'][$key] ?? $base['fields'][$key]);
        }

        return [
            'layout' => $base['layout'],
            'fields' => $fields,
            'symbology' => in_array($design['symbology'] ?? null, self::SYMBOLOGIES, true) ? $design['symbology'] : 'auto',
            'font' => round(min(1.6, max(0.6, (float) ($design['font'] ?? 1))), 2),
            'border' => (bool) ($design['border'] ?? $base['border']),
            'currency' => (bool) ($design['currency'] ?? true),
            'text' => mb_substr((string) ($design['text'] ?? ''), 0, 120),
            'date_label' => mb_substr((string) ($design['date_label'] ?? $base['date_label']), 0, 30),
        ];
    }

    /**
     * The ready-made templates a new shop starts with: the label printers and A4 sticker
     * sheets sold in Iraq (Xprinter rolls 40×30, 50×30, 30×20; A4 sheets of 21, 40 and 65).
     *
     * @return list<array<string, mixed>>
     */
    public static function presets(): array
    {
        $roll = fn ($name, $w, $h, $layout, $default = false) => ['name' => $name, 'media' => 'roll', 'width_mm' => $w, 'height_mm' => $h, 'gap_mm' => 2, 'columns' => 1, 'rows' => 1, 'margin_top_mm' => 0, 'margin_start_mm' => 0, 'spacing_x_mm' => 0, 'spacing_y_mm' => 0, 'is_default' => $default, 'design' => self::defaults($layout)];
        $sheet = fn ($name, $w, $h, $cols, $rows, $top, $start, $sx, $sy, $layout) => ['name' => $name, 'media' => 'sheet', 'width_mm' => $w, 'height_mm' => $h, 'gap_mm' => 0, 'columns' => $cols, 'rows' => $rows, 'margin_top_mm' => $top, 'margin_start_mm' => $start, 'spacing_x_mm' => $sx, 'spacing_y_mm' => $sy, 'is_default' => false, 'design' => self::defaults($layout)];

        return [
            $roll('Price sticker 40×30', 40, 30, 'standard', true),
            $roll('Big price 50×30', 50, 30, 'price'),
            $roll('Small 30×20 (cosmetics, accessories)', 30, 20, 'small'),
            $roll('Weighed goods 60×40', 60, 40, 'weighed'),
            $roll('Clothing tag 35×55', 35, 55, 'tag'),
            $sheet('Shelf labels A4 · 21 (70×42.4)', 70, 42.4, 3, 7, 0, 0, 0, 0, 'shelf'),
            $sheet('A4 sheet · 40 (52.5×29.7)', 52.5, 29.7, 4, 10, 0, 0, 0, 0, 'standard'),
            $sheet('A4 sheet · 65 (38.1×21.2)', 38.1, 21.2, 5, 13, 10.7, 4.7, 2.5, 0, 'small'),
        ];
    }
}
