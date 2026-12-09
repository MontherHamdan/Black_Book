<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columns = Schema::getColumnListing('discount_codes');

        Schema::table('discount_codes', function (Blueprint $table) use ($columns) {
            if (! in_array('is_active', $columns, true)) {
                $table->boolean('is_active')->default(true);
            }

            if (! in_array('starts_on', $columns, true)) {
                $table->date('starts_on')->nullable();
            }

            if (! in_array('ends_on', $columns, true)) {
                $table->date('ends_on')->nullable();
            }
        });
    }

    public function down(): void
    {
        // These columns may predate this migration. Preserve them and their data on rollback.
    }
};
