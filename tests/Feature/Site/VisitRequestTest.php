<?php

use App\Enums\LeadEventType;
use App\Enums\Role;
use App\Models\Advisor;
use App\Models\Lead;
use App\Models\PrivacyPolicy;
use App\Models\Project;
use App\Models\SiteSetting;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\NewLeadNotification;
use App\Support\VisitRequestLimiter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * "Agende su visita" on the public site: consent to the policy in force,
 * spam protection without third parties, automatic assignment and the
 * queued notices.
 */

beforeEach(function () {
    Notification::fake();
});

function visitForm(?Project $project = null, ?Unit $unit = null): Testable
{
    return Livewire::test('site.visit-request', array_filter(['projectId' => $project?->id, 'unitId' => $unit?->id]));
}

/**
 * The form filled with invented data, opened long enough ago.
 *
 * @param  array<string, mixed>  $overrides
 */
function fillVisitForm(Testable $form, array $overrides = []): Testable
{
    test()->travel(10)->seconds();

    foreach ([
        'name' => 'Visitante Inventada',
        'phone' => '300 123 4567',
        'email' => 'visitante@example.com',
        'preference' => 'this_weekend',
        'message' => 'Quiero conocer los lotes.',
        'acceptsPrivacyPolicy' => true,
        ...$overrides,
    ] as $property => $value) {
        $form->set($property, $value);
    }

    return $form;
}

function advisorWithAccount(Project $project, int $sortOrder, array $userAttributes = []): User
{
    $user = User::factory()->advisor()->create($userAttributes);
    $advisor = Advisor::factory()->create(['user_id' => $user->id]);
    $project->advisors()->attach($advisor->id, ['sort_order' => $sortOrder]);

    return $user;
}

it('exists only while a privacy policy is published, with its button', function () {
    $project = catalogProject();
    $unit = catalogUnit($project, 100);
    // A draft is not a policy in force.
    PrivacyPolicy::factory()->create();

    foreach ([route('site.project', $project->slug), route('site.unit', [$project->slug, $unit->id])] as $page) {
        $this->get($page)->assertOk()
            ->assertDontSee('data-test="visit-request"', false)
            ->assertDontSee('data-test="visit-request-submit"', false)
            ->assertDontSee(__('Request a visit'));
    }
    visitForm()->assertDontSee(__('Schedule your visit'))->assertDontSee(__('Request a visit'));

    PrivacyPolicy::factory()->published()->create();
    PrivacyPolicy::forgetCurrent();

    foreach ([route('site.project', $project->slug), route('site.unit', [$project->slug, $unit->id])] as $page) {
        $this->get($page)->assertSee('data-test="visit-request-submit"', false)->assertSee(__('Request a visit'));
    }
    visitForm()->assertSee(__('Request a visit'));
});

describe('with a published policy', function () {
    beforeEach(function () {
        $this->policy = PrivacyPolicy::factory()->published()->create();
        PrivacyPolicy::forgetCurrent();
    });

    it('saves a request with the accepted policy version and its date', function () {
        $project = catalogProject();

        fillVisitForm(visitForm($project))->call('send')->assertHasNoErrors()->assertSet('sent', true)->assertSee(__('Thank you! We received your request.'));

        $lead = Lead::query()->sole();

        expect($lead->project_id)->toBe($project->id)
            ->and($lead->phone)->toBe('+573001234567')
            ->and($lead->privacy_policy_id)->toBe($this->policy->id)
            ->and($lead->privacy_accepted_at)->not->toBeNull()
            ->and($lead->events()->pluck('event')->all())->toBe([LeadEventType::Received]);
    });

    it('keeps the unit asked from its page', function () {
        $project = catalogProject();
        $unit = catalogUnit($project, 100);

        fillVisitForm(visitForm($project, $unit))->call('send')->assertHasNoErrors();

        expect(Lead::query()->sole()->unit_id)->toBe($unit->id);
    });

    it('requires the consent and valid details', function (array $overrides, string $field) {
        fillVisitForm(visitForm(catalogProject()), $overrides)->call('send')->assertHasErrors([$field]);

        expect(Lead::query()->count())->toBe(0);
    })->with([
        'no consent' => [['acceptsPrivacyPolicy' => false], 'acceptsPrivacyPolicy'],
        'no name' => [['name' => '  '], 'name'],
        'landline' => [['phone' => '601 234 5678'], 'phone'],
        'invalid e-mail' => [['email' => 'no-es-correo'], 'email'],
        'unknown preference' => [['preference' => 'manana'], 'preference'],
        'long message' => [['message' => str_repeat('a', 1001)], 'message'],
    ]);

    it('refuses a request when the policy changed after the form opened, and asks to accept the new one', function () {
        $form = visitForm(catalogProject());
        PrivacyPolicy::factory()->published()->create(['version' => $this->policy->version + 1]);
        PrivacyPolicy::forgetCurrent();

        fillVisitForm($form)->call('send')
            ->assertHasErrors(['acceptsPrivacyPolicy'])
            ->assertSee(__('The privacy policy changed: review it and accept it again.'))
            ->assertSet('acceptsPrivacyPolicy', false);

        expect(Lead::query()->count())->toBe(0);
    });

    it('drops spam silently: the hidden field and a too quick submission', function (bool $quick) {
        $form = visitForm(catalogProject());

        if ($quick) {
            foreach (['name' => 'Bot', 'phone' => '3001234567', 'preference' => 'call_me', 'acceptsPrivacyPolicy' => true] as $property => $value) {
                $form->set($property, $value);
            }
        } else {
            fillVisitForm($form, ['website' => 'https://spam.example']);
        }

        $form->call('send')->assertHasNoErrors()->assertSet('sent', true);

        expect(Lead::query()->count())->toBe(0);
        Notification::assertNothingSent();
    })->with(['hidden field' => false, 'too quick' => true]);

    it('limits the requests of one visitor, keyed by a hash of the IP', function () {
        $project = catalogProject();

        foreach (range(1, 3) as $number) {
            fillVisitForm(visitForm($project), ['phone' => '300 000 000'.$number])->call('send')->assertHasNoErrors();
        }

        fillVisitForm(visitForm($project), ['phone' => '300 000 0009'])->call('send')->assertHasErrors(['form']);

        expect(Lead::query()->count())->toBe(3);
    });

    it('also limits the requests of one visitor per day', function () {
        config(['leads.limits.per_10_minutes' => 100, 'leads.limits.per_day' => 2]);
        $project = catalogProject();

        foreach (range(1, 2) as $number) {
            fillVisitForm(visitForm($project), ['phone' => '300 000 000'.$number])->call('send')->assertHasNoErrors();
        }

        $this->travel(3)->hours();
        fillVisitForm(visitForm($project), ['phone' => '300 000 0009'])->call('send')->assertHasErrors(['form']);

        expect(Lead::query()->count())->toBe(2);
    });

    it('does not let the browser change the opening time, the policy version or the project', function (string $property, mixed $value) {
        visitForm(catalogProject())->set($property, $value);
    })->with([
        'opening time' => ['openedAt', 0],
        'policy version' => ['privacyPolicyId', 999_999],
        'project' => ['projectId', 999_999],
        'unit' => ['unitId', 999_999],
    ])->throws(CannotUpdateLockedPropertyException::class);

    it('never puts the IP in the limiter key', function () {
        $ip = '203.0.113.45';
        $key = VisitRequestLimiter::key($ip, 'per_day');

        expect($key)->not->toContain($ip)
            ->not->toContain('203.0.113')
            ->toBe(VisitRequestLimiter::key($ip, 'per_day'))
            ->not->toBe(VisitRequestLimiter::key('203.0.113.46', 'per_day'));

        VisitRequestLimiter::hit($ip);

        expect(Cache::has($key))->toBeTrue()
            ->and(Cache::has('visit-requests:per_day:'.$ip))->toBeFalse();
    });

    it('adds a repeated request of the same mobile and project to the one already there', function () {
        $project = catalogProject();

        fillVisitForm(visitForm($project))->call('send');
        fillVisitForm(visitForm($project), ['message' => 'Otra pregunta inventada'])->call('send')->assertHasNoErrors();

        $lead = Lead::query()->sole();

        expect($lead->events()->pluck('event')->all())->toBe([LeadEventType::Repeated, LeadEventType::Received])
            ->and(Lead::query()->sole()->privacy_policy_id)->toBe($this->policy->id)
            ->and($lead->events()->first()?->note)->toBe('Otra pregunta inventada');

        $this->travel(25)->hours();
        fillVisitForm(visitForm($project))->call('send');

        expect(Lead::query()->count())->toBe(2);
    });

    it('goes to the first advisor of the project with an active advisor account', function () {
        $project = catalogProject();
        Advisor::factory()->create(['user_id' => null])->projects()->attach($project->id, ['sort_order' => 1]);
        advisorWithAccount($project, 2, ['deactivated_at' => now()]);
        advisorWithAccount($project, 3, ['role' => Role::Editor]);
        $expected = advisorWithAccount($project, 4);
        advisorWithAccount($project, 5);

        fillVisitForm(visitForm($project))->call('send');

        $lead = Lead::query()->sole();

        expect($lead->assigned_user_id)->toBe($expected->id)
            ->and($lead->events()->pluck('event')->all())->toContain(LeadEventType::Assigned);
    });

    it('stays unassigned when no advisor of the project has an active account', function () {
        $project = catalogProject();
        advisorWithAccount($project, 1, ['deactivated_at' => now()]);

        fillVisitForm(visitForm($project))->call('send');

        expect(Lead::query()->sole()->assigned_user_id)->toBeNull();
    });

    it('e-mails the general address and the advisor through the queue, without the message or the visitor e-mail', function () {
        SiteSetting::query()->whereKey(1)->update(['contact_email' => 'avisos@example.com']);
        SiteSetting::forgetCurrent();
        $project = catalogProject(['name' => 'Lomas Inventadas']);
        $advisor = advisorWithAccount($project, 1);

        fillVisitForm(visitForm($project))->call('send');

        Notification::assertSentOnDemand(NewLeadNotification::class, function (NewLeadNotification $notification, array $channels, AnonymousNotifiable $notifiable) {
            $mail = $notification->toMail($notifiable)->render();

            return $notifiable->routes['mail'] === 'avisos@example.com'
                && str_contains($mail, 'Lomas Inventadas')
                && str_contains($mail, '+57 300 123 4567')
                && ! str_contains($mail, 'Quiero conocer los lotes')
                && ! str_contains($mail, 'visitante@example.com');
        });
        Notification::assertSentTo($advisor, NewLeadNotification::class, fn (NewLeadNotification $notification) => $notification->assignedToYou);
        expect(new NewLeadNotification(Lead::query()->sole(), false))->toBeInstanceOf(ShouldQueue::class);
    });

    it('sends nothing when there is no one to tell', function () {
        SiteSetting::query()->whereKey(1)->update(['contact_email' => null]);
        SiteSetting::forgetCurrent();

        fillVisitForm(visitForm(catalogProject()))->call('send')->assertHasNoErrors();

        expect(Lead::query()->count())->toBe(1);
        Notification::assertNothingSent();
    });

    it('offers the published projects when it has no project', function () {
        $published = catalogProject(['name' => 'Publicado Inventado']);
        Project::factory()->create(['name' => 'Borrador Inventado']);

        $form = visitForm()->assertSee('Publicado Inventado')->assertDontSee('Borrador Inventado');

        fillVisitForm($form)->call('send')->assertHasErrors(['chosenProjectId']);
        fillVisitForm($form, ['chosenProjectId' => (string) $published->id])->call('send')->assertHasNoErrors();

        expect(Lead::query()->sole()->project_id)->toBe($published->id);
    });

    it('refuses a draft project or a unit of another project', function () {
        $draft = Project::factory()->create();
        $project = catalogProject();
        $otherUnit = catalogUnit(catalogProject(), 100);

        fillVisitForm(visitForm($draft))->call('send')->assertHasErrors(['chosenProjectId']);
        fillVisitForm(visitForm($project, $otherUnit))->call('send')->assertHasErrors(['form']);

        expect(Lead::query()->count())->toBe(0);
    });
});
