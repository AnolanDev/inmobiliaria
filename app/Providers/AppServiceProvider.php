<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\User;
use App\Support\Doctor\Installation;
use App\Support\UploadLimit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(UploadLimit::class, fn (): UploadLimit => UploadLimit::fromServer());
        $this->app->bind(Installation::class, fn (): Installation => Installation::current());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureUploads();
        $this->configureGates();
    }

    /**
     * Abilities without a model. The "Server" page (/panel/servidor) shows how
     * the web PHP is configured: administrators only.
     */
    protected function configureGates(): void
    {
        Gate::define('viewServerStatus', fn (User $user): bool => $user->role === Role::Admin);
    }

    /**
     * Livewire's temporary uploads follow config/media.php instead of its own
     * 12 MB and 5 minutes: the largest file it takes is the larger of the
     * photo and video limits, both capped by what PHP really accepts.
     */
    protected function configureUploads(): void
    {
        $limit = $this->app->make(UploadLimit::class);
        $largest = max(
            $limit->kilobytes(config()->integer('media.photos.max_kilobytes')),
            $limit->kilobytes(config()->integer('media.video.max_kilobytes')),
        );

        config([
            'livewire.temporary_file_upload.rules' => ['required', 'file', 'max:'.$largest],
            'livewire.temporary_file_upload.max_upload_time' => config()->integer('media.video.max_upload_minutes'),
        ]);
    }

    /**
     * Configure default behaviors for production-ready applications.
     *
     * Staging counts as production here: it holds real data from the import
     * on (E8b) and becomes production at the domain cutover (E8c).
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->environment('production', 'staging'),
        );

        Password::defaults(fn (): ?Password => app()->environment('production', 'staging')
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
