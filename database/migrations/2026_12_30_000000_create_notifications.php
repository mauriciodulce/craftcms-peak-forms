<?php

use CraftCms\Cms\Database\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use MauricioDulce\PeakForms\Models\Delivery;
use MauricioDulce\PeakForms\Models\Notification;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable(Notification::TABLE)) {
            Schema::create(Notification::TABLE, function (Blueprint $table): void {
                $table->id();
                // No foreign key: a notification waits for its form when the form is missing for a while.
                $table->char('formUid', 36)->index();
                $table->string('name');
                $table->boolean('enabled')->default(true);
                $table->json('recipients');
                $table->string('subject');
                $table->string('replyTo', 36);
                $table->string('replyToAddress')->nullable();
                $table->text('text')->nullable();
                $table->dateTime('dateCreated');
                $table->dateTime('dateUpdated');
            });
        }

        if (! Schema::hasTable(Delivery::TABLE)) {
            Schema::create(Delivery::TABLE, function (Blueprint $table): void {
                $table->id();
                $table->char('uid', 36)->unique();
                // No foreign keys: an entry outlives its notification, its form and its submission.
                $table->unsignedBigInteger('notificationId')->index();
                $table->string('notificationName');
                $table->char('formUid', 36)->index();
                $table->string('formName');
                $table->unsignedBigInteger('submissionId')->nullable()->index();
                $table->string('status', 20);
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->text('error')->nullable();
                $table->dateTime('dateSent')->nullable();
                // For a connector that hears from the mail provider what happened next.
                $table->string('messageId')->nullable()->index();
                $table->string('providerStatus')->nullable();
                $table->dateTime('providerStatusDate')->nullable();
                $table->dateTime('dateCreated')->index();
                $table->dateTime('dateUpdated');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists(Delivery::TABLE);
        Schema::dropIfExists(Notification::TABLE);
    }
};
