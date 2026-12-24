<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signup_invites', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('note', 191)->default('');
            $table->unsignedInteger('uses')->nullable();
            $table->unsignedInteger('used')->default(0);
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });
        // Whoever asked for an account. The account itself is made when the person may come in.
        Schema::create('signup_people', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('state', 10)->index();
            $table->string('username', 191)->index();
            $table->string('email', 191)->index();
            $table->string('name_first', 191);
            $table->string('name_last', 191);
            $table->string('password')->nullable();
            $table->string('language', 10);
            $table->json('answers');
            $table->foreignId('invite_id')->nullable()->constrained('signup_invites')->nullOnDelete();
            $table->string('invite_code', 40)->nullable();
            $table->unsignedInteger('user_id')->nullable()->unique();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decided_by', 191)->nullable();
            $table->timestamp('told_at')->nullable();
            $table->timestamp('welcomed_at')->nullable();
            $table->uuid('server')->nullable();
            $table->string('server_problem', 300)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signup_people');
        Schema::dropIfExists('signup_invites');
    }
};
