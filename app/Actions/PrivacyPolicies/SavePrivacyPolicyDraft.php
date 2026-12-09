<?php

namespace App\Actions\PrivacyPolicies;

use App\Models\PrivacyPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Saves the text of a draft. A published version is never changed.
 */
class SavePrivacyPolicyDraft
{
    public const MAX_LENGTH = 100000;

    public function __construct(private LockPrivacyPolicyDraft $lockDraft) {}

    /**
     * @throws ValidationException on "body", or on "policy" when the version is already published
     */
    public function handle(PrivacyPolicy $policy, string $body): PrivacyPolicy
    {
        $body = self::normalize($body);
        self::validate($body);

        return DB::transaction(function () use ($policy, $body): PrivacyPolicy {
            $draft = $this->lockDraft->handle($policy);
            $draft->forceFill(['body' => $body])->save();

            return $draft;
        });
    }

    /**
     * Unix line breaks, no surrounding blank space.
     */
    public static function normalize(string $body): string
    {
        return trim(str_replace("\r\n", "\n", $body));
    }

    /**
     * @throws ValidationException on "body"
     */
    public static function validate(string $body): void
    {
        Validator::make(['body' => $body], ['body' => ['string', 'max:'.self::MAX_LENGTH]])->validate();
    }
}
