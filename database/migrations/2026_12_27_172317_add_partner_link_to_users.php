<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('partner_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('partner_invite')->nullable()->unique();
            $table->timestamp('partner_expiry')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['partner_id']);
            $table->dropUnique(['partner_id']);
            $table->dropUnique(['partner_invite']);
            $table->dropColumn(['partner_id', 'partner_invite', 'partner_expiry']);
        });
    }
};
