<?php

use App\Models\Lead;
use App\Models\PrivacyPolicy;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * The CHECK constraints of the visit requests and their append-only
 * history, which goes away only with its request (cascade).
 */

function leadEventRow(Lead $lead, array $overrides = []): array
{
    return [
        'lead_id' => $lead->id,
        'event' => 'received',
        'occurred_at' => now(),
        ...$overrides,
    ];
}

it('rejects invalid requests', function (array $values) {
    $lead = Lead::factory()->create();

    expect(fn () => DB::table('leads')->where('id', $lead->id)->update($values))->toThrow(QueryException::class);
})->with([
    'empty name' => [['name' => '']],
    'landline' => [['phone' => '+576012345678']],
    'phone without country code' => [['phone' => '3001234567']],
    'unknown preference' => [['preference' => 'tomorrow']],
    'unknown status' => [['status' => 'won']],
]);

it('keeps the history append-only', function () {
    $lead = Lead::factory()->create();
    $id = DB::table('lead_events')->insertGetId(leadEventRow($lead));

    expect(fn () => DB::table('lead_events')->where('id', $id)->update(['note' => 'Otra nota']))
        ->toThrow(QueryException::class, 'lead_events is append-only: rows cannot be changed')
        ->and(fn () => DB::table('lead_events')->where('id', $id)->delete())
        ->toThrow(QueryException::class, 'lead_events is append-only: rows cannot be deleted');
});

it('accepts only consistent history rows', function (array $overrides) {
    $lead = Lead::factory()->create();

    expect(fn () => DB::table('lead_events')->insert(leadEventRow($lead, $overrides)))->toThrow(QueryException::class);
})->with([
    'unknown event' => [['event' => 'called']],
    'status change without status' => [['event' => 'status_changed', 'note' => 'Nota']],
    'status on another event' => [['event' => 'received', 'status' => 'new']],
    'status change without person' => [['event' => 'status_changed', 'status' => 'closed', 'note' => 'Nota']],
    'note without text' => fn () => ['event' => 'note_added', 'user_id' => User::factory()->admin()->create()->id, 'note' => ''],
]);

it('deletes the history with its request, and only then', function () {
    $lead = Lead::factory()->create();
    DB::table('lead_events')->insert(leadEventRow($lead));

    $lead->delete();

    expect(DB::table('lead_events')->where('lead_id', $lead->id)->count())->toBe(0);
});

it('keeps a privacy policy version with requests from being deleted', function () {
    $published = PrivacyPolicy::factory()->published()->create();
    // Only a published version is ever accepted; a draft here checks the foreign key itself.
    $draft = PrivacyPolicy::factory()->create();
    Lead::factory()->create(['privacy_policy_id' => $published->id]);
    Lead::factory()->create(['privacy_policy_id' => $draft->id]);

    expect(fn () => DB::table('privacy_policies')->where('id', $published->id)->delete())->toThrow(QueryException::class)
        ->and(fn () => DB::table('privacy_policies')->where('id', $draft->id)->delete())->toThrow(QueryException::class, 'foreign key')
        ->and(PrivacyPolicy::query()->whereKey([$published->id, $draft->id])->count())->toBe(2);
});

it('keeps an advisor in a request history from being deleted, and leaves a request without history unassigned', function () {
    $advisor = User::factory()->advisor()->create();
    $withHistory = Lead::factory()->create(['assigned_user_id' => $advisor->id]);
    DB::table('lead_events')->insert(leadEventRow($withHistory, ['event' => 'assigned', 'assigned_user_id' => $advisor->id]));

    expect(fn () => DB::table('users')->where('id', $advisor->id)->delete())->toThrow(QueryException::class);

    $other = User::factory()->advisor()->create();
    $withoutHistory = Lead::factory()->create(['assigned_user_id' => $other->id]);
    DB::table('users')->where('id', $other->id)->delete();

    expect($withoutHistory->fresh()?->assigned_user_id)->toBeNull();
});
