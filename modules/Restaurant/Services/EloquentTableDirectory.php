<?php

namespace Modules\Restaurant\Services;

use Modules\Restaurant\Contracts\TableDirectory;
use Modules\Restaurant\Models\Table;

class EloquentTableDirectory implements TableDirectory
{
    public function tables(): array
    {
        return Table::with('floor:id,name')->where('is_active', true)->orderBy('floor_id')->orderBy('name')->get()
            ->map(fn (Table $t) => ['id' => $t->id, 'name' => $t->name, 'seats' => (int) $t->seats, 'floor_id' => $t->floor_id, 'floor' => $t->floor?->name ?? ''])
            ->sortBy(fn ($t) => [$t['floor_id'], strlen($t['name']), $t['name']])->values()->all();
    }
}
