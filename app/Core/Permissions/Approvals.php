<?php

namespace App\Core\Permissions;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

/**
 * Manager approval by PIN on the cashier screen. A PIN that belongs to an
 * active user with the permission returns a short-lived signed token; the
 * cashier screen sends the token with the action (or the offline order), and
 * the server checks it again. Too many wrong PINs lock PIN entry for a while.
 */
class Approvals
{
    public const TTL_SECONDS = 86400; // an offline order may arrive the next day

    public function approverByPin(string $pin, string $permission): User
    {
        $this->guardAgainstGuessing();

        $approver = User::query()->where('is_active', true)->whereNotNull('pin')->get()
            ->first(fn (User $u) => $u->checkPin($pin) && $u->hasPermission($permission));

        if (! $approver) {
            $this->recordFailure();
            throw ValidationException::withMessages(['pin' => __('Wrong PIN or not allowed to approve this.')]);
        }
        cache()->forget($this->failuresKey());

        return $approver;
    }

    public function issueToken(User $approver, string $permission): string
    {
        return Crypt::encryptString(json_encode(['u' => $approver->id, 'p' => $permission, 'e' => time() + self::TTL_SECONDS]));
    }

    /** The approver of a token, if the token is genuine, unexpired, and its user may still do it. */
    public function approverFromToken(?string $token, string $permission): ?User
    {
        if (! $token) {
            return null;
        }
        try {
            $data = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }
        if (($data['p'] ?? null) !== $permission || ($data['e'] ?? 0) < time()) {
            return null;
        }
        $user = User::find($data['u'] ?? 0);

        return $user?->hasPermission($permission) ? $user : null;
    }

    private function guardAgainstGuessing(): void
    {
        $max = (int) config('pos.pin.max_attempts', 5);
        if ((int) cache()->get($this->failuresKey(), 0) >= $max) {
            throw ValidationException::withMessages(['pin' => __('Too many wrong PINs. Try again in a few minutes.')]);
        }
    }

    private function recordFailure(): void
    {
        $key = $this->failuresKey();
        cache()->add($key, 0, now()->addMinutes((int) config('pos.pin.lock_minutes', 5)));
        cache()->increment($key);
    }

    private function failuresKey(): string
    {
        return 'pin-failures:'.(auth()->id() ?? request()->ip());
    }
}
