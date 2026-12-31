<?php

namespace Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;
use RuntimeException;
use Throwable;

/**
 * The previous website for the tests of legacy:import and legacy:verify:
 * the "legacy" connection on inmobiliaria_legacy_test (invented data,
 * tests/Fixtures/legacy/legacy.sql, loaded by root; the application user
 * can only read it), and its files, drawn here in a temporary folder.
 */
final class LegacyFixture
{
    private const DATABASE = 'inmobiliaria_legacy_test';

    /** A small .mp4: an ftyp box is all FileType needs. */
    public const MP4 = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom\x00\x00\x00\x08free";

    private function __construct(public readonly string $root, public readonly string $overridesRoot) {}

    public static function create(): self
    {
        self::connect();

        $root = sys_get_temp_dir().'/legacy-'.Str::random(12);
        $fixture = new self($root, $root.'-overrides');
        $fixture->writeFiles();

        config()->set('legacy.storage_path', $fixture->root);
        config()->set('legacy.video_overrides_path', $fixture->overridesRoot);
        config()->set('media.photos.max_kilobytes', 40);
        config()->set('media.video.max_kilobytes', 4);

        Storage::fake(config()->string('media.disk'));

        return $fixture;
    }

    public function delete(): void
    {
        File::deleteDirectory($this->root);
        File::deleteDirectory($this->overridesRoot);
        File::delete(dirname($this->root).'/fuera.jpg');
    }

    private static function connect(): void
    {
        $testConnection = config()->array('database.connections.mysql');

        config()->set('database.connections.legacy', [
            ...config()->array('database.connections.legacy'),
            'host' => $testConnection['host'],
            'port' => $testConnection['port'],
            'username' => $testConnection['username'],
            'password' => $testConnection['password'],
            'database' => self::DATABASE,
        ]);
        DB::purge('legacy');

        // Locally, until the owner loads it (docs/database-users.md), the tests
        // are skipped with a notice; in CI the database is always loaded.
        try {
            DB::connection('legacy')->getPdo();
        } catch (Throwable $exception) {
            if (getenv('CI') !== false) {
                throw $exception;
            }

            Assert::markTestSkipped('inmobiliaria_legacy_test is not loaded or not readable (docs/database-users.md).');
        }

        // The database the connection really reached, never another one.
        if (preg_match('/_legacy_test$/', (string) DB::connection('legacy')->selectOne('SELECT DATABASE() AS name')->name) !== 1) {
            throw new RuntimeException('The legacy connection only points at a *_legacy_test database in the tests.');
        }
    }

    private function writeFiles(): void
    {
        File::ensureDirectoryExists($this->overridesRoot);

        $files = [
            'projects/101/portada.jpg' => fakeImageBytes(800, 600),
            'projects/101/portada-large.jpg' => fakeImageBytes(400, 300),
            'projects/101/lago-large.jpg' => fakeImageBytes(640, 480),
            // Too heavy for the limit set in create(): its "large" version is used.
            'projects/101/enorme.jpg' => fakeImageBytes(800, 600).str_repeat("\0", 60 * 1024),
            'projects/101/enorme-large.jpg' => fakeImageBytes(500, 375),
            'projects/101/recorrido.mp4' => self::MP4,
            'projects/102/fachada.jpg' => fakeImageBytes(800, 600, 'png'),
            // Over the video limit set in create().
            'projects/102/recorrido.mp4' => self::MP4.str_repeat("\0", 8 * 1024),
            'projects/103/playa.jpg' => fakeImageBytes(800, 600),
            'agents/201/foto.jpg' => fakeImageBytes(900, 1200),
            'agents/202/foto.jpg' => fakeImageBytes(600, 600),
        ];

        foreach ($files as $path => $bytes) {
            File::ensureDirectoryExists(dirname($this->root.'/'.$path));
            File::put($this->root.'/'.$path, $bytes);
        }

        // A file next to the folder, which a reference with ".." would reach.
        File::put(dirname($this->root).'/fuera.jpg', fakeImageBytes(100, 100));
    }
}
