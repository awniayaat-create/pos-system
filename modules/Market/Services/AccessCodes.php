<?php

namespace Modules\Market\Services;

use App\Core\Audit\Audit;
use App\Core\Permissions\Roles;
use App\Models\User;
use App\Support\AppReleases;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Messaging\Support\WhatsApp;

/**
 * Accounts of sellers and drivers from the app. They sign in with their phone number; the management hands them
 * a one-time code (by WhatsApp) and they pick the password themselves.
 */
class AccessCodes
{
    private const DAYS = 7;

    private const TRIES = 5;

    /** Users need an email; ".invalid" never receives any, so nothing can be sent or reset through it. */
    public static function emailFor(string $phone): string
    {
        return $phone.'@phone.invalid';
    }

    public static function phoneOf(User $user): ?string
    {
        return str_ends_with($user->email, '@phone.invalid') ? '0'.substr($user->email, 3, 10) : null;
    }

    public function find(string $phone): ?User
    {
        $digits = WhatsApp::normalize($phone);

        return $digits ? User::where('email', self::emailFor($digits))->first() : null;
    }

    /** The account of a phone number, made when it has none. */
    public function account(string $phone, string $name, string $role): User
    {
        $digits = WhatsApp::normalize($phone);
        if (! $digits || strlen($digits) !== 13) {
            throw ValidationException::withMessages(['phone' => __('This phone number is not complete.')]);
        }
        if ($user = User::where('email', self::emailFor($digits))->first()) {
            if ($user->role !== $role || ! $user->is_active) {
                throw ValidationException::withMessages(['phone' => __('This number already has another kind of account: use another number.')]);
            }

            return $user;
        }
        $user = User::create(['name' => $name, 'email' => self::emailFor($digits), 'password' => Str::random(60), 'role' => $role]);
        Audit::log('user.created', $user, ['role' => $role]);

        return $user;
    }

    /** A new code; the one before it stops working. Shown once, never written to the log. */
    public function issue(User $user): string
    {
        abort_unless(in_array($user->role, [Roles::SELLER, Roles::DRIVER], true) && self::phoneOf($user), 422);
        $code = (string) random_int(10_000_000, 99_999_999);
        DB::table('market_access_codes')->updateOrInsert(['user_id' => $user->id], ['code' => Hash::make($code), 'tries' => 0, 'expires_at' => now()->addDays(self::DAYS), 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('market_access.code_issued', $user);

        return $code;
    }

    /** What the management sends them. @return array{name: string, phone: ?string, code: string, link: ?string, days: int} */
    public function handOver(User $user): array
    {
        $code = $this->issue($user);
        $phone = self::phoneOf($user);
        $text = __("Hello :name, your account in Wameed Partners is ready.\n1. Open the app: :link\n2. Tap “First time here” and enter your phone number and this code: :code\n3. Pick a password of your own.\nThe code works for :days days. Do not share it.", ['name' => $user->name, 'link' => AppReleases::web()['partner'] ?? url('/download'), 'code' => $code, 'days' => self::DAYS]);

        return ['name' => $user->name, 'phone' => $phone, 'code' => $code, 'link' => WhatsApp::link($phone, $text), 'days' => self::DAYS];
    }

    /** The code once, for a password of their own. */
    public function redeem(string $phone, string $code, string $password): User
    {
        $user = $this->find($phone);
        $ok = $user?->is_active && DB::transaction(function () use ($user, $code) {
            $row = DB::table('market_access_codes')->where('user_id', $user->id)->lockForUpdate()->first();
            if (! $row || $row->tries >= self::TRIES || now()->gt($row->expires_at)) {
                return false;
            }
            if (! Hash::check($code, $row->code)) {
                DB::table('market_access_codes')->where('user_id', $user->id)->increment('tries');

                return false;
            }

            return DB::table('market_access_codes')->where('user_id', $user->id)->delete() === 1;
        });
        if (! $ok) {
            // The same words whether the number, the code or the time is wrong.
            throw ValidationException::withMessages(['code' => __('The number or the code is wrong, or the code has ended. Ask the management for a new one.')]);
        }
        $user->forceFill(['password' => $password])->save();
        $user->tokens()->delete(); // other phones sign in again
        Audit::log('market_access.activated', $user, [], $user->id);

        return $user;
    }
}
