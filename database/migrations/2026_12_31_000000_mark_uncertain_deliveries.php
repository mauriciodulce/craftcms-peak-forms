<?php

use CraftCms\Cms\Database\Migration;
use Illuminate\Support\Facades\DB;
use MauricioDulce\PeakForms\Models\Delivery;

/** These emails were saved as failed, and “Retry all” would have sent them again. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table(Delivery::TABLE)
            ->where('status', 'failed')
            ->where(fn ($query) => $query
                ->where('error', 'like', 'It may have arrived, so it is not sent again.%')
                ->orWhere('error', 'like', 'The job stopped halfway. The email may have arrived%'))
            ->update(['status' => 'unknown']);
    }

    public function down(): void
    {
        DB::table(Delivery::TABLE)->where('status', 'unknown')->update(['status' => 'failed']);
    }
};
