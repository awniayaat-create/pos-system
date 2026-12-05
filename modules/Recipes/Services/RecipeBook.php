<?php

namespace Modules\Recipes\Services;

use App\Core\Audit\Audit;
use App\Core\Money\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Inventory\Contracts\StockComponents;
use Modules\Recipes\Models\Recipe;

/**
 * Recipes: what one unit of a dish takes from stock, and what it costs.
 * Quantities are per the recipe's yield, plus the waste on each line
 * (peel, trimmings). A component that has its own recipe and keeps no stock
 * (a sauce made on the spot) is opened up in turn; one that keeps stock
 * (a dough made in the central kitchen) is taken as it is, at its own cost.
 */
class RecipeBook implements StockComponents
{
    private const DEPTH = 4;

    /** @var array<int, Recipe|false> */
    private array $cache = [];

    public function __construct(private ProductCatalog $catalog) {}

    public function componentsFor(int $productId): ?array
    {
        $this->cache = []; // recipes change; workers live long
        $parts = $this->explode($productId, 10000, 0);
        if ($parts === null) {
            return null;
        }
        $out = [];
        foreach ($parts as $id => $tenThousandths) {
            $out[] = ['product_id' => $id, 'quantity' => Money::toMajor($tenThousandths, 4)];
        }

        return $out;
    }

    /** What one unit costs from its ingredients, in minor units; null without a recipe. */
    public function cost(int $productId): ?int
    {
        $this->cache = [];
        $parts = $this->explode($productId, 10000, 0);
        if ($parts === null) {
            return null;
        }
        $products = $this->catalog->findMany(array_keys($parts));
        $total = 0;
        foreach ($parts as $id => $q) {
            $total += $q * ($products[$id]?->cost ?? 0);
        }

        return Money::divRound($total, 10000);
    }

    /**
     * @param  list<array{component_id: int, quantity: string, waste_percent?: string}>  $lines
     */
    public function save(int $productId, string $yield, array $lines, ?string $note = null): Recipe
    {
        foreach ($lines as $line) {
            if ((int) $line['component_id'] === $productId || $this->uses((int) $line['component_id'], $productId, 0)) {
                throw ValidationException::withMessages(['lines' => __('A recipe cannot use itself.')]);
            }
        }

        $recipe = DB::transaction(function () use ($productId, $yield, $lines, $note) {
            $recipe = Recipe::updateOrCreate(['product_id' => $productId], ['yield' => $yield, 'note' => $note]);
            $recipe->lines()->delete();
            foreach ($lines as $line) {
                $recipe->lines()->create([
                    'component_id' => (int) $line['component_id'],
                    'quantity' => $line['quantity'],
                    'waste_percent' => $line['waste_percent'] ?? 0,
                ]);
            }
            Audit::log('recipe.saved', $recipe, ['product_id' => $productId, 'lines' => count($lines)]);

            return $recipe;
        });
        $this->cache = [];
        $this->refresh([$productId]);

        return $recipe->load('lines');
    }

    public function delete(int $productId): void
    {
        Recipe::where('product_id', $productId)->delete();
        $this->cache = [];
    }

    /**
     * New costs for these products and every dish made of them (the product cost
     * is what profit reports use).
     *
     * @param  list<int>  $productIds
     * @return list<int> the dishes whose cost changed
     */
    public function refresh(array $productIds): array
    {
        $this->cache = [];
        $todo = array_values(array_unique($productIds));
        $seen = [];
        $changed = [];
        while ($todo && count($seen) < 2000) {
            $id = array_shift($todo);
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $cost = $this->cost($id);
            if ($cost !== null && $cost !== ($this->catalog->find($id)?->cost)) {
                $this->catalog->setCost($id, $cost);
                $changed[] = $id;
            }
            // Dishes using this product follow.
            foreach (Recipe::whereHas('lines', fn ($q) => $q->where('component_id', $id))->pluck('product_id') as $parent) {
                $todo[] = (int) $parent;
            }
        }

        return $changed;
    }

    /** @return array<int, int>|null component id => quantity in ten-thousandths, for $scale ten-thousandths of the product */
    private function explode(int $productId, int $scale, int $depth): ?array
    {
        $recipe = $this->recipe($productId);
        if (! $recipe || $recipe->lines->isEmpty() || $depth > self::DEPTH) {
            return null;
        }
        $yield = max(1, Money::fromMajor((string) $recipe->yield, 3));
        $products = $this->catalog->findMany($recipe->lines->pluck('component_id')->all());
        $out = [];
        foreach ($recipe->lines as $line) {
            $qty = Money::fromMajor((string) $line->quantity, 4);
            $waste = Money::fromMajor((string) $line->waste_percent, 2);
            // quantity × (1 + waste%) ÷ yield, for $scale/10000 units of the dish
            $need = Money::divRound($qty * (10000 + $waste) * $scale * 1000, $yield * 10000 * 10000);
            $component = $products[$line->component_id] ?? null;
            $inner = $component && ! $component->tracksStock() ? $this->explode($line->component_id, $need, $depth + 1) : null;
            foreach ($inner ?? [$line->component_id => $need] as $id => $q) {
                $out[$id] = ($out[$id] ?? 0) + $q;
            }
        }

        return $out;
    }

    private function uses(int $productId, int $target, int $depth): bool
    {
        if ($depth > self::DEPTH) {
            return false;
        }
        foreach ($this->recipe($productId)?->lines ?? [] as $line) {
            if ((int) $line->component_id === $target || $this->uses((int) $line->component_id, $target, $depth + 1)) {
                return true;
            }
        }

        return false;
    }

    private function recipe(int $productId): ?Recipe
    {
        $this->cache[$productId] ??= Recipe::with('lines')->where('product_id', $productId)->first() ?? false;

        return $this->cache[$productId] ?: null;
    }
}
