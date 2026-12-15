<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The privacy policy (Ley 1581), by versions. A draft is edited,
     * published or deleted; a published version is never changed nor
     * deleted (triggers, also against phpMyAdmin): a new text is a new
     * version. The current one is the latest published.
     *
     * The CHECK on the text of a published version only catches an empty
     * text or spaces (TRIM); the application also rejects line breaks alone
     * before publishing.
     */
    public function up(): void
    {
        Schema::create('privacy_policies', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('version')->unique();
            $table->longText('body');
            $table->dateTime('published_at')->nullable();
            // 1 for the draft, NULL once published: the unique index keeps one draft at a time.
            $table->unsignedTinyInteger('draft_slot')->nullable()->storedAs('IF(published_at IS NULL, 1, NULL)');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique('draft_slot');
        });

        DB::statement('ALTER TABLE privacy_policies
            ADD CONSTRAINT privacy_policies_version_positive CHECK (version >= 1),
            ADD CONSTRAINT privacy_policies_published_complete CHECK ((published_at IS NULL) = (published_by IS NULL)),
            ADD CONSTRAINT privacy_policies_published_has_body CHECK (published_at IS NULL OR CHAR_LENGTH(TRIM(body)) > 0)');

        DB::unprepared("CREATE TRIGGER `privacy_policies_published_no_update` BEFORE UPDATE ON `privacy_policies` FOR EACH ROW
            BEGIN
                IF OLD.published_at IS NOT NULL THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'privacy_policies: a published version cannot be changed';
                END IF;
            END");
        DB::unprepared("CREATE TRIGGER `privacy_policies_published_no_delete` BEFORE DELETE ON `privacy_policies` FOR EACH ROW
            BEGIN
                IF OLD.published_at IS NOT NULL THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'privacy_policies: a published version cannot be deleted';
                END IF;
            END");
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS `privacy_policies_published_no_update`');
        DB::unprepared('DROP TRIGGER IF EXISTS `privacy_policies_published_no_delete`');
        Schema::dropIfExists('privacy_policies');
    }
};
