<?php

use App\Actions\PrivacyPolicies\CreatePrivacyPolicyDraft;
use App\Actions\PrivacyPolicies\DeletePrivacyPolicyDraft;
use App\Actions\PrivacyPolicies\PublishPrivacyPolicy;
use App\Actions\PrivacyPolicies\SavePrivacyPolicyDraft;
use App\Models\PrivacyPolicy;
use App\Models\User;
use App\Support\Format;
use App\Support\SafeMarkdown;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * The privacy policy (administrators only), by versions. "New version"
 * makes a draft with the text in force; the draft is edited with a
 * preview, then published or deleted. A published version is never
 * changed: a new text is a new version.
 */
new #[Title('Privacy policy')] class extends Component
{
    /**
     * The draft on screen: save, publish and delete act on this one only,
     * never on a draft another administrator created meanwhile.
     */
    #[Locked]
    public ?int $draftId = null;

    /** The text of the draft being edited. */
    public string $body = '';

    public function mount(): void
    {
        $this->authorize('viewAny', PrivacyPolicy::class);

        $this->draftId = $this->draft?->id;
        $this->body = $this->draft?->body ?? '';
    }

    public function createDraft(CreatePrivacyPolicyDraft $createDraft): void
    {
        $this->authorize('create', PrivacyPolicy::class);

        $draft = $createDraft->handle($this->actor());

        $this->draftId = $draft->id;
        $this->body = $draft->body;
        $this->refresh();
        Flux::toast(variant: 'success', text: __('Draft created: edit it and publish it when it is ready.'));
    }

    public function saveDraft(SavePrivacyPolicyDraft $saveDraft): void
    {
        $this->authorize('viewAny', PrivacyPolicy::class);
        $draft = $this->draftOnScreen();
        $this->authorize('update', $draft);

        $this->body = $saveDraft->handle($draft, $this->body)->body;
        $this->refresh();
        Flux::toast(variant: 'success', text: __('Draft saved.'));
    }

    /**
     * Publishes the text on screen, saved and published together: what is
     * published is what the preview showed.
     */
    public function publish(PublishPrivacyPolicy $publish): void
    {
        $this->authorize('viewAny', PrivacyPolicy::class);
        $draft = $this->draftOnScreen();
        $this->authorize('publish', $draft);

        $published = $publish->handle($this->actor(), $draft, $this->body);

        $this->draftId = null;
        $this->body = '';
        $this->refresh();
        Flux::toast(variant: 'success', text: __('Version :version published: it is now the policy in force.', ['version' => $published->version]));
    }

    public function deleteDraft(DeletePrivacyPolicyDraft $deleteDraft): void
    {
        $this->authorize('viewAny', PrivacyPolicy::class);
        $draft = $this->draftOnScreen();
        $this->authorize('delete', $draft);

        $deleteDraft->handle($draft);

        $this->draftId = null;
        $this->body = '';
        $this->refresh();
        Flux::toast(variant: 'success', text: __('Draft deleted.'));
    }

    /**
     * @return Collection<int, PrivacyPolicy>
     */
    #[Computed]
    public function versions(): Collection
    {
        return PrivacyPolicy::query()->with('publishedBy:id,name')->orderByDesc('version')->get();
    }

    #[Computed]
    public function draft(): ?PrivacyPolicy
    {
        return PrivacyPolicy::query()->draft()->first();
    }

    #[Computed]
    public function currentId(): ?int
    {
        return $this->versions->first(fn (PrivacyPolicy $policy): bool => $policy->isPublished())?->id;
    }

    /**
     * The draft this page opened. If it was published or deleted meanwhile
     * (another administrator or another tab), nothing happens: the page says
     * so instead of acting on another version.
     *
     * @throws ValidationException on "policy"
     */
    private function draftOnScreen(): PrivacyPolicy
    {
        $draft = $this->draftId === null ? null : PrivacyPolicy::query()->find($this->draftId);

        if ($draft === null || $draft->isPublished()) {
            $this->refresh();

            throw ValidationException::withMessages([
                'policy' => __('This draft was published or deleted meanwhile: reload the page to see the current versions.'),
            ]);
        }

        return $draft;
    }

    private function refresh(): void
    {
        unset($this->versions, $this->draft, $this->currentId);
    }

    private function actor(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}; ?>

<section class="w-full max-w-5xl space-y-8">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Privacy policy') }}</flux:heading>
            <flux:subheading>{{ __('The data processing policy shown on the website. A published version cannot be edited or deleted: to change the text, create a new version.') }}</flux:subheading>
        </div>

        @if ($this->draft === null)
            <flux:button variant="primary" icon="plus" wire:click="createDraft" data-test="new-version-button">{{ __('New version') }}</flux:button>
        @endif
    </div>

    @error('policy')
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
    @enderror

    @if ($this->currentId === null)
        <flux:callout variant="warning" icon="exclamation-triangle" :heading="__('No version is published: the website does not show the policy.')" data-test="no-policy-warning" />
    @endif

    @if ($this->draft !== null)
        <div class="space-y-4 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" data-test="draft-editor">
            <div class="flex flex-wrap items-center gap-2">
                <flux:heading size="lg">{{ __('Version :version', ['version' => $this->draft->version]) }}</flux:heading>
                <flux:badge size="sm" color="amber">{{ __('Draft') }}</flux:badge>
            </div>

            <div class="grid gap-6 lg:grid-cols-2">
                <flux:textarea
                    wire:model.live.debounce.500ms="body"
                    :label="__('Text')"
                    :description="__('Markdown: # for titles, ** for bold, - for lists. Each line break is kept.')"
                    rows="20"
                    maxlength="{{ \App\Actions\PrivacyPolicies\SavePrivacyPolicyDraft::MAX_LENGTH }}"
                    data-test="draft-body"
                />

                <div class="space-y-2">
                    <flux:heading>{{ __('Preview') }}</flux:heading>
                    <div class="max-h-[32rem] overflow-y-auto rounded-lg bg-zinc-50 p-4 text-sm leading-relaxed dark:bg-zinc-800 [&_a]:underline [&_h1]:mb-3 [&_h1]:text-xl [&_h1]:font-bold [&_h2]:mt-4 [&_h2]:mb-2 [&_h2]:text-lg [&_h2]:font-bold [&_h3]:mt-3 [&_h3]:mb-1 [&_h3]:font-bold [&_ol]:list-decimal [&_ol]:ps-6 [&_p]:mb-3 [&_ul]:list-disc [&_ul]:ps-6" data-test="draft-preview">
                        {!! SafeMarkdown::toHtml($body) !!}
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap justify-end gap-2">
                <flux:button
                    variant="ghost"
                    icon="trash"
                    wire:click="deleteDraft"
                    wire:confirm="{{ __('Delete the draft of version :version?', ['version' => $this->draft->version]) }}"
                    data-test="delete-draft-button"
                >{{ __('Delete draft') }}</flux:button>
                <flux:button wire:click="saveDraft" data-test="save-draft-button">{{ __('Save draft') }}</flux:button>
                <flux:button
                    variant="primary"
                    wire:click="publish"
                    wire:confirm="{{ __('A published version cannot be edited or deleted. Publish version :version?', ['version' => $this->draft->version]) }}"
                    data-test="publish-button"
                >{{ __('Publish') }}</flux:button>
            </div>
        </div>
    @endif

    <div class="space-y-3">
        <flux:heading size="lg">{{ __('Versions') }}</flux:heading>

        <ul class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700" data-test="versions">
            @forelse ($this->versions as $policy)
                <li wire:key="policy-{{ $policy->id }}" class="flex flex-wrap items-center gap-3 px-4 py-3">
                    <flux:heading class="min-w-28">{{ __('Version :version', ['version' => $policy->version]) }}</flux:heading>

                    @if ($policy->id === $this->currentId)
                        <flux:badge size="sm" color="green">{{ __('In force') }}</flux:badge>
                    @elseif ($policy->isPublished())
                        <flux:badge size="sm" color="zinc">{{ __('Replaced') }}</flux:badge>
                    @else
                        <flux:badge size="sm" color="amber">{{ __('Draft') }}</flux:badge>
                    @endif

                    <flux:text size="sm" class="flex-1">
                        @if ($policy->isPublished())
                            {{ __('Published on :date by :name', ['date' => Format::dateTime($policy->published_at), 'name' => $policy->publishedBy?->name]) }}
                        @else
                            {{ __('Not published') }}
                        @endif
                    </flux:text>

                    @if ($policy->id === $this->currentId)
                        <flux:button size="sm" variant="ghost" icon="arrow-top-right-on-square" :href="route('site.privacy-policy')" target="_blank">{{ __('See on the website') }}</flux:button>
                    @endif
                </li>
            @empty
                <li class="px-4 py-3"><flux:text>{{ __('No versions yet.') }}</flux:text></li>
            @endforelse
        </ul>
    </div>
</section>
