<?php

namespace Modules\Payments\Enums;

enum PaymentType: string
{
    case Cash = 'cash';           // counted in the drawer, gives change
    case Card = 'card';           // card terminal
    case Transfer = 'transfer';   // wallets and bank transfers (Zain Cash, FIB, ...)
    case Credit = 'credit';       // on the customer's account (debt), needs a customer
    case Voucher = 'voucher';     // gift card or store credit: the reference is the card's code
    case Points = 'points';       // loyalty points of the order's customer
    case ForeignCash = 'foreign_cash'; // banknotes in another currency (US dollars): own drawer count, change in local cash

    public function countsInDrawer(): bool
    {
        return $this === self::Cash;
    }
}
