<?php

namespace Modules\Messaging\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Messaging\Services\Messenger;
use Modules\Messaging\Support\MessagingSettings;

class SettingsController extends Controller
{
    public function show(): Response
    {
        $s = MessagingSettings::current();

        return Inertia::render('Messaging::Settings', [
            'settings' => [
                'driver' => $s->driver, 'has_token' => $s->token !== null, 'cloud_phone_id' => $s->phoneId, 'debt_template' => $s->debtTemplate,
                'receipt_text' => $s->receiptText, 'debt_text' => $s->debtText, 'auto_remind' => $s->autoRemind,
            ],
            'recent' => DB::table('messages')->orderByDesc('id')->limit(20)->get(['phone', 'kind', 'channel', 'status', 'error', 'created_at'])
                ->map(fn ($m) => (array) $m),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'driver' => ['required', 'in:link,cloud'],
            'cloud_token' => ['nullable', 'string', 'max:1000'],
            'cloud_phone_id' => ['nullable', 'required_if:driver,cloud', 'regex:/^\d{5,30}$/'],
            'debt_template' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9_]+$/'],
            'receipt_text' => ['required', 'string', 'max:1000'],
            'debt_text' => ['required', 'string', 'max:1000'],
            'auto_remind' => ['boolean'],
        ]);
        MessagingSettings::save($data);
        Audit::log('messaging.settings_changed', null, ['driver' => $data['driver'], 'token_changed' => ! empty($data['cloud_token'])]);

        return back()->with('success', __('Saved.'));
    }

    public function test(Request $request, Messenger $messenger): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:40']]);

        return response()->json($messenger->send($data['phone'], __('A test message from :shop.', ['shop' => $messenger->shop()]), 'test', null, $request->user()->id));
    }
}
