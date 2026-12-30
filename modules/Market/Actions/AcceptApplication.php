<?php

namespace Modules\Market\Actions;

use App\Core\Audit\Audit;
use App\Core\Permissions\Roles;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\ProductEditor;
use Modules\Delivery\Contracts\DriverRoster;
use Modules\Market\Models\Application;
use Modules\Market\Models\Notice;
use Modules\Market\Models\Store;
use Modules\Market\Services\AccessCodes;
use Modules\Market\Services\Notices;

/** One tap: the account, and the store (closed until its menu is approved) or the driver behind it. */
class AcceptApplication
{
    private const ART = ['restaurant' => 'kebab', 'market' => 'basket', 'sweets' => 'cake', 'cafe' => 'coffee', 'pharmacy' => 'medicine', 'shop' => 'package'];

    public function __construct(private AccessCodes $access, private ProductEditor $catalog, private DriverRoster $drivers, private Notices $notices) {}

    public function __invoke(Application $application, float $commission = 0): User
    {
        return DB::transaction(function () use ($application, $commission) {
            $a = Application::lockForUpdate()->findOrFail($application->id);
            if ($a->state === 'accepted' && $a->user_id) {
                throw ValidationException::withMessages(['state' => __('This request is accepted already.')]);
            }
            $user = $this->access->account($a->phone, $a->name, $a->kind === 'driver' ? Roles::DRIVER : Roles::SELLER);
            $store = null;
            if ($a->kind === 'driver') {
                $this->drivers->add($user->id, $a->name, $a->phone);
            } else {
                $root = $this->catalog->saveCategory(null, $a->business);
                $store = Store::create([
                    'name' => $a->business, 'kind' => $a->business_kind, 'phone' => $a->phone, 'art' => self::ART[$a->business_kind] ?? 'package', 'color' => '#2340d9',
                    'category_ids' => [$root], 'root_category_id' => $root, 'is_partner' => true, 'is_active' => false, 'commission' => $commission,
                    'delivery_fee' => 1000, 'base_km' => 3, 'fee_per_km' => 250, 'sort' => (int) Store::max('sort') + 1,
                ]);
                $store->users()->attach($user->id);
                Audit::log('market_store.created', $store, ['name' => $store->name]);
            }
            $a->update(['state' => 'accepted', 'user_id' => $user->id, 'store_id' => $store?->id]);
            Audit::log('market_application.accepted', $a, ['name' => $a->name, 'kind' => $a->kind]);
            if ($a->account_id) {
                $this->notices->speak(fn () => Notice::tell($a->account_id, 'joined', __('Your request was accepted'), __('Your account in Wameed Partners is ready. We send you the code to open it by WhatsApp.'), null, "joined:{$a->id}"));
            }

            return $user;
        });
    }
}
