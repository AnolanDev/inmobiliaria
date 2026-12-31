<?php

use App\Enums\CheckStatus;
use App\Support\Doctor\Check;
use App\Support\Doctor\EnvironmentDoctor;
use App\Support\Doctor\Installation;
use App\Support\Doctor\PhpRuntime;
use App\Support\UploadLimit;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * The "Server" page (administrators only, read only): how the web PHP is
 * configured, which may differ from the console PHP that app:doctor sees,
 * and whether opcache is on (only visible from the web). Never paths of the
 * account, values of .env nor phpinfo(); only versions, limits and counters.
 */
new #[Title('Server')] class extends Component
{
    /**
     * Every request, not only the first: the page has no actions, but a
     * Livewire request must never outlive a role change.
     */
    public function boot(): void
    {
        $this->authorize('viewServerStatus');
    }

    /**
     * @return list<Check>
     */
    #[Computed]
    public function checks(): array
    {
        return app(EnvironmentDoctor::class)->phpChecks(console: false);
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function facts(): array
    {
        $php = app(PhpRuntime::class);
        $limit = new UploadLimit($php->ini('upload_max_filesize'), $php->ini('post_max_size'));

        return [
            __('PHP version') => $php->version(),
            __('Server API') => $php->sapi(),
            'memory_limit' => $php->ini('memory_limit'),
            'max_execution_time' => $php->ini('max_execution_time'),
            'upload_max_filesize' => $php->ini('upload_max_filesize'),
            'post_max_size' => $php->ini('post_max_size'),
            __('Largest photo accepted') => UploadLimit::label($limit->kilobytes(config()->integer('media.photos.max_kilobytes'))),
            __('Largest video accepted') => UploadLimit::label($limit->kilobytes(config()->integer('media.video.max_kilobytes'))),
            __('Request over HTTPS') => request()->isSecure() ? __('Yes') : __('No'),
            __('Version') => app(Installation::class)->release() ?? __('No RELEASE file'),
        ];
    }

    /**
     * @return array{enabled: bool, hit_rate: float, used_memory: int, free_memory: int, cached_scripts: int}|null
     */
    #[Computed]
    public function opcache(): ?array
    {
        return app(PhpRuntime::class)->opcache();
    }

    #[Computed]
    public function opcacheLoaded(): bool
    {
        return app(PhpRuntime::class)->opcacheLoaded();
    }

    public function badgeColor(CheckStatus $status): string
    {
        return match ($status) {
            CheckStatus::Ok => 'green',
            CheckStatus::Warning, CheckStatus::Unknown => 'amber',
            CheckStatus::Failed => 'red',
            CheckStatus::Info => 'zinc',
        };
    }

    public function megabytes(int $bytes): string
    {
        return number_format($bytes / 1024 / 1024, 1, ',', '.').' MB';
    }
}; ?>

<section class="w-full max-w-3xl space-y-8">
    <div>
        <flux:heading size="xl" level="1">{{ __('Server') }}</flux:heading>
        <flux:subheading>{{ __('How the PHP of the website is configured. The console PHP may differ: check it with php artisan app:doctor.') }}</flux:subheading>
    </div>

    <div class="space-y-3" data-test="server-checks">
        <flux:heading size="lg" level="2">{{ __('Checks') }}</flux:heading>

        <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
            @foreach ($this->checks as $check)
                <li class="flex flex-wrap items-start gap-x-3 gap-y-1 py-2">
                    <flux:badge size="sm" :color="$this->badgeColor($check->status)">{{ $check->status->label() }}</flux:badge>
                    <div class="min-w-0 flex-1">
                        <flux:text variant="strong" class="font-medium">{{ $check->label }}</flux:text>
                        @if ($check->detail !== null)
                            <flux:text>{{ $check->detail }}</flux:text>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </div>

    <div class="space-y-3" data-test="server-facts">
        <flux:heading size="lg" level="2">{{ __('PHP of the website') }}</flux:heading>

        <dl class="divide-y divide-zinc-200 dark:divide-zinc-700">
            @foreach ($this->facts as $name => $value)
                <div class="flex flex-wrap justify-between gap-x-4 py-2">
                    <dt><flux:text>{{ $name }}</flux:text></dt>
                    <dd><flux:text variant="strong" class="font-medium">{{ $value }}</flux:text></dd>
                </div>
            @endforeach
        </dl>
    </div>

    <div class="space-y-3" data-test="server-opcache">
        <flux:heading size="lg" level="2">{{ __('Opcache') }}</flux:heading>

        @if (! $this->opcacheLoaded || ($this->opcache !== null && ! $this->opcache['enabled']))
            <flux:text>{{ __('Off. It is turned on in the hosting for the whole account (see the deployment guide).') }}</flux:text>
        @elseif ($this->opcache === null)
            {{-- Loaded, but its counters are closed: never shown as off. --}}
            <flux:text>{{ __('Not checkable: opcache is loaded but its status cannot be read (opcache.restrict_api).') }}</flux:text>
        @else
            <dl class="divide-y divide-zinc-200 dark:divide-zinc-700">
                <div class="flex justify-between gap-x-4 py-2">
                    <dt><flux:text>{{ __('Hit rate') }}</flux:text></dt>
                    <dd><flux:text variant="strong" class="font-medium">{{ number_format($this->opcache['hit_rate'], 1, ',', '.') }} %</flux:text></dd>
                </div>
                <div class="flex justify-between gap-x-4 py-2">
                    <dt><flux:text>{{ __('Memory used') }}</flux:text></dt>
                    <dd><flux:text variant="strong" class="font-medium">{{ $this->megabytes($this->opcache['used_memory']) }}</flux:text></dd>
                </div>
                <div class="flex justify-between gap-x-4 py-2">
                    <dt><flux:text>{{ __('Memory free') }}</flux:text></dt>
                    <dd><flux:text variant="strong" class="font-medium">{{ $this->megabytes($this->opcache['free_memory']) }}</flux:text></dd>
                </div>
                <div class="flex justify-between gap-x-4 py-2">
                    <dt><flux:text>{{ __('Cached scripts') }}</flux:text></dt>
                    <dd><flux:text variant="strong" class="font-medium">{{ number_format($this->opcache['cached_scripts'], 0, ',', '.') }}</flux:text></dd>
                </div>
            </dl>
        @endif
    </div>
</section>
