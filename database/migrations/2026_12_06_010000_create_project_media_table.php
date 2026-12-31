<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Project photos. Each upload is stored as a web version and a
     * thumbnail (WebP, re-encoded without EXIF/GPS metadata). One cover per
     * project: a generated column holds the project only for the cover, and
     * its unique index rejects a second one (MariaDB has no partial indexes).
     */
    public function up(): void
    {
        Schema::create('project_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('path_web');
            $table->string('path_thumb');
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->string('alt')->default('');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_cover')->default(false);
            $table->unsignedBigInteger('cover_project_id')->nullable()->storedAs('IF(is_cover, project_id, NULL)')->unique();
            $table->string('legacy_path')->nullable()->comment('path on the previous website');
            $table->timestamps();

            $table->index(['project_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_media');
    }
};
