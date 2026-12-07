<?php

namespace Modules\Accounting\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Services\Statements;
use Modules\Accounting\Support\UnifiedChart;

class AccountController extends Controller
{
    public function index(Statements $statements): Response
    {
        return Inertia::render('Accounting::Accounts', [
            'accounts' => $statements->balances(null, now(config('pos.timezone', 'UTC'))->toDateString())->values(),
            'types' => UnifiedChart::TYPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $account = Account::create($this->validated($request));
        Audit::log('account.created', $account, $account->only(['code', 'name']));

        return back()->with('success', __('Saved.'));
    }

    public function update(Request $request, Account $account): RedirectResponse
    {
        $account->update($this->validated($request, $account) + ['is_active' => $request->boolean('is_active', true)]);
        Audit::log('account.updated', $account, $account->only(['code', 'name', 'is_active']));

        return back()->with('success', __('Saved.'));
    }

    private function validated(Request $request, ?Account $account = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[0-9A-Za-z.\-]+$/', Rule::unique('accounts', 'code')->ignore($account?->id)],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(UnifiedChart::TYPES)],
            'parent_id' => ['nullable', 'integer', 'exists:accounts,id', Rule::notIn([$account?->id])],
        ]);

        return $data;
    }
}
