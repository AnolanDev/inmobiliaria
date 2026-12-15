<?php

namespace App\Actions\Projects;

use App\Models\Project;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Chooses which advisors attend a project and their order (replaces the
 * previous choice). The public site follows that order.
 */
class SetProjectAdvisors
{
    /**
     * @param  list<int|string>  $advisorIds  in the project's order
     *
     * @throws ValidationException on "advisor_ids"
     */
    public function handle(Project $project, array $advisorIds): void
    {
        /** @var array{advisor_ids: list<int|string>} $validated */
        $validated = Validator::make(['advisor_ids' => $advisorIds], [
            'advisor_ids' => ['list', 'max:100'],
            'advisor_ids.*' => ['integer', 'distinct', Rule::exists('advisors', 'id')],
        ])->validate();

        $sync = [];

        foreach ($validated['advisor_ids'] as $position => $advisorId) {
            $sync[(int) $advisorId] = ['sort_order' => $position + 1];
        }

        $project->advisors()->sync($sync);
        $project->unsetRelation('advisors');
    }
}
