<?php

use App\Actions\PrivacyPolicies\DeletePrivacyPolicyDraft;
use App\Actions\PrivacyPolicies\PublishPrivacyPolicy;
use App\Actions\PrivacyPolicies\SavePrivacyPolicyDraft;
use App\Models\PrivacyPolicy;
use App\Models\User;
use App\Support\Format;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * The privacy policy page (administrators only): a draft with the next
 * version and the text in force, edited with a preview, then published or
 * deleted. A published version is never changed.
 */

function privacyPolicyPage(User $actor): Testable
{
    return Livewire::actingAs($actor)->test('pages::panel.privacy-policy');
}

function policyDraft(): ?PrivacyPolicy
{
    return PrivacyPolicy::query()->draft()->first();
}

describe('access', function () {
    it('is only for administrators', function (string $role, bool $allowed) {
        $user = User::factory()->{$role}()->create();

        $page = $this->actingAs($user)->get(route('privacy-policy.index'));
        $menu = $this->actingAs($user)->get(route('dashboard'));

        if ($allowed) {
            $page->assertOk()->assertSee(__('No version is published: the website does not show the policy.'));
            $menu->assertSee('data-test="nav-privacy-policy"', escape: false);
        } else {
            $page->assertForbidden();
            $menu->assertDontSee('data-test="nav-privacy-policy"', escape: false);
        }
    })->with([
        'admin' => ['admin', true],
        'editor' => ['editor', false],
        'advisor' => ['advisor', false],
    ]);

    it('checks each action on its own, not only when the page opens', function (string $action) {
        $page = privacyPolicyPage(User::factory()->admin()->create());

        if ($action !== 'create') {
            $page->call('createDraft');
        }

        // The session changes hands after the page was opened.
        $this->actingAs(User::factory()->editor()->create());

        match ($action) {
            'create' => $page->call('createDraft')->assertForbidden(),
            'save' => $page->set('body', 'Texto cambiado')->call('saveDraft')->assertForbidden(),
            'publish' => $page->set('body', 'Texto cambiado')->call('publish')->assertForbidden(),
            'delete' => $page->call('deleteDraft')->assertForbidden(),
        };

        $draft = policyDraft();

        expect(PrivacyPolicy::query()->published()->exists())->toBeFalse();

        if ($action === 'create') {
            expect($draft)->toBeNull();
        } else {
            expect($draft?->body)->toBe('');
        }
    })->with(['create', 'save', 'publish', 'delete']);
});

describe('versions', function () {
    it('starts the first version as an empty draft', function () {
        privacyPolicyPage(User::factory()->admin()->create())
            ->call('createDraft')
            ->assertHasNoErrors()
            ->assertSet('body', '')
            ->assertSee('data-test="draft-editor"', escape: false);

        expect(policyDraft()?->version)->toBe(1);
    });

    it('starts a new version with the next number and the text in force', function () {
        PrivacyPolicy::factory()->published()->create(['version' => 4, 'body' => 'Texto viejo.']);
        PrivacyPolicy::factory()->published()->create(['version' => 5, 'body' => 'Texto vigente inventado.']);

        privacyPolicyPage(User::factory()->admin()->create())
            ->call('createDraft')
            ->assertSet('body', 'Texto vigente inventado.');

        expect(policyDraft()?->only(['version', 'body']))->toBe(['version' => 6, 'body' => 'Texto vigente inventado.']);
    });

    it('keeps one draft at a time', function () {
        $admin = User::factory()->admin()->create();
        privacyPolicyPage($admin)->call('createDraft');

        privacyPolicyPage($admin)
            ->assertDontSee('data-test="new-version-button"', escape: false)
            ->call('createDraft')
            ->assertHasErrors('policy')
            ->assertSee(__('There is already a draft: edit it, publish it or delete it first.'));

        expect(PrivacyPolicy::query()->count())->toBe(1);
    });

    it('saves the draft and previews the text without HTML nor unsafe links', function () {
        $page = privacyPolicyPage(User::factory()->admin()->create())
            ->call('createDraft')
            ->set('body', "# Política inventada\r\n\r\n<script>alert(1)</script>\r\n[Clic](javascript:alert(1)) y **negrita**")
            ->assertSeeHtml('<h1>Política inventada</h1>')
            ->assertSeeHtml('<strong>negrita</strong>')
            ->assertDontSeeHtml('<script>alert(1)</script>')
            ->assertDontSeeHtml('javascript:alert');

        $page->call('saveDraft')->assertHasNoErrors();

        expect(policyDraft()?->body)->toBe("# Política inventada\n\n<script>alert(1)</script>\n[Clic](javascript:alert(1)) y **negrita**");
    });

    it('publishes the text on screen as the version in force', function () {
        Carbon::setTestNow('2026-12-08 04:30:00');
        $admin = User::factory()->admin()->create(['name' => 'Administradora Inventada']);

        privacyPolicyPage($admin)
            ->call('createDraft')
            ->set('body', 'Texto final inventado.')
            ->call('publish')
            ->assertHasNoErrors()
            ->assertSet('body', '')
            ->assertSee(__('In force'))
            ->assertSee(__('Published on :date by :name', ['date' => Format::dateTime(now()), 'name' => 'Administradora Inventada']));

        $current = PrivacyPolicy::current();

        expect($current?->only(['version', 'body', 'published_by']))->toBe(['version' => 1, 'body' => 'Texto final inventado.', 'published_by' => $admin->id])
            ->and($current?->published_at?->toDateTimeString())->toBe('2026-12-08 04:30:00')
            ->and(policyDraft())->toBeNull();
    });

    it('marks the older published versions as replaced', function () {
        PrivacyPolicy::factory()->published()->create(['version' => 1]);
        PrivacyPolicy::factory()->published()->create(['version' => 2]);

        privacyPolicyPage(User::factory()->admin()->create())
            ->assertSeeInOrder([__('Version :version', ['version' => 2]), __('In force'), __('Version :version', ['version' => 1]), __('Replaced')]);
    });

    it('does not publish a draft without text', function () {
        privacyPolicyPage(User::factory()->admin()->create())
            ->call('createDraft')
            ->set('body', "  \n  ")
            ->call('publish')
            ->assertHasErrors(['policy' => __('Write the text of the policy before publishing it.')]);

        expect(PrivacyPolicy::query()->published()->exists())->toBeFalse();
    });

    it('deletes the draft', function () {
        privacyPolicyPage(User::factory()->admin()->create())
            ->call('createDraft')
            ->call('deleteDraft')
            ->assertHasNoErrors()
            ->assertSee('data-test="new-version-button"', escape: false);

        expect(PrivacyPolicy::query()->exists())->toBeFalse();
    });

    it('acts only on the draft it opened, never on one created meanwhile', function (string $action) {
        $admin = User::factory()->admin()->create();
        $page = privacyPolicyPage($admin)->call('createDraft')->set('body', 'Texto de la primera pestaña.');

        // Another tab publishes that draft and starts the next one.
        $other = privacyPolicyPage($admin)->set('body', 'Texto publicado en la otra pestaña.')->call('publish');
        $other->call('createDraft')->set('body', 'Borrador nuevo de la otra pestaña.')->call('saveDraft');

        $page->call(match ($action) {
            'save' => 'saveDraft',
            'publish' => 'publish',
            'delete' => 'deleteDraft',
        })->assertHasErrors('policy')
            ->assertSee(__('This draft was published or deleted meanwhile: reload the page to see the current versions.'));

        expect(PrivacyPolicy::query()->orderBy('version')->pluck('body', 'version')->all())->toBe([
            1 => 'Texto publicado en la otra pestaña.',
            2 => 'Borrador nuevo de la otra pestaña.',
        ])->and(policyDraft()?->version)->toBe(2);
    })->with(['save', 'publish', 'delete']);

    it('never changes, publishes again nor deletes a published version', function (string $action) {
        $admin = User::factory()->admin()->create();
        $published = PrivacyPolicy::factory()->published()->create(['body' => 'Texto publicado.']);
        $publishedAt = $published->published_at?->toDateTimeString();

        expect(fn () => match ($action) {
            'save' => app(SavePrivacyPolicyDraft::class)->handle($published, 'Otro texto'),
            'publish' => app(PublishPrivacyPolicy::class)->handle($admin, $published, 'Otro texto'),
            'delete' => app(DeletePrivacyPolicyDraft::class)->handle($published),
        })->toThrow(ValidationException::class, __('A published version cannot be changed: create a new version.'));

        $fresh = $published->fresh();

        expect($fresh?->body)->toBe('Texto publicado.')
            ->and($fresh?->published_at?->toDateTimeString())->toBe($publishedAt)
            ->and($admin->can('update', $published))->toBeFalse()
            ->and($admin->can('delete', $published))->toBeFalse();
    })->with(['save', 'publish', 'delete']);
});
