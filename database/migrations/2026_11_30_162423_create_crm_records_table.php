
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_records', function (Blueprint $table) {
            $table->id();

            $table->string('module_key', 60)->index();
            $table->string('industry', 30)->default('all')->index();

            // Frontend fields are stored without losing their names.
            $table->json('data');

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->index(['module_key', 'industry']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_records');
    }
};
