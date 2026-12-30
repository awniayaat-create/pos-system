<?php

namespace Modules\Market\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Modules\Market\Http\Middleware\AuthenticateAccount;
use Modules\Market\Models\Account;
use Modules\Market\Services\Invites;
use Modules\Market\Services\PhoneCodes;
use Modules\Messaging\Support\WhatsApp;

/** App customers: sign up with a phone number, sign in, change or delete the account. */
class AuthController extends Controller
{
    public function __construct(private PhoneCodes $codes, private Invites $invites) {}

    /** Sends the code that proves the number is theirs, when the shop can send messages by itself. */
    public function code(Request $request): JsonResponse
    {
        return response()->json(['required' => $this->codes->send($this->phone($request))]);
    }

    public function register(Request $request): JsonResponse
    {
        $phone = $this->phone($request);
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:80'], 'password' => ['required', 'string', 'min:6', 'max:100'], 'code' => ['nullable', 'string', 'max:10'], 'device' => ['nullable', 'string', 'max:80'], 'invite' => ['nullable', 'string', 'max:12']]);
        $inviter = $this->invites->on() ? $this->invites->find($data['invite'] ?? null) : null;
        if (! $inviter && filled($data['invite'] ?? null) && $this->invites->on()) {
            throw ValidationException::withMessages(['invite' => __('This invite code is wrong: check it or leave it empty.')]);
        }
        $this->checkCode($phone, $data['code'] ?? null);
        if (Account::where('phone', $phone)->exists()) {
            throw ValidationException::withMessages(['phone' => __('This number has an account: sign in.')]);
        }
        $account = Account::create(['name' => $data['name'], 'phone' => $phone, 'password' => $data['password'], 'verified_at' => $this->codes->required() ? now() : null]);
        if ($inviter) {
            $this->invites->welcome($account, $inviter);
        }

        return $this->signedIn($account, $data['device'] ?? null, 201);
    }

    public function login(Request $request): JsonResponse
    {
        $phone = $this->phone($request);
        $data = $request->validate(['password' => ['required', 'string'], 'device' => ['nullable', 'string', 'max:80']]);
        $tries = 'market-login:'.$phone;
        if (RateLimiter::tooManyAttempts($tries, 8)) {
            throw ValidationException::withMessages(['password' => __('Too many tries: wait :n minutes.', ['n' => (int) ceil(RateLimiter::availableIn($tries) / 60)])]);
        }
        RateLimiter::hit($tries, 600);
        $account = Account::where('phone', $phone)->first();
        if (! $account || ! Hash::check($data['password'], $account->password)) {
            throw ValidationException::withMessages(['password' => __('The phone number or the password is wrong.')]);
        }
        abort_if($account->is_blocked, 403, __('This account is disabled.'));
        RateLimiter::clear($tries);

        return $this->signedIn($account, $data['device'] ?? null);
    }

    /** A forgotten password: only with a code sent to the number. */
    public function reset(Request $request): JsonResponse
    {
        $phone = $this->phone($request);
        $data = $request->validate(['password' => ['required', 'string', 'min:6', 'max:100'], 'code' => ['nullable', 'string', 'max:10'], 'device' => ['nullable', 'string', 'max:80']]);
        abort_unless($this->codes->required(), 409, __('Call the shop to change your password.'));
        $this->checkCode($phone, $data['code'] ?? null);
        $account = Account::where('phone', $phone)->first() ?? throw ValidationException::withMessages(['phone' => __('No account has this number.')]);
        abort_if($account->is_blocked, 403, __('This account is disabled.'));
        $account->update(['password' => $data['password'], 'verified_at' => now()]);
        $account->tokens()->delete(); // other phones sign in again

        return $this->signedIn($account, $data['device'] ?? null);
    }

    public function me(Request $request): JsonResponse
    {
        $account = AuthenticateAccount::account($request);

        return response()->json(['account' => $account->toApp(), 'addresses' => $account->addresses()->orderByDesc('is_default')->orderByDesc('id')->get()->map->toApp(), 'favorites' => $account->favorites()->pluck('market_stores.id'), 'codes' => $account->codes(), 'unread' => $account->notices()->whereNull('read_at')->count()]);
    }

    public function update(Request $request): JsonResponse
    {
        $account = AuthenticateAccount::account($request);
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:80'], 'current_password' => ['nullable', 'required_with:password', 'string'], 'password' => ['nullable', 'string', 'min:6', 'max:100']]);
        if (! empty($data['password']) && ! Hash::check((string) $data['current_password'], $account->password)) {
            throw ValidationException::withMessages(['current_password' => __('The current password is wrong.')]);
        }
        $account->update(['name' => $data['name']] + (empty($data['password']) ? [] : ['password' => $data['password']]));

        return response()->json(['account' => $account->toApp()]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->attributes->get('market_token')->delete();

        return response()->json(['ok' => true]);
    }

    /** The account goes with its addresses and favourites; paid orders stay in the shop's books. */
    public function destroy(Request $request): JsonResponse
    {
        $account = AuthenticateAccount::account($request);
        $data = $request->validate(['password' => ['required', 'string']]);
        if (! Hash::check($data['password'], $account->password)) {
            throw ValidationException::withMessages(['password' => __('The current password is wrong.')]);
        }
        $account->problems->each->delete(); // with their photos
        $account->delete();

        return response()->json(['ok' => true]);
    }

    private function signedIn(Account $account, ?string $device, int $status = 200): JsonResponse
    {
        return response()->json(['token' => $account->issueToken($device), 'account' => $account->toApp()], $status);
    }

    private function phone(Request $request): string
    {
        $phone = WhatsApp::normalize($request->validate(['phone' => ['required', 'string', 'max:25']])['phone']);
        if (! $phone || strlen($phone) > 15) {
            throw ValidationException::withMessages(['phone' => __('Type a correct phone number.')]);
        }

        return $phone;
    }

    private function checkCode(string $phone, ?string $code): void
    {
        if ($this->codes->required() && ! $this->codes->check($phone, (string) $code)) {
            throw ValidationException::withMessages(['code' => __('The code is wrong or has expired.')]);
        }
    }
}
