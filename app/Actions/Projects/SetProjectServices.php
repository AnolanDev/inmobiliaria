<?php

namespace App\Actions\Projects;

use App\Enums\ProjectServiceType;
use App\Models\Project;
use App\Models\ProjectService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Sets the services a project has (from the fixed list), each with an
 * optional detail. The ones left out are removed. Administrators and
 * editors; the project form calls it inside the project's transaction.
 */
class SetProjectServices
{
    public const DETAIL_MAX_LENGTH = 160;

    /**
     * @param  array<string, string|null>  $services  service value => detail (empty: no detail)
     *
     * @throws ValidationException on "services" or "services.{value}"
     */
    public function handle(Project $project, array $services): void
    {
        $keys = array_map(strval(...), array_keys($services));
        $unknown = array_diff($keys, array_map(fn (ProjectServiceType $type): string => $type->value, ProjectServiceType::cases()));

        if ($unknown !== []) {
            throw ValidationException::withMessages(['services' => __('Choose services from the list.')]);
        }

        $details = [];

        foreach ($services as $service => $detail) {
            $detail = trim((string) $detail);
            $details[(string) $service] = $detail === '' ? null : $detail;
        }

        Validator::make(['services' => $details], [
            'services.*' => ['nullable', 'string', 'max:'.self::DETAIL_MAX_LENGTH],
        ], [], ['services.*' => __('detail')])->validate();

        DB::transaction(function () use ($project, $details): void {
            ProjectService::query()->where('project_id', $project->id)->whereNotIn('service', array_keys($details))->delete();

            foreach ($details as $service => $detail) {
                $row = ProjectService::query()->where('project_id', $project->id)->where('service', $service)->first() ?? new ProjectService;
                $row->forceFill(['project_id' => $project->id, 'service' => $service, 'detail' => $detail])->save();
            }
        });

        $project->unsetRelation('services');
    }
}
