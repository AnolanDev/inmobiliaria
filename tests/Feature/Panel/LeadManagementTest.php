<?php

use App\Actions\Leads\SubmitVisitRequest;
use App\Enums\LeadEventType;
use App\Enums\LeadStatus;
use App\Enums\Role;
use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\PrivacyPolicy;
use App\Models\User;
use App\Notifications\NewLeadNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * The panel's visit requests: administrators see and manage all of them;
 * an advisor only the ones assigned to them; editors none. The visitor's
 * data never leaves through serialization.
 */

beforeEach(function () {
    Notification::fake();
});

function leadPage(User $actor, Lead $lead): Testable
{
    return Livewire::actingAs($actor)->test('pages::panel.leads.show', ['lead' => $lead]);
}

function leadList(User $actor, array $query = []): Testable
{
    return Livewire::withQueryParams($query)->actingAs($actor)->test('pages::panel.leads.index');
}

it('lets administrators and advisors in, never editors', function () {
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())->get(route('leads.index'))->assertOk();
    $this->actingAs(User::factory()->advisor()->create())->get(route('leads.index'))->assertOk();
    $this->actingAs(User::factory()->editor()->create())->get(route('leads.index'))->assertForbidden();
});

it('shows an advisor only the requests assigned to them', function () {
    $advisor = User::factory()->advisor()->create();
    $mine = Lead::factory()->create(['name' => 'Visitante Propia', 'assigned_user_id' => $advisor->id]);
    $other = Lead::factory()->create(['name' => 'Visitante Ajena', 'assigned_user_id' => User::factory()->advisor()->create()->id]);
    Lead::factory()->create(['name' => 'Visitante Sin Asignar']);

    leadList($advisor)->assertSee('Visitante Propia')->assertDontSee('Visitante Ajena')->assertDontSee('Visitante Sin Asignar');
    leadList($advisor, ['asesor' => (string) $other->assigned_user_id])->assertDontSee('Visitante Ajena');

    $this->actingAs($advisor)->get(route('leads.show', $mine))->assertOk()->assertSee('Visitante Propia');
    $this->actingAs($advisor)->get(route('leads.show', $other))->assertForbidden();
});

it('forbids an advisor every action on another advisor\'s request, and the editors too', function (string $role, string $action) {
    $lead = Lead::factory()->create(['assigned_user_id' => User::factory()->advisor()->create()->id]);
    // Opened by an administrator; then someone else sends each action.
    $page = leadPage(User::factory()->admin()->create(), $lead)
        ->set('newStatus', 'closed')
        ->set('note', 'Nota inventada')
        ->set('advisorId', (string) $lead->assigned_user_id);

    $this->actingAs(User::factory()->{$role}()->create());

    $page->call($action, ...($action === 'startAction' ? ['change-status'] : []))->assertForbidden();

    expect($lead->fresh()?->status)->toBe(LeadStatus::New)
        ->and($lead->events()->count())->toBe(0);
})->with(['advisor', 'editor'])->with(['startAction', 'changeStatus', 'addNote', 'assign', 'delete']);

it('lets an assigned advisor neither assign nor delete', function (string $action) {
    $advisor = User::factory()->advisor()->create();
    $lead = Lead::factory()->create(['assigned_user_id' => $advisor->id]);

    leadPage($advisor, $lead)->set('note', 'Nota inventada')->set('advisorId', (string) $advisor->id)->call($action)->assertForbidden();

    expect(Lead::query()->whereKey($lead->id)->exists())->toBeTrue();
})->with(['assign', 'delete']);

it('lets administrators filter by status, project and advisor, also the unassigned ones', function () {
    $admin = User::factory()->admin()->create();
    $advisor = User::factory()->advisor()->create();
    Lead::factory()->create(['name' => 'Visitante Asignada', 'assigned_user_id' => $advisor->id]);
    Lead::factory()->create(['name' => 'Visitante Libre']);
    Lead::factory()->create(['name' => 'Visitante Cerrada', 'status' => LeadStatus::Closed]);

    leadList($admin, ['asesor' => 'sin-asignar'])->assertSee('Visitante Libre')->assertDontSee('Visitante Asignada');
    leadList($admin, ['asesor' => (string) $advisor->id])->assertSee('Visitante Asignada')->assertDontSee('Visitante Libre');
    leadList($admin, ['estado' => 'closed'])->assertSee('Visitante Cerrada')->assertDontSee('Visitante Libre');

    $project = catalogProject();
    Lead::factory()->create(['name' => 'Visitante Del Proyecto', 'project_id' => $project->id]);
    leadList($admin, ['proyecto' => (string) $project->id])->assertSee('Visitante Del Proyecto')->assertDontSee('Visitante Libre');
});

it('stops showing a request to an advisor as soon as it is reassigned, even on a page already open', function () {
    $advisor = User::factory()->advisor()->create();
    $lead = Lead::factory()->create(['name' => 'Visitante Reasignada', 'assigned_user_id' => $advisor->id]);
    $page = leadPage($advisor, $lead)->assertSee('Visitante Reasignada');

    $lead->forceFill(['assigned_user_id' => User::factory()->advisor()->create()->id])->save();

    $page->call('$refresh')->assertForbidden();
});

it('changes the status with a required note, and adds notes, moving the retention clock', function () {
    $advisor = User::factory()->advisor()->create();
    $lead = Lead::factory()->create(['assigned_user_id' => $advisor->id, 'last_activity_at' => now()->subMonth()]);

    leadPage($advisor, $lead)->set('newStatus', 'contacted')->set('note', '  ')->call('changeStatus')->assertHasErrors(['note']);
    leadPage($advisor, $lead)->set('newStatus', 'contacted')->set('note', 'Llamé y agendamos el sábado.')->call('changeStatus')->assertHasNoErrors();
    leadPage($advisor, $lead)->set('newStatus', 'contacted')->set('note', 'Otra vez')->call('changeStatus')->assertHasErrors(['status']);
    leadPage($advisor, $lead)->set('note', 'Confirmó por WhatsApp.')->call('addNote')->assertHasNoErrors();

    $lead->refresh();

    expect($lead->status)->toBe(LeadStatus::Contacted)
        ->and($lead->last_activity_at->isToday())->toBeTrue()
        ->and($lead->events->map(fn ($event) => [$event->event, $event->user_id, $event->note])->all())->toBe([
            [LeadEventType::NoteAdded, $advisor->id, 'Confirmó por WhatsApp.'],
            [LeadEventType::StatusChanged, $advisor->id, 'Llamé y agendamos el sábado.'],
        ]);
});

it('lets administrators assign a request to an active advisor, who gets an e-mail', function () {
    $admin = User::factory()->admin()->create();
    $advisor = User::factory()->advisor()->create();
    $deactivated = User::factory()->advisor()->create(['deactivated_at' => now()]);
    $editor = User::factory()->editor()->create();
    $lead = Lead::factory()->create();

    foreach ([$deactivated, $editor] as $wrong) {
        leadPage($admin, $lead)->set('advisorId', (string) $wrong->id)->call('assign')->assertHasErrors(['advisor']);
    }

    leadPage($admin, $lead)->set('advisorId', (string) $advisor->id)->call('assign')->assertHasNoErrors();

    expect($lead->fresh()?->assigned_user_id)->toBe($advisor->id);
    Notification::assertSentTo($advisor, NewLeadNotification::class);
    Notification::assertNotSentTo([$deactivated, $editor], NewLeadNotification::class);
});

it('keeps the requests of a deactivated advisor, marked for the administrators to reassign', function () {
    $admin = User::factory()->admin()->create();
    $advisor = User::factory()->advisor()->create(['name' => 'Asesora Inventada']);
    $lead = Lead::factory()->create(['assigned_user_id' => $advisor->id]);

    $advisor->forceFill(['deactivated_at' => now()])->save();

    leadList($admin)->assertSee('Asesora Inventada')->assertSee('data-test="deactivated-advisor-'.$lead->id.'"', false);
    expect($lead->fresh()?->assigned_user_id)->toBe($advisor->id);

    $former = User::factory()->advisor()->create();
    $formerLead = Lead::factory()->create(['assigned_user_id' => $former->id]);
    $former->forceFill(['role' => Role::Editor])->save();

    leadList($admin)->assertSee('data-test="former-advisor-'.$formerLead->id.'"', false);
});

it('lets only administrators delete a request, with a reason, taking its history and logging no visitor data', function () {
    Log::spy();
    $admin = User::factory()->admin()->create();
    PrivacyPolicy::factory()->published()->create();
    PrivacyPolicy::forgetCurrent();
    $this->travel(10)->seconds();
    $lead = app(SubmitVisitRequest::class)->handle([
        'project_id' => catalogProject()->id,
        'name' => 'Visitante Inventada',
        'phone' => '3001234567',
        'preference' => 'call_me',
        'accepts_privacy_policy' => true,
        'privacy_policy_id' => PrivacyPolicy::current()?->id,
    ], '198.51.100.7');

    leadPage($admin, $lead)->set('note', '')->call('delete')->assertHasErrors(['note']);
    leadPage($admin, $lead)->set('note', 'La titular pidió borrar sus datos.')->call('delete')->assertRedirect(route('leads.index'));

    expect(Lead::query()->whereKey($lead->id)->exists())->toBeFalse()
        ->and(DB::table('lead_events')->where('lead_id', $lead->id)->count())->toBe(0);
    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context) => $context['lead_id'] === $lead->id
        && ! str_contains(json_encode($context), 'Visitante Inventada')
        && ! str_contains(json_encode($context), '3001234567'));
});

it('never sends the visitor data through serialization, nor in the queued e-mail job', function () {
    $lead = Lead::factory()->create(['name' => 'Visitante Secreta', 'email' => 'secreta@example.com', 'message' => 'Mensaje secreto']);
    $event = LeadEvent::record($lead, LeadEventType::Repeated, null, 'Mensaje repetido secreto');

    expect(json_encode($lead->toArray()))->not->toContain('Visitante Secreta')->not->toContain('secreta@example.com')
        ->not->toContain('Mensaje secreto')->not->toContain($lead->phone)
        ->and(json_encode($event->toArray()))->not->toContain('Mensaje repetido secreto')
        // The queue stores the job: the request goes as its id, read again when the e-mail is sent.
        ->and(serialize(new NewLeadNotification($lead, assignedToYou: false)))->not->toContain('Visitante Secreta')->not->toContain($lead->phone);
});

it('shows the menu entry only to those who may see requests', function () {
    $this->actingAs(User::factory()->advisor()->create())->get(route('dashboard'))->assertSee('data-test="nav-leads"', false);
    $this->actingAs(User::factory()->editor()->create())->get(route('dashboard'))->assertDontSee('data-test="nav-leads"', false);
});
