<?php

use CraftCms\Cms\Database\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use MauricioDulce\PeakForms\Models\AccessLogEntry;
use MauricioDulce\PeakForms\Models\Form;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn(Form::TABLE, 'settings')) {
            Schema::table(Form::TABLE, fn (Blueprint $table) => $table->json('settings')->nullable());
        }

        if (! Schema::hasTable(AccessLogEntry::TABLE)) {
            Schema::create(AccessLogEntry::TABLE, function (Blueprint $table): void {
                $table->id();
                $table->string('action', 20);
                // No foreign keys: an entry outlives its submission, its form and its user.
                $table->unsignedBigInteger('submissionId')->index();
                $table->char('formUid', 36)->index();
                $table->string('formName');
                $table->unsignedBigInteger('userId')->nullable()->index();
                $table->string('userName')->nullable();
                $table->dateTime('dateCreated')->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists(AccessLogEntry::TABLE);
        Schema::table(Form::TABLE, fn (Blueprint $table) => $table->dropColumn('settings'));
    }
};
