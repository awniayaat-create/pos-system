<?php

namespace Modules\WameedLink\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\ProductCatalog;
use Modules\Channels\Contracts\ChannelOrders;
use Modules\Payments\Contracts\PaymentMethods;
use Modules\Payments\Data\PaymentMethodData;
use Modules\WameedLink\Models\WameedOrder;
use Modules\WameedLink\Services\WameedSync;
use Modules\WameedLink\Support\Link;
use Throwable;

/** The shop's side of Wameed: paste the code, pick what to sell there, and see that it works. */
class LinkController extends Controller
{
    public function show(ProductCatalog $catalog, PaymentMethods $methods, ChannelOrders $orders): Response
    {
        $link = Link::current();
        $state = Link::state();

        return Inertia::render('WameedLink::Link', [
            'linked' => $link !== null,
            'host' => $link ? parse_url($link->url, PHP_URL_HOST) : null,
            'state' => array_intersect_key($state, array_flip(['hello', 'orders_at', 'menu_at', 'sent', 'left_out', 'error'])) + ['photos' => count($state['photos']), 'left_out_count' => $state['left_out_count'] ?? 0],
            'options' => Link::options() + ['payment_method_id' => $link ? $orders->paidWith(Link::CHANNEL) : null],
            'categories' => array_values(array_map(fn ($c) => ['id' => $c['id'], 'name' => $c['name'], 'parent_id' => $c['parent_id']], $catalog->posCatalog()['categories'])),
            'methods' => array_values(array_map(fn (PaymentMethodData $m) => ['value' => $m->id, 'label' => $m->name], array_filter($methods->active(), fn ($m) => ! $m->type->countsInDrawer() && $m->currency === null))),
            'waiting' => WameedOrder::whereNotNull('want')->count(),
            'problems' => WameedOrder::whereNotNull('error')->where('updated_at', '>=', now()->subDays(3))->latest('id')->limit(10)->get(['id', 'number', 'error']),
        ]);
    }

    public function connect(Request $request, WameedSync $sync): RedirectResponse
    {
        $link = Link::read($request->validate(['code' => ['required', 'string', 'max:500']])['code']);
        if (! $link) {
            throw ValidationException::withMessages(['code' => __('This code is not valid. Copy it again exactly as you got it.')]);
        }
        if (parse_url($link->url, PHP_URL_HOST) === $request->getHost() && parse_url($link->url, PHP_URL_PORT) === parse_url($request->getSchemeAndHttpHost(), PHP_URL_PORT)) {
            throw ValidationException::withMessages(['code' => __('This is Wameed\'s own server: paste the code in the store\'s Nuqta.')]);
        }
        try {
            $hello = $sync->connect($link);
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['code' => WameedSync::say($e)]);
        }
        Audit::log('wameed_link.connected', null, ['url' => $link->url, 'store' => $hello['store']['name']]);

        return back()->with('success', __('Linked to :store.', ['store' => $hello['store']['name']]));
    }

    public function update(Request $request, ChannelOrders $orders, PaymentMethods $methods): RedirectResponse
    {
        abort_unless(Link::current() !== null, 409);
        $data = $request->validate([
            'categories' => ['nullable', 'array', 'min:1'],
            'categories.*' => ['integer'],
            'stock' => ['boolean'],
            'payment_method_id' => ['nullable', Rule::in(array_keys($methods->active()))],
        ]);
        Link::saveOptions(isset($data['categories']) ? array_values(array_map('intval', $data['categories'])) : null, (bool) ($data['stock'] ?? false));
        $orders->payWith(Link::CHANNEL, isset($data['payment_method_id']) ? (int) $data['payment_method_id'] : null);
        Link::remember(['menu_version' => null, 'menu_retry_at' => null]); // looked at again with the next exchange
        Audit::log('wameed_link.options', null, $data);

        return back()->with('success', __('Saved.'));
    }

    public function disconnect(): RedirectResponse
    {
        Link::forget();
        Audit::log('wameed_link.disconnected');

        return back()->with('success', __('No longer linked to Wameed.'));
    }

    public function run(WameedSync $sync): JsonResponse
    {
        return response()->json($sync->run(now: true));
    }
}
