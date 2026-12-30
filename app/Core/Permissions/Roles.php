<?php

namespace App\Core\Permissions;

final class Roles
{
    public const OWNER = 'owner';

    public const MANAGER = 'manager';

    public const CASHIER = 'cashier';

    public const WAITER = 'waiter';

    public const DRIVER = 'driver';

    public const STOCK_KEEPER = 'stock_keeper';

    public const ACCOUNTANT = 'accountant';

    /** Someone outside the shop who sells through the delivery app: their own store in the partners' app, nothing else. */
    public const SELLER = 'seller';

    /** Every role. The owner is allowed everything and is not in the matrix. */
    public const ALL = [self::OWNER, self::MANAGER, self::CASHIER, self::WAITER, self::DRIVER, self::STOCK_KEEPER, self::ACCOUNTANT, self::SELLER];

    /** Roles whose permissions are set in the matrix. */
    public const CONFIGURABLE = [self::MANAGER, self::CASHIER, self::WAITER, self::DRIVER, self::STOCK_KEEPER, self::ACCOUNTANT, self::SELLER];
}
