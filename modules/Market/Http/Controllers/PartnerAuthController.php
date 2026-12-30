<?php

namespace Modules\Market\Http\Controllers;

use App\Core\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Modules\Market\Services\AccessCodes;

/** Sellers and drivers sign in with their phone number (staff keep their email, POST /auth/token). */
class PartnerAuthController extends Controller
{
    public function __construct(private AccessCodes $access) {}

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:25'], 'password' => ['required', 'string', 'max:100'], 'device_name' => ['required', 'string', 'max:100']]);
        $user = $this->access->find($data['phone']);
        $tries = 'partner-login:'.($user?->id ?? $request->ip());
        abort_if(RateLimiter::tooManyAttempts($tries, 10), 429, __('Too many tries: wait a few minutes.'));
        if (! $user || ! Hash::check($data['password'], $user->password) || ! $user->is_active) {
            RateLimiter::hit($tries, 600);
            throw ValidationException::withMessages(['phone' => __('The number or the password is wrong.')]);
        }
        RateLimiter::clear($tries);

        return $this->signedIn($user, $data['device_name']);
    }

    public function activate(Request $request): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:25'], 'code' => ['required', 'string', 'max:12'], 'password' => ['required', 'string', 'min:8', 'max:100'], 'device_name' => ['required', 'string', 'max:100']]);

        return $this->signedIn($this->access->redeem($data['phone'], trim($data['code']), $data['password']), $data['device_name']);
    }

    private function signedIn(User $user, string $device): JsonResponse
    {
        $token = $user->createToken($device);
        Audit::log('api_token.created', null, ['token_id' => $token->accessToken->id, 'name' => $device], $user->id);

        return response()->json(['token' => $token->plainTextToken, 'user' => $user->only(['id', 'name', 'role'])], 201);
    }
}
