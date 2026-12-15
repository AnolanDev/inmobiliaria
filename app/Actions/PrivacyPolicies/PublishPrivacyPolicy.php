<?php

namespace App\Actions\PrivacyPolicies;

use App\Models\PrivacyPolicy;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Publishes a draft with the given text, saved and published under the
 * same lock, so what is published is exactly what the administrator saw:
 * from then on it is the version in force and it can never be changed nor
 * deleted. Publishing needs a text.
 */
class PublishPrivacyPolicy
{
    public function __construct(private LockPrivacyPolicyDraft $lockDraft) {}

    /**
     * @throws ValidationException on "body", or on "policy"
     */
    public function handle(User $by, PrivacyPolicy $policy, string $body): PrivacyPolicy
    {
        $body = SavePrivacyPolicyDraft::normalize($body);
        SavePrivacyPolicyDraft::validate($body);

        $published = DB::transaction(function () use ($by, $policy, $body): PrivacyPolicy {
            $draft = $this->lockDraft->handle($policy);

            if ($body === '') {
                throw ValidationException::withMessages([
                    'policy' => __('Write the text of the policy before publishing it.'),
                ]);
            }

            $draft->forceFill(['body' => $body, 'published_at' => now(), 'published_by' => $by->id])->save();

            return $draft;
        });

        PrivacyPolicy::forgetCurrent();

        return $published;
    }
}
