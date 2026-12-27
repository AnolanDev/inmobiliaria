<?php

use App\Enums\CheckStatus;
use App\Support\Doctor\Check;
use App\Support\Doctor\DatabaseInspector;
use App\Support\Doctor\EnvironmentDoctor;
use App\Support\Doctor\Installation;
use App\Support\Doctor\PhpRuntime;
use App\Support\SchedulerHeartbeat;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Doubles\FakeDatabaseInspector;
use Tests\Doubles\FakePhpRuntime;

/*
 * app:doctor (E8a): every check against a healthy production installation
 * with one thing broken at a time, and an output that can be pasted in a
 * chat (no domain, paths, user names or secrets).
 */

/**
 * A complete installation in a temporary folder: storage linked, compiled
 * assets, .env readable only by its owner and one production package that
 * requires intl (a development package's requirement does not count).
 */
function doctorInstallation(): string
{
    $root = sys_get_temp_dir().'/doctor-'.Str::lower(Str::random(12));

    foreach (['storage/app/public', 'storage/framework', 'storage/logs', 'bootstrap/cache', 'public/build', 'vendor/composer'] as $folder) {
        File::makeDirectory("{$root}/{$folder}", 0755, true);
    }

    file_put_contents("{$root}/public/build/manifest.json", '{}');
    file_put_contents("{$root}/public/build/.htaccess", "# built\n");
    symlink("{$root}/storage/app/public", "{$root}/public/storage");
    file_put_contents("{$root}/.env", "APP_ENV=production\n");
    chmod("{$root}/.env", 0600);
    file_put_contents("{$root}/vendor/composer/installed.json", (string) json_encode([
        'packages' => [
            ['name' => 'invented/needs-intl', 'require' => ['php' => '^8.3', 'ext-intl' => '*']],
            ['name' => 'invented/dev-tool', 'require' => ['ext-xdebug' => '*']],
        ],
        'dev' => true,
        'dev-package-names' => ['invented/dev-tool'],
    ]));

    return $root;
}

/**
 * @return list<Check>
 */
function doctorChecks(bool $beforeActivation = false): array
{
    return array_merge(...array_values(app(EnvironmentDoctor::class)->run($beforeActivation)));
}

function doctorCheck(string $label, bool $beforeActivation = false): ?Check
{
    return collect(doctorChecks($beforeActivation))->first(fn (Check $check): bool => $check->label === $label);
}

beforeEach(function () {
    $this->php = new FakePhpRuntime;
    $this->database = new FakeDatabaseInspector;
    $this->root = doctorInstallation();
    $root = $this->root;

    app()->instance(PhpRuntime::class, $this->php);
    app()->instance(DatabaseInspector::class, $this->database);
    app()->bind(Installation::class, fn (): Installation => new Installation($root, "{$root}/public", "{$root}/storage", "{$root}/.env"));

    config([
        'app.env' => 'production',
        'app.debug' => false,
        'app.url' => 'https://lotes-de-prueba.test',
        'mail.default' => 'smtp',
        'mail.from.address' => 'avisos@lotes-de-prueba.test',
        'logging.default' => 'stack',
        'logging.channels.stack.driver' => 'stack',
        'logging.channels.stack.channels' => ['daily'],
        'logging.channels.daily.level' => 'info',
        'session.secure' => true,
        'session.driver' => 'database',
        'cache.default' => 'database',
        'queue.default' => 'database',
    ]);

    // What the site answers to the doctor's own request; null: no connection.
    $this->site = ['status' => 200, 'headers' => []];
    Http::fake(fn () => $this->site === null ? Http::failedConnection() : Http::response('OK', $this->site['status'], $this->site['headers']));
    SchedulerHeartbeat::beat();
});

afterEach(function () {
    chmod("{$this->root}/storage/logs", 0755);
    File::deleteDirectory($this->root);
});

it('passes a healthy production installation', function () {
    $problems = collect(doctorChecks())
        ->reject(fn (Check $check): bool => in_array($check->status, [CheckStatus::Ok, CheckStatus::Info], true))
        ->map(fn (Check $check): string => $check->label)
        ->values()
        ->all();

    // Tests never cache the configuration.
    expect($problems)->toBe([__('Cached configuration')]);
});

it('accepts a cached configuration only its owner can read', function () {
    file_put_contents("{$this->root}/bootstrap/cache/config.php", '<?php return [];');
    chmod("{$this->root}/bootstrap/cache/config.php", 0600);

    expect(doctorCheck(__('Cached configuration'))?->status)->toBe(CheckStatus::Ok);
});

it('fails each check on its own', function (Closure $break, string $label, CheckStatus $status, ?string $detail = null) {
    $break->call($this);

    $check = doctorCheck(__($label));

    expect($check?->status)->toBe($status);

    if ($detail !== null) {
        expect($check?->detail)->toContain($detail);
    }
})->with([
    // PHP
    'another PHP version' => [function () {
        $this->php->version = '8.2.29';
    }, 'PHP version', CheckStatus::Failed, '8.2.29'],
    'the web PHP in the console' => [function () {
        $this->php->sapi = 'cgi-fcgi';
    }, 'Console PHP', CheckStatus::Failed],
    'php-cgi' => [function () {
        $this->php->binaryName = 'php-cgi';
    }, 'Console PHP', CheckStatus::Failed],
    'a base extension missing' => [function () {
        $this->php->missingExtensions = ['exif'];
    }, 'Required extensions', CheckStatus::Failed, 'exif'],
    'an extension a production package requires' => [function () {
        $this->php->missingExtensions = ['intl'];
    }, 'Required extensions', CheckStatus::Failed, 'intl'],
    'GD without WebP' => [function () {
        $this->php->webp = false;
    }, 'GD with WebP', CheckStatus::Failed],
    'proc_open disabled' => [function () {
        $this->php->disabledFunctions = ['proc_open'];
    }, 'proc_open available', CheckStatus::Failed],
    'symlink disabled' => [function () {
        $this->php->disabledFunctions = ['symlink'];
    }, 'symlink available', CheckStatus::Failed],
    'too little memory for the largest photo' => [function () {
        $this->php->ini['memory_limit'] = '128M';
    }, 'Memory for photos', CheckStatus::Warning, '128M'],
    'uploads smaller than the photo limit' => [function () {
        $this->php->ini['upload_max_filesize'] = '8M';
    }, 'Photo upload limit', CheckStatus::Warning, '8 MB'],
    'uploads smaller than the video limit' => [function () {
        $this->php->ini['post_max_size'] = '32M';
    }, 'Video upload limit', CheckStatus::Warning],
    // Files
    'a folder without write permission' => [function () {
        chmod("{$this->root}/storage/logs", 0555);
    }, 'Writable folders', CheckStatus::Failed, 'storage/logs'],
    'no storage link' => [function () {
        unlink("{$this->root}/public/storage");
    }, 'Media link', CheckStatus::Failed],
    'no manifest' => [function () {
        unlink("{$this->root}/public/build/manifest.json");
    }, 'Compiled assets', CheckStatus::Failed],
    'no .htaccess in the build' => [function () {
        unlink("{$this->root}/public/build/.htaccess");
    }, 'Compiled assets', CheckStatus::Failed],
    'a development server file' => [function () {
        file_put_contents("{$this->root}/public/hot", 'http://localhost:5173');
    }, 'No development server', CheckStatus::Failed],
    'a robots.txt file' => [function () {
        file_put_contents("{$this->root}/public/robots.txt", "User-agent: *\n");
    }, 'No robots.txt file', CheckStatus::Failed],
    'a .env others can read' => [function () {
        chmod("{$this->root}/.env", 0644);
    }, '.env permissions', CheckStatus::Failed],
    'no .env' => [function () {
        unlink("{$this->root}/.env");
    }, '.env permissions', CheckStatus::Failed],
    // Application
    'a local environment' => [function () {
        config(['app.env' => 'local']);
    }, 'Environment', CheckStatus::Failed, 'local'],
    'debug on' => [function () {
        config(['app.debug' => true]);
    }, 'Debug mode off', CheckStatus::Failed],
    'no application key' => [function () {
        config(['app.key' => '']);
    }, 'Application key', CheckStatus::Failed],
    'an address without https' => [function () {
        config(['app.url' => 'http://lotes-de-prueba.test']);
    }, 'Site address', CheckStatus::Failed],
    'localhost' => [function () {
        config(['app.url' => 'https://localhost:8000']);
    }, 'Site address', CheckStatus::Failed],
    'an IP address' => [function () {
        config(['app.url' => 'https://192.0.2.10']);
    }, 'Site address', CheckStatus::Failed],
    'the example value' => [function () {
        config(['app.url' => 'https://www.example.com']);
    }, 'Site address', CheckStatus::Failed],
    'mail kept in memory' => [function () {
        config(['mail.default' => 'array']);
    }, 'Outgoing mail', CheckStatus::Failed, 'array'],
    'mail to the log' => [function () {
        config(['mail.default' => 'log']);
    }, 'Outgoing mail', CheckStatus::Failed, 'log'],
    'the example sender' => [function () {
        config(['mail.from.address' => 'hello@example.com']);
    }, 'Sender address', CheckStatus::Failed],
    'a log that drops info' => [function () {
        config(['logging.channels.daily.level' => 'warning']);
    }, 'Log level', CheckStatus::Failed],
    'a session cookie over http' => [function () {
        config(['session.secure' => false]);
    }, 'Secure session cookie', CheckStatus::Failed],
    'the owner password in .env' => [function () {
        $this->database->ownerPasswordConfigured = true;
    }, 'Owner password out of .env', CheckStatus::Failed, 'DB_OWNER_PASSWORD'],
    'a cached configuration others can read' => [function () {
        file_put_contents("{$this->root}/bootstrap/cache/config.php", '<?php return [];');
        chmod("{$this->root}/bootstrap/cache/config.php", 0644);
    }, 'Cached configuration', CheckStatus::Failed, 'chmod 600'],
    'sessions in files' => [function () {
        config(['session.driver' => 'file']);
    }, 'Sessions, cache and queue in the database', CheckStatus::Warning, 'SESSION_DRIVER'],
    // Database
    'another time zone' => [function () {
        $this->database->timeZone = 'SYSTEM';
    }, 'Session in UTC', CheckStatus::Failed],
    'no strict mode' => [function () {
        $this->database->sqlMode = 'NO_ENGINE_SUBSTITUTION';
    }, 'Strict mode', CheckStatus::Failed],
    'a latin1 connection' => [function () {
        $this->database->charset = 'latin1';
    }, 'Connection in utf8mb4', CheckStatus::Failed],
    'a connection collation other than unicode' => [function () {
        $this->database->collation = 'utf8mb4_general_ci';
    }, 'Connection in utf8mb4', CheckStatus::Failed],
    'a database born in latin1' => [function () {
        $this->database->databaseCollation = 'latin1_swedish_ci';
    }, 'Database in utf8mb4', CheckStatus::Failed, 'latin1_swedish_ci'],
    'pending migrations' => [function () {
        $this->database->pending = 2;
    }, 'Migrations up to date', CheckStatus::Failed, '2'],
    'a missing trigger' => [function () {
        $this->database->triggers = array_values(array_diff(DatabaseInspector::expectedTriggers(), ['unit_events_no_delete']));
    }, 'History triggers', CheckStatus::Failed, 'unit_events_no_delete'],
    'an application user that can alter tables' => [function () {
        $this->database->extraPrivileges = ['ALTER', 'DROP'];
    }, 'Application user privileges', CheckStatus::Failed, 'ALTER, DROP'],
    // Scheduler
    'a scheduler that never ran' => [function () {
        cache()->forget(SchedulerHeartbeat::CACHE_KEY);
    }, 'Cron', CheckStatus::Failed],
    'a scheduler that stopped' => [function () {
        $this->travel(5)->minutes();
    }, 'Cron', CheckStatus::Failed, '5'],
    'failed jobs' => [function () {
        $this->database->failedJobs = 3;
    }, 'Failed jobs', CheckStatus::Warning, '3'],
    'a stuck queue' => [function () {
        $this->database->staleJobs = 4;
    }, 'Queue', CheckStatus::Warning, '4'],
]);

it('reports only the connection when the database cannot be reached, without its message', function () {
    $this->database->connectionError = '1045';

    $database = app(EnvironmentDoctor::class)->run()[__('Database')];

    expect($database)->toHaveCount(1)
        ->and($database[0]->status)->toBe(CheckStatus::Failed)
        ->and($database[0]->detail)->toContain('1045');
});

it('never shows the message of a failed query: it names the database and the user', function () {
    Exceptions::fake();
    $this->database->queriesFail = true;

    $sections = app(EnvironmentDoctor::class)->run();
    // The details go to the application's log only.
    Exceptions::assertReported(QueryException::class);
    $checks = [...$sections[__('Database')], ...$sections[__('Scheduler')]];

    expect(collect($checks)->map(fn (Check $check): ?CheckStatus => $check->status)->all())
        ->toBe([CheckStatus::Ok, CheckStatus::Unknown, CheckStatus::Unknown])
        ->and(collect($checks)->map(fn (Check $check): string => $check->label.' '.$check->detail)->implode("\n"))
        ->not->toContain('invented_user')
        ->not->toContain('invented_account_db');
});

it('shows the version of the release package', function () {
    expect(doctorCheck(__('Version'))?->detail)->toBe(__('No RELEASE file (not installed from a release package).'));

    file_put_contents("{$this->root}/RELEASE", "version=v1.0.0-rc.1\ncommit=0123abc\n");

    expect(doctorCheck(__('Version'))?->status)->toBe(CheckStatus::Info)
        ->and(doctorCheck(__('Version'))?->detail)->toBe('v1.0.0-rc.1');
});

it('ignores the extensions only development packages require', function () {
    $this->php->missingExtensions = ['xdebug'];

    expect(doctorCheck(__('Required extensions'))?->status)->toBe(CheckStatus::Ok);
});

describe('the site response', function () {
    it('expects 401 without credentials on staging', function (int $status, CheckStatus $expected) {
        config(['app.env' => 'staging']);
        $this->site = ['status' => $status, 'headers' => []];

        expect(doctorCheck(__('Site response'))?->status)->toBe($expected);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://lotes-de-prueba.test/up');
    })->with([
        'protected' => [401, CheckStatus::Ok],
        'open' => [200, CheckStatus::Failed],
    ]);

    it('expects production to answer 200, indexable and never from the page cache', function (array $headers, int $status, CheckStatus $expected) {
        $this->site = ['status' => $status, 'headers' => $headers];

        expect(doctorCheck(__('Site response'))?->status)->toBe($expected);
    })->with([
        'healthy' => [[], 200, CheckStatus::Ok],
        'an error' => [[], 500, CheckStatus::Failed],
        'noindex' => [['X-Robots-Tag' => 'noindex, nofollow'], 200, CheckStatus::Failed],
        'cached by LiteSpeed' => [['X-LiteSpeed-Cache' => 'hit'], 200, CheckStatus::Failed],
        'cached privately by LiteSpeed' => [['X-LiteSpeed-Cache' => 'hit,private'], 200, CheckStatus::Failed],
        'not cached by LiteSpeed' => [['X-LiteSpeed-Cache' => 'miss'], 200, CheckStatus::Ok],
    ]);

    it('is not checkable when the server cannot reach itself, never correct', function () {
        $this->site = null;

        expect(doctorCheck(__('Site response'))?->status)->toBe(CheckStatus::Unknown);
    });

    it('is checked only on staging and production', function () {
        config(['app.env' => 'local']);

        expect(doctorCheck(__('Site response'))?->status)->toBe(CheckStatus::Unknown);
        Http::assertNothingSent();
    });
});

describe('before activating a version (--pre)', function () {
    it('checks the deployment tools', function (string $tool) {
        expect(doctorCheck(__(':tool available', ['tool' => $tool]), beforeActivation: true)?->status)->toBe(CheckStatus::Ok);

        $this->php->missingExecutables = [$tool];

        expect(doctorCheck(__(':tool available', ['tool' => $tool]), beforeActivation: true)?->status)->toBe(CheckStatus::Failed)
            ->and(doctorCheck(__(':tool available', ['tool' => $tool])))->toBeNull();
    })->with(['mysqldump', 'tar']);

    it('skips what only exists after activation and only counts the pending migrations', function () {
        unlink("{$this->root}/public/storage");
        cache()->forget(SchedulerHeartbeat::CACHE_KEY);
        $this->database->pending = 75;
        $this->database->triggers = [];

        $labels = collect(doctorChecks(beforeActivation: true))->map(fn (Check $check): string => $check->label);

        expect($labels)->not->toContain(__('Media link'))
            ->not->toContain(__('Cached configuration'))
            ->not->toContain(__('History triggers'))
            ->not->toContain(__('Cron'))
            ->not->toContain(__('Site response'))
            ->and(doctorCheck(__('Pending migrations'), beforeActivation: true)?->status)->toBe(CheckStatus::Info)
            ->and(doctorCheck(__('Pending migrations'), beforeActivation: true)?->detail)->toBe('75');
        Http::assertNothingSent();
    });
});

describe('the command', function () {
    it('succeeds with warnings only', function () {
        expect(Artisan::call('app:doctor'))->toBe(0)
            ->and(Artisan::output())->toContain(__('Database'))->toContain('✓ '.__('Connection'));
    });

    it('fails when a check fails', function () {
        $this->php->webp = false;

        expect(Artisan::call('app:doctor'))->toBe(1)
            ->and(Artisan::output())->toContain('✗ '.__('GD with WebP'));
    });

    it('never prints the address, the paths, the user names or the secrets', function () {
        // Break what would be tempting to explain with a value.
        config(['app.url' => 'http://lotes-de-prueba.test', 'mail.default' => 'log']);
        $this->database->connectionError = '1045';

        // Artisan::output() keeps only the last call: both runs are read.
        Artisan::call('app:doctor', ['--pre' => true]);
        $output = Artisan::output();
        Artisan::call('app:doctor');
        $output .= Artisan::output();

        expect($output)->toContain(__('Tools'))->toContain(__('Scheduler'))
            ->not->toContain('lotes-de-prueba')
            ->not->toContain($this->root)
            ->not->toContain(base_path())
            ->not->toContain((string) config('database.connections.mysql.username'))
            ->not->toContain((string) config('app.key'));
    });
});

describe('the real database inspector', function () {
    it('reads the test database through the application user', function () {
        $inspector = new DatabaseInspector(app('migrator'));

        expect($inspector->connectionError())->toBeNull()
            ->and($inspector->sessionTimeZone())->toBe('+00:00')
            ->and($inspector->sessionSqlMode())->toContain('STRICT_TRANS_TABLES')
            ->and($inspector->connectionCharset())->toBe('utf8mb4')
            ->and($inspector->connectionCollation())->toBe('utf8mb4_unicode_ci')
            ->and($inspector->databaseCollation())->not->toBe('')
            ->and($inspector->pendingMigrations())->toBe(0)
            ->and($inspector->extraPrivileges())->toBe([])
            ->and($inspector->failedJobs())->toBeInt()
            ->and($inspector->staleJobs(10))->toBeInt();
    });

    it('reports only the error code of a failed connection, never its message', function () {
        config(['database.connections.doctor_unreachable' => array_merge(config('database.connections.mysql'), ['host' => '127.0.0.1', 'port' => 1])]);

        $error = (new DatabaseInspector(app('migrator'), 'doctor_unreachable'))->connectionError();

        expect($error)->toMatch('/^[0-9A-Z?]+$/')
            ->not->toContain((string) config('database.connections.mysql.username'));
    });

    it('knows every trigger of the schema', function () {
        expect((new DatabaseInspector(app('migrator')))->triggers())->toBe(DatabaseInspector::expectedTriggers());
    });
});
