<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('commerces', 'accent_color')) {
            Schema::table('commerces', function (Blueprint $table) {
                $table->string('accent_color', 7)->nullable()->default(null)->after('dark_theme');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerces', 'accent_color')) {
            Schema::table('commerces', function (Blueprint $table) {
                $table->dropColumn('accent_color');
            });
        }
    }
};
