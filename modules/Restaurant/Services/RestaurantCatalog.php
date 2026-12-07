<?php

namespace Modules\Restaurant\Services;

use Illuminate\Support\Facades\DB;
use Modules\Restaurant\Models\Floor;
use Modules\Restaurant\Models\OptionGroup;
use Modules\Restaurant\Models\Station;
use Modules\Restaurant\Models\Ticket;

/** What the cashier screen, the waiter app and the kitchen display need from this module. */
class RestaurantCatalog
{
    /** Options for every product that has some: {groups: [...], products: {productId: [groupId]}} */
    public function options(): array
    {
        $groups = OptionGroup::with('options')->orderBy('sort')->orderBy('id')->get();
        $products = [];
        foreach (DB::table('product_option_groups')->orderBy('sort')->get() as $row) {
            $products[(int) $row->product_id][] = (int) $row->option_group_id;
        }

        return ['groups' => $groups->map->toPos()->all(), 'products' => (object) $products];
    }

    public function floors(int $configId): array
    {
        return Floor::forRegister($configId)->with(['tables' => fn ($q) => $q->where('is_active', true)])->get()
            ->map(fn (Floor $f) => ['id' => $f->id, 'name' => $f->name, 'markers' => $f->markers ?? [], 'tables' => $f->tables->map->toPos()->all()])->all();
    }

    public function stations(): array
    {
        return Station::where('is_active', true)->orderBy('id')->get()->map->toPos()->all();
    }

    /** Open tickets of a register, without their lines (for the floor plan). */
    public function openTickets(int $configId): array
    {
        $tickets = Ticket::with('diningTable:id,name')->where('pos_config_id', $configId)->where('state', 'open')->orderBy('opened_at')->get();
        $ready = DB::table('kitchen_tickets')->whereIn('restaurant_ticket_id', $tickets->pluck('id'))->where('state', 'ready')
            ->pluck('restaurant_ticket_id')->flip();

        return $tickets->map(fn (Ticket $t) => [
            'uuid' => $t->uuid, 'table_id' => $t->table_id, 'name' => $t->displayName(), 'label' => $t->label, 'guests' => $t->guests,
            'total' => $t->total, 'version' => $t->version, 'opened_at' => $t->opened_at?->toIso8601String(),
            'items' => count($t->lines ?? []), 'unsent' => $this->unsent($t->lines ?? []), 'ready' => isset($ready[$t->id]),
        ])->all();
    }

    private function unsent(array $lines): bool
    {
        foreach ($lines as $l) {
            if ((float) ($l['quantity'] ?? 0) !== (float) ($l['sent'] ?? 0)) {
                return true;
            }
        }

        return false;
    }

    /** The register's restaurant part of the cashier screen, or null when it has no floors and no options. */
    public function forRegister(int $configId): ?array
    {
        $floors = $this->floors($configId);
        $options = $this->options();
        if ($floors === [] && $options['groups'] === []) {
            return null;
        }

        return ['floors' => $floors, 'stations' => $this->stations(), 'options' => $options];
    }
}
