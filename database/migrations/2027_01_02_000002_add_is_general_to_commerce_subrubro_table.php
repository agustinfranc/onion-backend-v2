<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('commerce_subrubro', 'is_general')) {
            Schema::table('commerce_subrubro', function (Blueprint $table) {
                $table->boolean('is_general')->nullable()->default(null)->after('slideable');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_subrubro', 'is_general')) {
            Schema::table('commerce_subrubro', function (Blueprint $table) {
                $table->dropColumn('is_general');
            });
        }
    }
};
