<?php

namespace App\Actions\PrivacyPolicies;

use App\Models\PrivacyPolicy;
use Illuminate\Validation\ValidationException;

/**
 * Inside a transaction: locks the version and checks it is still a draft,
 * so it cannot be published twice nor changed while it is being published.
 */
class LockPrivacyPolicyDraft
{
    /**
     * @throws ValidationException on "policy" when the version is already published
     */
    public function handle(PrivacyPolicy $policy): PrivacyPolicy
    {
        $locked = PrivacyPolicy::query()->lockForUpdate()->findOrFail($policy->id);

        if ($locked->isPublished()) {
            throw ValidationException::withMessages([
                'policy' => __('A published version cannot be changed: create a new version.'),
            ]);
        }

        return $locked;
    }
}
