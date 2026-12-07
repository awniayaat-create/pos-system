<?php

namespace Modules\Labels\Actions;

use App\Core\Audit\Audit;
use App\Models\Setting;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Labels\Support\Ean;

/** Gives every chosen product that has no barcode an in-store EAN-13, so its label can be scanned. */
class AssignBarcodes
{
    public function __construct(private ProductCatalog $catalog) {}

    /**
     * @param  list<int>  $productIds
     * @return array<int, string> product id => new barcode
     */
    public function handle(array $productIds, ?int $userId = null): array
    {
        $prefix = (string) Setting::get('labels.barcode_prefix', '299');
        $made = [];
        foreach ($this->catalog->findMany(array_values(array_unique($productIds))) as $product) {
            if ($product->barcodes !== [] || $product->type === 'service') {
                continue;
            }
            for ($retry = 0; $retry < 5; $retry++) {
                $code = Ean::internal($prefix, $product->id, $retry);
                if ($this->catalog->addBarcode($product->id, $code)) {
                    $made[$product->id] = $code;
                    break;
                }
            }
        }
        if ($made) {
            Audit::log('labels.barcodes_assigned', null, ['count' => count($made)], $userId);
        }

        return $made;
    }
}
