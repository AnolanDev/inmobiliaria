<?php

namespace App\Actions\Projects;

use App\Models\Project;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Chooses which advisors attend a project (replaces the previous choice).
 */
class SetProjectAdvisors
{
    /**
     * @param  list<int|string>  $advisorIds
     *
     * @throws ValidationException on "advisor_ids"
     */
    public function handle(Project $project, array $advisorIds): void
    {
        /** @var array{advisor_ids: list<int|string>} $validated */
        $validated = Validator::make(['advisor_ids' => $advisorIds], [
            'advisor_ids' => ['array'],
            'advisor_ids.*' => ['integer', 'distinct', Rule::exists('advisors', 'id')],
        ])->validate();

        $project->advisors()->sync(array_map(intval(...), $validated['advisor_ids']));
    }
}
