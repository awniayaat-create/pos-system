<?php

namespace Modules\Market\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Market\Http\Middleware\AuthenticateAccount;
use Modules\Market\Models\Account;
use Modules\Market\Models\Store;

/** The customer's saved addresses and favourite stores. */
class AccountController extends Controller
{
    public function storeAddress(Request $request): JsonResponse
    {
        $account = AuthenticateAccount::account($request);
        abort_if($account->addresses()->count() >= 20, 422, __('You have too many addresses: delete one first.'));
        $address = $account->addresses()->create($this->named($account, $this->validated($request)) + ['is_default' => ! $account->addresses()->exists()]);

        return $this->addresses($account, $address->id, 201);
    }

    public function updateAddress(Request $request, int $address): JsonResponse
    {
        $account = AuthenticateAccount::account($request);
        $account->addresses()->findOrFail($address)->update($this->named($account, $this->validated($request), $address));

        return $this->addresses($account, $address);
    }

    public function defaultAddress(Request $request, int $address): JsonResponse
    {
        $account = AuthenticateAccount::account($request);
        $account->addresses()->findOrFail($address);
        $account->addresses()->update(['is_default' => false]);
        $account->addresses()->whereKey($address)->update(['is_default' => true]);

        return $this->addresses($account, $address);
    }

    public function destroyAddress(Request $request, int $address): JsonResponse
    {
        $account = AuthenticateAccount::account($request);
        $row = $account->addresses()->findOrFail($address);
        $row->delete();
        if ($row->is_default) {
            $account->addresses()->latest('id')->first()?->update(['is_default' => true]);
        }

        return $this->addresses($account);
    }

    public function favorite(Request $request, Store $store): JsonResponse
    {
        $account = AuthenticateAccount::account($request);
        $on = $request->validate(['on' => ['required', 'boolean']])['on'];
        $on ? $account->favorites()->syncWithoutDetaching([$store->id]) : $account->favorites()->detach($store->id);

        return response()->json(['favorites' => $account->favorites()->pluck('market_stores.id')]);
    }

    private function addresses(Account $account, ?int $id = null, int $status = 200): JsonResponse
    {
        return response()->json(['id' => $id, 'addresses' => $account->addresses()->orderByDesc('is_default')->orderByDesc('id')->get()->map->toApp()], $status);
    }

    /** Two addresses called "Home" cannot be told apart: the second becomes "Home 2". */
    private function named(Account $account, array $data, ?int $self = null): array
    {
        $taken = $account->addresses()->when($self, fn ($q) => $q->whereKeyNot($self))->pluck('label')->map(fn ($l) => mb_strtolower(trim($l)))->all();
        $label = $base = trim($data['label']);
        for ($n = 2; in_array(mb_strtolower($label), $taken, true); $n++) {
            $label = mb_substr($base, 0, 36).' '.$n;
        }

        return ['label' => $label] + $data;
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'label' => ['required', 'string', 'max:40'],
            'area' => ['nullable', 'string', 'max:80'],
            'details' => ['required', 'string', 'max:300'],
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
        ]);
    }
}
