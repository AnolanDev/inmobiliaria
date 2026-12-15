<?php

namespace App\Actions\PrivacyPolicies;

use App\Models\PrivacyPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a draft. A published version is never deleted.
 */
class DeletePrivacyPolicyDraft
{
    public function __construct(private LockPrivacyPolicyDraft $lockDraft) {}

    /**
     * @throws ValidationException on "policy" when the version is already published
     */
    public function handle(PrivacyPolicy $policy): void
    {
        DB::transaction(function () use ($policy): void {
            $this->lockDraft->handle($policy)->delete();
        });
    }
}
