<?php

use App\Support\CompiledViewPath;

/*
 * Compiled views of a release stay inside the release: Livewire names its
 * compiled components by their relative path, so releases sharing
 * storage/framework/views would serve each other's components.
 */

beforeEach(function () {
    $this->base = sys_get_temp_dir().'/compiled-views-'.bin2hex(random_bytes(6));
    mkdir("{$this->base}/storage/framework/views", 0755, true);
});

afterEach(function () {
    @unlink("{$this->base}/RELEASE");
    rmdir("{$this->base}/storage/framework/views");
    rmdir("{$this->base}/storage/framework");
    rmdir("{$this->base}/storage");
    rmdir($this->base);
});

it('keeps the compiled views of a release package inside the release', function () {
    file_put_contents("{$this->base}/RELEASE", "version=v1.0.0\n");

    expect(CompiledViewPath::for($this->base, "{$this->base}/storage"))
        ->toBe("{$this->base}/bootstrap/cache/views");
});

it('keeps the framework default anywhere else', function () {
    expect(CompiledViewPath::for($this->base, "{$this->base}/storage"))
        ->toBe(realpath("{$this->base}/storage/framework/views"));
});
