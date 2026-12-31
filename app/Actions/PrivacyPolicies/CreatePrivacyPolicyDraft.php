<?php

namespace App\Actions\PrivacyPolicies;

use App\Models\PrivacyPolicy;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A new version, as a draft with the next number and a copy of the text in
 * force (empty for the first one). One draft at a time: the database keeps
 * that rule with a unique generated column.
 */
class CreatePrivacyPolicyDraft
{
    /**
     * @throws ValidationException on "policy" when there is a draft already
     */
    public function handle(User $by): PrivacyPolicy
    {
        try {
            return DB::transaction(function () use ($by): PrivacyPolicy {
                // A plain read for a clear message; the unique indexes on the
                // draft slot and the version settle two administrators at once.
                if (PrivacyPolicy::query()->draft()->exists()) {
                    throw $this->draftExists();
                }

                $current = PrivacyPolicy::query()->published()->orderByDesc('version')->first();
                $lastVersion = (int) PrivacyPolicy::query()->max('version');

                $draft = new PrivacyPolicy;
                $draft->forceFill([
                    'version' => $lastVersion + 1,
                    'body' => $current === null ? '' : $current->body,
                    'created_by' => $by->id,
                ])->save();

                return $draft;
            });
        } catch (UniqueConstraintViolationException) {
            // Another administrator created a draft at the same moment.
            throw $this->draftExists();
        }
    }

    private function draftExists(): ValidationException
    {
        return ValidationException::withMessages([
            'policy' => __('There is already a draft: edit it, publish it or delete it first.'),
        ]);
    }
}
