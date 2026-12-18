<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 20)->nullable();
            $table->string('designation')->nullable();

            // IT, Automobile, Manufacturing or All
            $table->string('industry', 30)->default('all');

            // Active or Disabled
            $table->string('status', 20)->default('Active');

            $table->timestamp('last_login_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'phone',
                'designation',
                'industry',
                'status',
                'last_login_at',
            ]);
        });
    }
};
