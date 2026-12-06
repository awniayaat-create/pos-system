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
use Modules\Messaging\Support\SmsSettings;

class SettingsController extends Controller
{
    public function show(): Response
    {
        $s = MessagingSettings::current();
        $sms = SmsSettings::current();

        return Inertia::render('Messaging::Settings', [
            'settings' => [
                'driver' => $s->driver, 'has_token' => $s->token !== null, 'cloud_phone_id' => $s->phoneId, 'debt_template' => $s->debtTemplate,
                'receipt_text' => $s->receiptText, 'debt_text' => $s->debtText, 'auto_remind' => $s->autoRemind,
                'sms_mode' => $sms->mode, 'sms_driver' => $sms->driver, 'sms_url' => $sms->url, 'sms_method' => $sms->method,
                'sms_body' => $sms->body, 'sms_auth_header' => $sms->authHeader, 'has_sms_secret' => $sms->secret !== null,
                'sms_account' => $sms->account, 'sms_from' => $sms->from,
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
            'sms_mode' => ['nullable', 'in:'.implode(',', SmsSettings::MODES)],
            'sms_driver' => ['nullable', 'in:'.implode(',', SmsSettings::DRIVERS)],
            'sms_url' => ['exclude_if:sms_mode,off', 'nullable', 'required_if:sms_driver,http', 'url:https,http', 'max:500'],
            'sms_method' => ['nullable', 'in:GET,POST'],
            'sms_body' => ['nullable', 'string', 'max:1000'],
            'sms_auth_header' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9-]+$/'],
            'sms_secret' => ['nullable', 'string', 'max:500'],
            'sms_account' => ['exclude_if:sms_mode,off', 'nullable', 'required_if:sms_driver,twilio', 'string', 'max:100'],
            'sms_from' => ['nullable', 'string', 'max:40'],
        ]);
        MessagingSettings::save($data);
        SmsSettings::save($data);
        Audit::log('messaging.settings_changed', null, ['driver' => $data['driver'], 'sms' => $data['sms_mode'] ?? 'off', 'token_changed' => ! empty($data['cloud_token']) || ! empty($data['sms_secret'])]);

        return back()->with('success', __('Saved.'));
    }

    public function test(Request $request, Messenger $messenger): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:40']]);

        return response()->json($messenger->send($data['phone'], __('A test message from :shop.', ['shop' => $messenger->shop()]), 'test', null, $request->user()->id));
    }
}
