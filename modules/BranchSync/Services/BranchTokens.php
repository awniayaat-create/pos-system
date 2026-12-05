<?php

namespace Modules\BranchSync\Services;

use Illuminate\Support\Str;
use Modules\BranchSync\Models\Branch;

/**
 * A branch signs its calls with "CODE.secret". Only a hash of the secret is kept,
 * so the token is shown once, when the branch is created or its token renewed.
 */
class BranchTokens
{
    /** @return array{0: Branch, 1: string} */
    public function create(string $code, string $name): array
    {
        $secret = Str::random(40);
        $branch = Branch::create(['code' => strtoupper($code), 'name' => $name, 'token_hash' => hash('sha256', $secret)]);

        return [$branch, $branch->code.'.'.$secret];
    }

    public function renew(Branch $branch): string
    {
        $secret = Str::random(40);
        $branch->update(['token_hash' => hash('sha256', $secret)]);

        return $branch->code.'.'.$secret;
    }

    public function resolve(?string $token): ?Branch
    {
        if (! $token || ! str_contains($token, '.')) {
            return null;
        }
        [$code, $secret] = explode('.', $token, 2);
        $branch = Branch::where('code', strtoupper($code))->where('is_active', true)->first();

        return $branch && hash_equals($branch->token_hash, hash('sha256', $secret)) ? $branch : null;
    }
}
