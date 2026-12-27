<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('borrower');
            $table->boolean('demo')->default(false);
        });

        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind');
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('purpose');
            $table->string('reference')->nullable();
            $table->unsignedBigInteger('principal');
            $table->unsignedBigInteger('initial_draw');
            $table->unsignedInteger('rate');
            $table->unsignedSmallInteger('months');
            $table->string('method');
            $table->date('start');
            $table->unsignedTinyInteger('day');
            $table->boolean('arrears');
            $table->boolean('automatic');
            $table->date('auto_from')->nullable();
            $table->string('gift_mode');
            $table->unsignedTinyInteger('share')->default(50);
            $table->text('terms')->nullable();
            $table->json('changes')->nullable();
            $table->json('skipped')->nullable();
            $table->timestamps();
        });

        Schema::create('participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('role');
            $table->string('name');
            $table->string('invitation')->nullable()->unique();
            $table->timestamp('expires_at')->nullable();
            $table->unique(['loan_id', 'user_id']);
            $table->timestamps();
        });

        Schema::create('entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind');
            $table->date('date');
            $table->string('period', 7)->nullable();
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('interest')->default(0);
            $table->string('gift_mode')->default('none');
            $table->boolean('automatic')->default(false);
            $table->boolean('confirmed')->default(true);
            $table->string('note')->nullable();
            $table->unique(['loan_id', 'period']);
            $table->index(['loan_id', 'date']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entries');
        Schema::dropIfExists('participants');
        Schema::dropIfExists('loans');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['role', 'demo']));
    }
};
