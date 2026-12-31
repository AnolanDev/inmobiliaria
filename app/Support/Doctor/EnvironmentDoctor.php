<?php

namespace App\Support\Doctor;

use App\Support\SchedulerHeartbeat;
use App\Support\UploadLimit;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The checks of app:doctor (E8a), grouped in sections. With
 * $beforeActivation (`app:doctor --pre`, run by deploy/activate.sh from a
 * version not yet active) it also checks the tools the deployment needs and
 * skips what only exists after activation: the storage link, the cached
 * configuration, the triggers, the scheduler and the HTTP check.
 *
 * No text carries the domain, paths of the account, user names or secrets.
 */
final class EnvironmentDoctor
{
    /** The cron runs every minute: older than this, it is not running. */
    public const HEARTBEAT_MAX_MINUTES = 3;

    public const STALE_JOB_MINUTES = 10;

    /**
     * Memory to process the largest photo: a decoded true-color image takes
     * 4 bytes per pixel, plus a quarter for the resized copies, plus what
     * the framework itself uses. An estimate.
     */
    private const BYTES_PER_PIXEL = 4;

    private const RESIZE_MARGIN = 1.25;

    private const FRAMEWORK_BYTES = 32 * 1024 * 1024;

    public function __construct(
        private readonly PhpRuntime $php,
        private readonly Installation $installation,
        private readonly DatabaseInspector $database,
    ) {}

    /**
     * @return array<string, list<Check>> the sections, in order, by title
     */
    public function run(bool $beforeActivation = false): array
    {
        $sections = [__('PHP') => $this->phpChecks(console: true)];

        if ($beforeActivation) {
            $sections[__('Tools')] = $this->toolChecks();
        }

        $sections[__('Files')] = $this->fileChecks($beforeActivation);
        $sections[__('Application')] = $this->applicationChecks($beforeActivation);
        $sections[__('Database')] = $this->databaseChecks($beforeActivation);

        if (! $beforeActivation) {
            $sections[__('Scheduler')] = $this->schedulerChecks();
            $sections[__('HTTP')] = $this->httpChecks();
        }

        return $sections;
    }

    /**
     * Also used by the "Server" page, with the web PHP ($console false).
     *
     * @return list<Check>
     */
    public function phpChecks(bool $console): array
    {
        $checks = [];
        $version = $this->php->version();

        $checks[] = str_starts_with($version, '8.3.')
            ? Check::ok(__('PHP version'), $version)
            : Check::failed(__('PHP version'), __('PHP :version; production uses PHP 8.3.', ['version' => $version]));

        if ($console) {
            $checks[] = $this->php->sapi() === 'cli' && ! str_contains($this->php->binaryName(), 'cgi')
                ? Check::ok(__('Console PHP'))
                : Check::failed(__('Console PHP'), __('Artisan needs the console PHP (/opt/alt/php83/usr/bin/php), not :sapi.', ['sapi' => $this->php->sapi()]));
        }

        $missing = array_values(array_filter(
            $this->installation->requiredExtensions(),
            fn (string $extension): bool => ! $this->php->hasExtension($extension),
        ));

        $checks[] = $missing === []
            ? Check::ok(__('Required extensions'))
            : Check::failed(__('Required extensions'), __('Missing: :extensions.', ['extensions' => implode(', ', $missing)]));

        $checks[] = $this->php->supportsWebp()
            ? Check::ok(__('GD with WebP'))
            : Check::failed(__('GD with WebP'), __('Photos are saved as WebP: GD needs WebP support.'));

        if ($console) {
            $checks[] = $this->php->canCall('proc_open')
                ? Check::ok(__('proc_open available'))
                : Check::failed(__('proc_open available'), __('The scheduled commands run with proc_open: it is disabled.'));

            $checks[] = $this->php->canCall('symlink')
                ? Check::ok(__('symlink available'))
                : Check::failed(__('symlink available'), __('storage:link and the deployment need symlink: it is disabled.'));
        }

        $checks[] = $this->memoryCheck();

        foreach ($this->uploadChecks() as $check) {
            $checks[] = $check;
        }

        return $checks;
    }

    /**
     * The memory needed to process a photo of the configured maximum.
     */
    public static function photoMemoryBytes(): int
    {
        $pixels = config()->integer('media.photos.max_megapixels') * 1_000_000;

        return (int) ceil($pixels * self::BYTES_PER_PIXEL * self::RESIZE_MARGIN) + self::FRAMEWORK_BYTES;
    }

    /**
     * php.ini shorthand ("256M", "1G", "512K", "-1") in bytes; null when unlimited.
     */
    public static function iniBytes(string $value): ?int
    {
        $value = trim($value);

        if ($value === '' || $value === '-1' || preg_match('/^(\d+)\s*([KMG]?)$/i', $value, $matches) !== 1) {
            return null;
        }

        return (int) $matches[1] * match (strtoupper($matches[2])) {
            'G' => 1024 ** 3,
            'M' => 1024 ** 2,
            'K' => 1024,
            default => 1,
        };
    }

    private function memoryCheck(): Check
    {
        $limit = self::iniBytes($this->php->ini('memory_limit'));
        $needed = self::photoMemoryBytes();
        $megapixels = config()->integer('media.photos.max_megapixels');

        if ($limit === null || $limit >= $needed) {
            return Check::ok(__('Memory for photos'), __('memory_limit :limit', ['limit' => $this->php->ini('memory_limit')]));
        }

        return Check::warning(__('Memory for photos'), __('A :megapixels-megapixel photo needs about :needed MB and memory_limit is :limit: raise memory_limit or lower MEDIA_PHOTO_MAX_MEGAPIXELS.', [
            'megapixels' => $megapixels,
            'needed' => (int) ceil($needed / 1024 / 1024),
            'limit' => $this->php->ini('memory_limit'),
        ]));
    }

    /**
     * @return list<Check>
     */
    private function uploadChecks(): array
    {
        $limit = new UploadLimit($this->php->ini('upload_max_filesize'), $this->php->ini('post_max_size'));
        $checks = [];

        foreach ([__('Photo upload limit') => 'media.photos.max_kilobytes', __('Video upload limit') => 'media.video.max_kilobytes'] as $label => $key) {
            $configured = config()->integer($key);
            $effective = $limit->kilobytes($configured);

            $checks[] = $effective >= $configured
                ? Check::ok($label, UploadLimit::label($configured))
                : Check::warning($label, __('The server takes :effective and the site allows :configured: raise upload_max_filesize and post_max_size.', [
                    'effective' => UploadLimit::label($effective),
                    'configured' => UploadLimit::label($configured),
                ]));
        }

        return $checks;
    }

    /**
     * @return list<Check>
     */
    private function toolChecks(): array
    {
        $checks = [];

        foreach (['mysqldump' => __('The deployment copies the database with it before migrating.'), 'tar' => __('The deployment unpacks the release with it.')] as $tool => $why) {
            $checks[] = $this->php->hasExecutable($tool)
                ? Check::ok(__(':tool available', ['tool' => $tool]))
                : Check::failed(__(':tool available', ['tool' => $tool]), $why);
        }

        return $checks;
    }

    /**
     * @return list<Check>
     */
    private function fileChecks(bool $beforeActivation): array
    {
        $checks = [];
        $folders = ['storage/app', 'storage/framework', 'storage/logs', 'bootstrap/cache'];
        $notWritable = array_values(array_filter($folders, fn (string $folder): bool => ! is_writable(
            str_starts_with($folder, 'storage/') ? $this->installation->storagePath(substr($folder, 8)) : $this->installation->path($folder),
        )));

        $checks[] = $notWritable === []
            ? Check::ok(__('Writable folders'))
            : Check::failed(__('Writable folders'), __('Not writable: :folders.', ['folders' => implode(', ', $notWritable)]));

        if (! $beforeActivation) {
            $link = $this->installation->publicPath('storage');
            $target = realpath($this->installation->storagePath('app/public'));

            $checks[] = is_link($link) && $target !== false && realpath($link) === $target
                ? Check::ok(__('Media link'))
                : Check::failed(__('Media link'), __('public/storage does not lead to the media folder: run php artisan storage:link.'));
        }

        $checks[] = is_file($this->installation->publicPath('build/manifest.json')) && is_file($this->installation->publicPath('build/.htaccess'))
            ? Check::ok(__('Compiled assets'))
            : Check::failed(__('Compiled assets'), __('public/build needs manifest.json and .htaccess: the release package is incomplete.'));

        $checks[] = ! file_exists($this->installation->publicPath('hot'))
            ? Check::ok(__('No development server'))
            : Check::failed(__('No development server'), __('public/hot exists: pages would load their styles from a development server. Delete it.'));

        $checks[] = ! file_exists($this->installation->publicPath('robots.txt'))
            ? Check::ok(__('No robots.txt file'))
            : Check::failed(__('No robots.txt file'), __('public/robots.txt exists: the web server would serve it instead of the application. Delete it.'));

        $environmentFile = $this->installation->environmentFile;

        if (is_file($environmentFile)) {
            $checks[] = (fileperms($environmentFile) & 0o044) === 0
                ? Check::ok(__('.env permissions'))
                : Check::failed(__('.env permissions'), __('Other users can read .env: chmod 600.'));
        } else {
            $checks[] = Check::failed(__('.env permissions'), __('There is no .env file.'));
        }

        $release = $this->installation->release();
        $checks[] = Check::info(__('Version'), $release ?? __('No RELEASE file (not installed from a release package).'));

        return $checks;
    }

    /**
     * @return list<Check>
     */
    private function applicationChecks(bool $beforeActivation): array
    {
        $checks = [];
        $environment = (string) config('app.env');

        $checks[] = in_array($environment, ['staging', 'production'], true)
            ? Check::ok(__('Environment'), $environment)
            : Check::failed(__('Environment'), __('APP_ENV is :environment: it must be staging or production.', ['environment' => $environment]));

        $checks[] = config('app.debug') === false
            ? Check::ok(__('Debug mode off'))
            : Check::failed(__('Debug mode off'), __('APP_DEBUG must be false: errors would show the code and the configuration.'));

        $checks[] = filled(config('app.key'))
            ? Check::ok(__('Application key'))
            : Check::failed(__('Application key'), __('APP_KEY is empty.'));

        $checks[] = self::isPublicUrl((string) config('app.url'))
            ? Check::ok(__('Site address'))
            : Check::failed(__('Site address'), __('APP_URL must be the real address of the site, with https (no localhost, IP or example value): the sitemap and the links shared come from it.'));

        $mailer = (string) config('mail.default');
        $checks[] = ! in_array($mailer, ['log', 'array'], true)
            ? Check::ok(__('Outgoing mail'))
            : Check::failed(__('Outgoing mail'), __('MAIL_MAILER is :mailer: no e-mail would leave the server.', ['mailer' => $mailer]));

        $from = strtolower((string) config('mail.from.address'));
        $checks[] = filter_var($from, FILTER_VALIDATE_EMAIL) !== false && ! str_contains($from, 'example.')
            ? Check::ok(__('Sender address'))
            : Check::failed(__('Sender address'), __('MAIL_FROM_ADDRESS must be the account created for the site.'));

        $checks[] = $this->logsInfo()
            ? Check::ok(__('Log level'))
            : Check::failed(__('Log level'), __('LOG_LEVEL must be info or debug: deleting a visit request on request of its owner is logged at info.'));

        $checks[] = config('session.secure') === true
            ? Check::ok(__('Secure session cookie'))
            : Check::failed(__('Secure session cookie'), __('SESSION_SECURE_COOKIE must be true.'));

        $checks[] = ! $this->database->ownerPasswordConfigured()
            ? Check::ok(__('Owner password out of .env'))
            : Check::failed(__('Owner password out of .env'), __('Remove DB_OWNER_PASSWORD (and DB_OWNER_URL) from .env: the deployment asks for the password while migrating, and the cached configuration would keep it.'));

        $drivers = ['SESSION_DRIVER' => config('session.driver'), 'CACHE_STORE' => config('cache.default'), 'QUEUE_CONNECTION' => config('queue.default')];
        $notDatabase = array_keys(array_filter($drivers, fn (mixed $driver): bool => $driver !== 'database'));

        $checks[] = $notDatabase === []
            ? Check::ok(__('Sessions, cache and queue in the database'))
            : Check::warning(__('Sessions, cache and queue in the database'), __('Not in the database: :variables (files count against the hosting file limit).', ['variables' => implode(', ', $notDatabase)]));

        if (! $beforeActivation) {
            $cachedConfiguration = $this->installation->path('bootstrap/cache/config.php');

            $checks[] = match (true) {
                ! is_file($cachedConfiguration) => Check::warning(__('Cached configuration'), __('Run (umask 077 && php artisan optimize): the cached configuration holds the passwords of .env.')),
                (fileperms($cachedConfiguration) & 0o044) !== 0 => Check::failed(__('Cached configuration'), __('Other users can read it, and it holds the passwords of .env: chmod 600 bootstrap/cache/config.php.')),
                default => Check::ok(__('Cached configuration')),
            };
        }

        return $checks;
    }

    /**
     * An https address with a real host name: no localhost, IP address or
     * example value.
     */
    public static function isPublicUrl(string $url): bool
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $scheme === 'https'
            && str_contains($host, '.')
            && filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) === false
            && ! str_ends_with($host, '.localhost')
            && ! str_contains($host, 'example.');
    }

    /**
     * Whether a channel of the default log records info messages.
     */
    private function logsInfo(): bool
    {
        $default = (string) config('logging.default');
        $channels = config("logging.channels.{$default}.driver") === 'stack'
            ? (array) config("logging.channels.{$default}.channels", [])
            : [$default];

        foreach ($channels as $channel) {
            if (in_array(strtolower((string) config("logging.channels.{$channel}.level", 'debug')), ['debug', 'info'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<Check>
     */
    private function databaseChecks(bool $beforeActivation): array
    {
        $error = $this->database->connectionError();

        if ($error !== null) {
            return [Check::failed(__('Connection'), __('The application cannot connect (error :code). Check DB_* in .env.', ['code' => $error]))];
        }

        try {
            return [Check::ok(__('Connection')), ...$this->databaseSettingsChecks($beforeActivation)];
        } catch (Throwable $exception) {
            // Only to the application's log: a query error names the database and the user.
            report($exception);

            return [Check::ok(__('Connection')), Check::unknown(__('Database settings'), __('A query of the checks failed: the details are in the application log.'))];
        }
    }

    /**
     * @return list<Check>
     */
    private function databaseSettingsChecks(bool $beforeActivation): array
    {
        $checks = [];

        $checks[] = $this->database->sessionTimeZone() === '+00:00'
            ? Check::ok(__('Session in UTC'))
            : Check::failed(__('Session in UTC'), __('The session time zone is not +00:00.'));

        $checks[] = str_contains($this->database->sessionSqlMode(), 'STRICT_TRANS_TABLES')
            ? Check::ok(__('Strict mode'))
            : Check::failed(__('Strict mode'), __('The session has no STRICT_TRANS_TABLES: never remove strict from config/database.php.'));

        $checks[] = $this->database->connectionCharset() === 'utf8mb4' && $this->database->connectionCollation() === 'utf8mb4_unicode_ci'
            ? Check::ok(__('Connection in utf8mb4'))
            : Check::failed(__('Connection in utf8mb4'), __('The connection is not utf8mb4_unicode_ci: never set DB_CHARSET or DB_COLLATION in .env.'));

        $checks[] = $this->database->databaseCollation() === 'utf8mb4_unicode_ci'
            ? Check::ok(__('Database in utf8mb4'))
            : Check::failed(__('Database in utf8mb4'), __('The database is in :collation: run ALTER DATABASE … CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci as its owner (docs/database-users.md).', ['collation' => $this->database->databaseCollation()]));

        $pending = $this->database->pendingMigrations();

        if ($beforeActivation) {
            $checks[] = Check::info(__('Pending migrations'), (string) $pending);
        } else {
            $checks[] = $pending === 0
                ? Check::ok(__('Migrations up to date'))
                : Check::failed(__('Migrations up to date'), __(':count pending: the pages that read a new table fail until they run.', ['count' => $pending]));

            $missing = array_values(array_diff(DatabaseInspector::expectedTriggers(), $this->database->triggers()));
            $checks[] = $missing === []
                ? Check::ok(__('History triggers'))
                : Check::failed(__('History triggers'), __('Missing: :triggers.', ['triggers' => implode(', ', $missing)]));
        }

        $extra = $this->database->extraPrivileges();
        $checks[] = $extra === []
            ? Check::ok(__('Application user privileges'))
            : Check::failed(__('Application user privileges'), __('The application user must have only SELECT, INSERT, UPDATE and DELETE; it also has: :privileges.', ['privileges' => implode(', ', $extra)]));

        return $checks;
    }

    /**
     * @return list<Check>
     */
    private function schedulerChecks(): array
    {
        try {
            $last = SchedulerHeartbeat::last();
            $failed = $this->database->failedJobs();
            $stale = $this->database->staleJobs(self::STALE_JOB_MINUTES);
        } catch (Throwable) {
            return [Check::unknown(__('Scheduler'), __('The database cannot be read.'))];
        }

        $checks = [];

        if ($last === null) {
            $checks[] = Check::failed(__('Cron'), __('The scheduler has never run: is the cron line missing?'));
        } elseif ($last->lt(now()->subMinutes(self::HEARTBEAT_MAX_MINUTES))) {
            $checks[] = Check::failed(__('Cron'), __('The scheduler last ran :minutes minutes ago: is the cron line missing?', ['minutes' => (int) $last->diffInMinutes(now())]));
        } else {
            $checks[] = Check::ok(__('Cron'), __('Last run :seconds seconds ago.', ['seconds' => (int) $last->diffInSeconds(now())]));
        }

        $checks[] = $failed === 0
            ? Check::ok(__('Failed jobs'))
            : Check::warning(__('Failed jobs'), __(':count failed e-mails or jobs: see the log.', ['count' => $failed]));

        $checks[] = $stale === 0
            ? Check::ok(__('Queue'))
            : Check::warning(__('Queue'), __(':count jobs waiting for more than :minutes minutes.', ['count' => $stale, 'minutes' => self::STALE_JOB_MINUTES]));

        return $checks;
    }

    /**
     * The server asks its own address: staging must answer 401 without
     * credentials (the password protection); production, 200 without noindex
     * and never from LiteSpeed's page cache.
     *
     * @return list<Check>
     */
    private function httpChecks(): array
    {
        $environment = (string) config('app.env');
        $label = __('Site response');

        if (! in_array($environment, ['staging', 'production'], true)) {
            return [Check::unknown($label, __('Checked only in staging and production.'))];
        }

        $url = rtrim((string) config('app.url'), '/').'/up';

        try {
            $first = Http::timeout(10)->withoutRedirecting()->get($url);
            $second = $environment === 'production' ? Http::timeout(10)->withoutRedirecting()->get($url) : null;
        } catch (ConnectionException) {
            return [Check::unknown($label, __('The server cannot reach its own address (or its certificate is not valid yet).'))];
        }

        if ($environment === 'staging') {
            return [$first->status() === 401
                ? Check::ok($label, __('401 without credentials: the subdomain is protected.'))
                : Check::failed($label, __('It answers :status without credentials: the password protection is missing.', ['status' => $first->status()]))];
        }

        if ($first->status() !== 200) {
            return [Check::failed($label, __('It answers :status instead of 200.', ['status' => $first->status()]))];
        }

        if (str_contains(strtolower($first->header('X-Robots-Tag')), 'noindex')) {
            return [Check::failed($label, __('Production answers with noindex: search engines would drop the site.'))];
        }

        if ($second !== null && str_starts_with(strtolower($second->header('X-LiteSpeed-Cache')), 'hit')) {
            return [Check::failed($label, __('LiteSpeed served a cached copy: lscache must not keep pages.'))];
        }

        return [Check::ok($label, __('200, indexable and never from the page cache.'))];
    }
}
