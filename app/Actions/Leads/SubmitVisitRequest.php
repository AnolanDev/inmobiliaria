<?php

namespace App\Actions\Leads;

use App\Enums\LeadEventType;
use App\Enums\LeadStatus;
use App\Enums\Role;
use App\Enums\VisitPreference;
use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\PrivacyPolicy;
use App\Models\Project;
use App\Models\Unit;
use App\Models\User;
use App\Support\ColombianPhone;
use App\Support\VisitRequestLimiter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Saves a visit request from the public site. The visitor must accept the
 * privacy policy in force: if it changed since the form was opened, the
 * request is refused so they read the new one. The same mobile for the
 * same project within config('leads.repeat_window_hours') adds to the
 * request already there instead of creating another.
 *
 * A new request goes to the project's first advisor (in the project's
 * order) with an active advisor account, or stays unassigned. The
 * e-mails go after the commit (NotifyAboutLead), through the queue.
 *
 * The hidden field and the minimum time are checked by the form, which
 * drops those submissions silently; the IP only feeds the limiter.
 */
class SubmitVisitRequest
{
    public const NAME_MAX_LENGTH = 120;

    public const MESSAGE_MAX_LENGTH = 1000;

    public function __construct(private NotifyAboutLead $notifyAboutLead) {}

    /**
     * @param  array{project_id: int|string|null, unit_id?: int|string|null, name: string, phone: string, email?: string|null, preference: string, message?: string|null, accepts_privacy_policy: bool, privacy_policy_id: int|null}  $input
     *
     * @throws ValidationException
     */
    public function handle(array $input, string $ip): Lead
    {
        if (VisitRequestLimiter::tooMany($ip)) {
            throw ValidationException::withMessages([
                'form' => __('You have sent several requests. Try again later or write to us on WhatsApp.'),
            ]);
        }

        $input['name'] = trim($input['name']);
        $input['email'] = ($email = trim((string) ($input['email'] ?? ''))) === '' ? null : $email;
        $input['message'] = ($message = trim((string) ($input['message'] ?? ''))) === '' ? null : $message;

        Validator::make($input, [
            'project_id' => ['required'],
            'name' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH],
            'phone' => ['required', 'string', ColombianPhone::rule(mobileOnly: true)],
            'email' => ['nullable', 'email', 'max:254'],
            'preference' => ['required', Rule::enum(VisitPreference::class)],
            'message' => ['nullable', 'string', 'max:'.self::MESSAGE_MAX_LENGTH],
            'accepts_privacy_policy' => ['accepted'],
        ], [
            'project_id.required' => __('Choose a project.'),
            'accepts_privacy_policy.accepted' => __('Accept the privacy policy to send your request.'),
        ])->validate();

        $project = $this->publishedProject($input['project_id']);
        $unit = $this->publicUnit($project, $input['unit_id'] ?? null);
        $policy = PrivacyPolicy::current();

        if ($policy === null || $policy->id !== $input['privacy_policy_id']) {
            throw ValidationException::withMessages([
                'accepts_privacy_policy' => __('The privacy policy changed: review it and accept it again.'),
            ]);
        }

        VisitRequestLimiter::hit($ip);

        $phone = (string) ColombianPhone::normalize($input['phone'], mobileOnly: true);

        [$lead, $isNew] = DB::transaction(function () use ($input, $project, $unit, $policy, $phone): array {
            // A plain read: two identical requests at the same instant may
            // both be saved, which is harmless; a locking read here would take
            // gap locks on every submission.
            $existing = Lead::query()
                ->where('project_id', $project->id)
                ->where('phone', $phone)
                ->where('created_at', '>=', now()->subHours(config()->integer('leads.repeat_window_hours')))
                ->latest('id')
                ->value('id');

            if ($existing !== null) {
                $lead = Lead::query()->lockForUpdate()->whereKey($existing)->firstOrFail();
                // The newest acceptance counts: the policy may have changed since.
                $lead->forceFill(['last_activity_at' => now(), 'privacy_policy_id' => $policy->id, 'privacy_accepted_at' => now()])->save();
                LeadEvent::record($lead, LeadEventType::Repeated, null, $input['message']);

                return [$lead, false];
            }

            $advisor = $this->firstAdvisorOf($project);

            $lead = new Lead;
            $lead->forceFill([
                'project_id' => $project->id,
                'unit_id' => $unit?->id,
                'name' => $input['name'],
                'phone' => $phone,
                'email' => $input['email'],
                'preference' => VisitPreference::from($input['preference']),
                'message' => $input['message'],
                'status' => LeadStatus::New,
                'assigned_user_id' => $advisor?->id,
                'privacy_policy_id' => $policy->id,
                'privacy_accepted_at' => now(),
                'last_activity_at' => now(),
            ])->save();

            LeadEvent::record($lead, LeadEventType::Received, null);

            if ($advisor !== null) {
                LeadEvent::record($lead, LeadEventType::Assigned, null, assignedUserId: $advisor->id);
            }

            return [$lead, true];
        });

        if ($isNew) {
            $this->notifyAboutLead->newRequest($lead);
        }

        return $lead;
    }

    /**
     * The first advisor of the project, in the project's order, whose
     * account is active and still an advisor.
     */
    private function firstAdvisorOf(Project $project): ?User
    {
        return User::query()
            ->select('users.*')
            ->join('advisors', 'advisors.user_id', '=', 'users.id')
            ->join('advisor_project', 'advisor_project.advisor_id', '=', 'advisors.id')
            ->where('advisor_project.project_id', $project->id)
            ->where('users.role', Role::Advisor)
            ->whereNull('users.deactivated_at')
            ->orderBy('advisor_project.sort_order')
            ->orderBy('advisors.id')
            ->first();
    }

    /**
     * @throws ValidationException
     */
    private function publishedProject(int|string|null $id): Project
    {
        $project = is_numeric($id) ? Project::forPublicSite()->whereKey((int) $id)->first() : null;

        if ($project === null) {
            throw ValidationException::withMessages(['project_id' => __('Choose a project.')]);
        }

        return $project;
    }

    /**
     * @throws ValidationException
     */
    private function publicUnit(Project $project, int|string|null $id): ?Unit
    {
        if ($id === null || $id === '') {
            return null;
        }

        $unit = is_numeric($id) ? Unit::forPublicSite()->where('units.project_id', $project->id)->whereKey((int) $id)->first() : null;

        if ($unit === null) {
            throw ValidationException::withMessages(['form' => __('The unit is no longer on the site. Reload the page.')]);
        }

        return $unit;
    }
}
