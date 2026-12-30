<?php

namespace Modules\Market\Actions;

use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Market\Models\Account;
use Modules\Market\Models\MarketOrder;
use Modules\Market\Models\Problem;
use Modules\Market\Support\MarketRejected;
use Modules\Messaging\Contracts\MessageSender;

/** "I have a problem": goes to the back office with the order and a photo. */
class ReportProblem
{
    public function __construct(private MessageSender $messages) {}

    /** @throws MarketRejected */
    public function __invoke(Account $account, MarketOrder $order, string $number, string $kind, ?string $note, ?UploadedFile $photo): Problem
    {
        if ($order->created_at < now()->subDays(14)) {
            throw new MarketRejected('late', __('This order is too old to report here: call us.'));
        }
        $path = $photo?->store('market/problems', 'local') ?: null;
        $problem = DB::transaction(function () use ($account, $order, $kind, $note, $path) {
            MarketOrder::whereKey($order->id)->lockForUpdate()->first();
            $problem = Problem::where('order_uuid', $order->uuid)->first() ?? new Problem(['account_id' => $account->id, 'order_uuid' => $order->uuid]);
            if ($problem->state === 'solved') {
                throw new MarketRejected('answered', __('We have answered this already: call us if it is not solved.'), [], 409);
            }
            if ($path) {
                $problem->dropPhoto();
                $problem->photo_path = $path;
            }
            $problem->fill(['kind' => $kind, 'note' => $note, 'state' => 'new'])->save(); // the last words count

            return $problem->refresh();
        });
        $support = Setting::get('market.support_phone');
        if ($support && $this->messages->automatic()) {
            $this->messages->send($support, __('A customer has a problem with order :number', ['number' => $number]).($note ? "\n".$note : ''), 'market_problem');
        }

        return $problem;
    }
}
