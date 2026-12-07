<?php

namespace Modules\Restaurant\Contracts;

/** The dining tables, for modules that plan around them (reservations). */
interface TableDirectory
{
    /** @return list<array{id: int, name: string, seats: int, floor_id: int, floor: string}> active tables, floor by floor */
    public function tables(): array;
}
