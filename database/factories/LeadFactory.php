<?php

namespace Database\Factories;

use App\Enums\LeadStatus;
use App\Enums\VisitPreference;
use App\Models\Lead;
use App\Models\PrivacyPolicy;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Invented visit requests only: never real names, phones or e-mails. No
 * history rows are created: tests that need them use the actions.
 *
 * @extends Factory<Lead>
 */
class LeadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory()->published(),
            'unit_id' => null,
            'name' => 'Visitante Inventado '.fake()->unique()->numberBetween(1, 99999),
            // 555: a prefix no real mobile uses.
            'phone' => '+57300555'.fake()->numerify('####'),
            'email' => null,
            'preference' => VisitPreference::ThisWeekend,
            'message' => null,
            'status' => LeadStatus::New,
            'assigned_user_id' => null,
            'privacy_policy_id' => PrivacyPolicy::factory()->published(),
            'privacy_accepted_at' => now(),
            'last_activity_at' => now(),
        ];
    }
}
