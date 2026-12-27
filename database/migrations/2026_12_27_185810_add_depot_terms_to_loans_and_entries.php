<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->string('depot_mode', 10)->default('drawn');
            $table->unsignedSmallInteger('depot_rate')->default(0);
        });
        Schema::table('entries', function (Blueprint $table) {
            $table->unsignedBigInteger('depot_credit')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('entries', fn (Blueprint $table) => $table->dropColumn('depot_credit'));
        Schema::table('loans', fn (Blueprint $table) => $table->dropColumn(['depot_mode', 'depot_rate']));
    }
};
