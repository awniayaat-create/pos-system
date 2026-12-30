<?php

namespace Modules\Market\Actions;

use App\Core\Import\SheetReader;
use App\Core\Money\Money;
use Illuminate\Validation\ValidationException;
use Modules\Market\Models\Store;
use Modules\Market\Services\SellerMenu;
use RuntimeException;

/**
 * A whole menu from an Excel or CSV file: section, item, description, price, sizes. An item the store has already
 * (same name) takes the new price and words; nothing is ever deleted by a file.
 */
class ImportMenu
{
    private const HEADS = [
        'section' => ['القسم', 'قسم', 'section', 'category', 'بەش'],
        'name' => ['الصنف', 'صنف', 'اسم الصنف', 'المنتج', 'الاسم', 'item', 'name', 'product', 'کاڵا'],
        'description' => ['الوصف', 'وصف', 'description', 'وەسف'],
        'price' => ['السعر', 'سعر', 'price', 'نرخ'],
        'sizes' => ['الأحجام', 'الاحجام', 'احجام', 'أحجام', 'sizes', 'قەبارەکان'],
    ];

    public function __construct(private SheetReader $reader, private SubmitChange $submit, private SellerMenu $menu) {}

    /** The empty file to fill in, with two rows to follow. @return array{0: list<string>, 1: list<list<mixed>>} */
    public static function template(): array
    {
        return [['القسم', 'الصنف', 'الوصف', 'السعر', 'الأحجام'], [
            ['المشويات', 'كباب عراقي', 'نفر كباب ويا خبز وطماطة مشوية', 8000, ''],
            ['المشويات', 'تكة دجاج', 'تكة متبلة على الفحم', '', 'نص نفر = 5000، نفر = 9000'],
            ['المشروبات', 'لبن أربيل', '', 1000, ''],
        ]];
    }

    /**
     * Without $save it only says what would happen.
     *
     * @return array{rows: list<array{line: int, state: string, name: string, section: string, price: ?int, sizes: int, error: ?string}>, counts: array{new: int, changed: int, same: int, error: int}}
     */
    public function __invoke(Store $store, int $userId, string $file, bool $save, bool $approved = false): array
    {
        try {
            $sheet = $this->reader->rows($file, SubmitChange::MOST_ITEMS + 1, 12);
        } catch (RuntimeException) {
            throw ValidationException::withMessages(['file' => __('This file cannot be read: send an Excel (.xlsx) or CSV file.')]);
        }
        $columns = $this->columns(array_shift($sheet) ?? []);
        $menu = $this->menu->live($store);
        $live = collect($menu)->keyBy(fn ($i) => $this->key($i['name']));
        $waiting = $store->changes()->open()->where('kind', 'item')->get()->keyBy(fn ($c) => $this->key($c->data['name']));
        $added = count($menu) + $waiting->whereNull('target_id')->count();
        $seen = [];
        $rows = [];
        foreach ($sheet as $i => $cells) {
            $row = $this->row($cells, $columns);
            $key = $this->key($row['name']);
            $error = $row['error'] ?? (isset($seen[$key]) ? __('This item is in the file twice.') : null);
            $seen[$key] = true;
            $was = $live->get($key);
            $change = $was ? null : $waiting->get($key);
            $data = array_diff_key($row, ['error' => 1]);
            $now = $was ? ['name' => $was['name'], 'description' => $was['description'], 'price' => $was['price'], 'section' => $was['section'], 'sizes' => $was['sizes']] : ($change ? ['name' => $change->data['name'], 'description' => $change->data['description'], 'price' => $change->data['price'], 'section' => $change->data['section'], 'sizes' => $change->data['sizes']] : null);
            // An empty cell leaves what is there.
            if ($now) {
                $data['name'] = $now['name'];
                $data['description'] ??= $now['description'];
                $data['section'] = $data['section'] ?: $now['section'];
            }
            if (! $error && ! $now && ++$added > SubmitChange::MOST_ITEMS) {
                $error = __('The menu is full.');
            }
            $state = $error ? 'error' : (! $now ? 'new' : ($data == $now ? 'same' : 'changed'));
            if ($save && in_array($state, ['new', 'changed'], true)) {
                $this->submit->item($store, $userId, $data, $was['id'] ?? null, $change?->id ?? null, $approved, $menu);
            }
            $rows[] = ['line' => $i + 2, 'state' => $state, 'name' => $row['name'], 'section' => $data['section'], 'price' => $data['price'], 'sizes' => count($data['sizes']), 'error' => $error];
        }
        if ($rows === []) {
            throw ValidationException::withMessages(['file' => __('The file has no items.')]);
        }

        return ['rows' => $rows, 'counts' => array_map(fn ($s) => count(array_filter($rows, fn ($r) => $r['state'] === $s)), ['new' => 'new', 'changed' => 'changed', 'same' => 'same', 'error' => 'error'])];
    }

    /** @return array<string, int> which column holds what, by the titles of the first row */
    private function columns(array $head): array
    {
        $out = [];
        foreach ($head as $i => $title) {
            foreach (self::HEADS as $what => $names) {
                if (! isset($out[$what]) && in_array(mb_strtolower(trim($title, " *:\t")), $names, true)) {
                    $out[$what] = $i;
                }
            }
        }
        if (! isset($out['name']) || (! isset($out['price']) && ! isset($out['sizes']))) {
            throw ValidationException::withMessages(['file' => __('The first row must have the titles of the template: section, item, description, price, sizes.')]);
        }

        return $out;
    }

    private function row(array $cells, array $columns): array
    {
        $cell = fn (string $what) => isset($columns[$what]) ? trim($cells[$columns[$what]] ?? '') : '';
        $name = preg_replace('/\s+/u', ' ', $cell('name'));
        $section = SellerMenu::short($cell('section'));
        $error = match (true) {
            $name === '' => __('The name is missing.'),
            mb_strlen($name) > 80 || mb_strlen($section) > 40 || mb_strlen($cell('description')) > 300 => __('The name or the description is too long.'),
            default => null,
        };
        $sizes = [];
        foreach (preg_split('/[،,;؛\n]+/u', $cell('sizes'), -1, PREG_SPLIT_NO_EMPTY) as $part) {
            // "9,000" inside a size would be split: thousands are written without a comma there.
            $size = array_map('trim', preg_split('/[=:]/u', $part, 2));
            $price = $this->price($size[1] ?? '');
            if ($size[0] === '' || mb_strlen($size[0]) > 40 || $price === null || in_array($size[0], array_column($sizes, 'name'), true)) {
                $error ??= __('Write the sizes like this: small = 5000, large = 9000');
            } else {
                $sizes[] = ['name' => $size[0], 'price' => $price];
            }
        }
        $price = $sizes ? min(array_column($sizes, 'price')) : $this->price($cell('price'));
        if ($price === null || count($sizes) > 12) {
            $error ??= __('The price is missing or wrong.');
        }

        return ['name' => mb_substr($name, 0, 80), 'description' => $cell('description') !== '' ? mb_substr($cell('description'), 0, 300) : null, 'price' => $price ?? 0, 'section' => mb_substr($section, 0, 40), 'sizes' => $sizes, 'error' => $error];
    }

    /** "8,000", "٨٠٠٠", "8000 د.ع" → minor units */
    private function price(string $text): ?int
    {
        $text = strtr($text, array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩', '٫', '٬'], ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '.', ',']));
        $text = trim(str_replace(['د.ع', 'دينار', 'IQD', 'iqd'], '', $text));
        $text = preg_replace('/(?<=\d)[, ](?=\d{3}(\D|$))/', '', $text);
        if (! preg_match('/^\d{1,9}(\.\d{1,3})?$/', $text)) {
            return null;
        }
        $price = Money::fromMajor($text);

        return $price > 0 && $price <= 100_000_000 ? $price : null;
    }

    private function key(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));
    }
}
