<?php

namespace Modules\Delivery\Contracts;

/** Adds someone the management accepted to the shop's drivers. */
interface DriverRoster
{
    public function add(int $userId, string $name, ?string $phone): void;
}
