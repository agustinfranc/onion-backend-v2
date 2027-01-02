<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('commerce_subrubro', 'sort')) {
            Schema::table('commerce_subrubro', function (Blueprint $table) {
                $table->smallInteger('sort')->nullable()->default(null)->after('subrubro_id');
            });
        }

        // Allow > 127 sort values safely on commerce_rubro as well
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE commerce_rubro MODIFY sort SMALLINT NOT NULL DEFAULT 0');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_subrubro', 'sort')) {
            Schema::table('commerce_subrubro', function (Blueprint $table) {
                $table->dropColumn('sort');
            });
        }
    }
};
