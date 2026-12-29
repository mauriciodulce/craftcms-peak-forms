<?php

use CraftCms\Cms\Database\Migration;
use CraftCms\Cms\Database\Table;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use MauricioDulce\PeakForms\Elements\Submission as SubmissionElement;
use MauricioDulce\PeakForms\Models\AccessLogEntry;
use MauricioDulce\PeakForms\Models\Form;
use MauricioDulce\PeakForms\Models\Submission;

return new class extends Migration
{
    /** The tables may be there already: a forced uninstall leaves them when there are submissions. */
    public function up(): void
    {
        if (! Schema::hasTable(Form::TABLE)) {
            Schema::create(Form::TABLE, function (Blueprint $table): void {
                $table->id();
                $table->char('uid', 36)->unique();
                $table->string('name');
                $table->string('handle')->index();
                $table->json('fields');
                $table->json('layout');
                $table->dateTime('dateCreated');
                $table->dateTime('dateUpdated');
            });
        }

        if (! Schema::hasTable(Submission::TABLE)) {
            Schema::create(Submission::TABLE, function (Blueprint $table): void {
                $table->id();
                // No foreign key: a submission outlives its form.
                $table->char('formUid', 36)->index();
                $table->string('formName');
                $table->json('snapshot');
                // Encrypted values are not JSON.
                $table->longText('answers');
                $table->text('ip')->nullable();
                $table->dateTime('dateCreated')->index();
                $table->dateTime('dateUpdated');
            });
        }

        (require __DIR__.'/2026_12_29_000000_add_form_settings_and_access_log.php')->up();
        (require __DIR__.'/2026_12_30_000000_create_notifications.php')->up();
    }

    public function down(): void
    {
        DB::table(Table::ELEMENTS)->where('type', SubmissionElement::class)->delete();

        (require __DIR__.'/2026_12_30_000000_create_notifications.php')->down();
        Schema::dropIfExists(AccessLogEntry::TABLE);
        Schema::dropIfExists(Submission::TABLE);
        Schema::dropIfExists(Form::TABLE);
    }
};
