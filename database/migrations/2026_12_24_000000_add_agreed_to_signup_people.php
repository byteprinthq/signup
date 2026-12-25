<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which pages were ticked on the form, and in which version. The account is made later; then it is written down there.
        Schema::table('signup_people', function (Blueprint $table): void {
            $table->json('agreed')->nullable()->after('answers');
        });
    }

    public function down(): void
    {
        Schema::table('signup_people', function (Blueprint $table): void {
            $table->dropColumn('agreed');
        });
    }
};
