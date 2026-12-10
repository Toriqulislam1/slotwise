<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('queue_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('token_number', 25)->index();
            $table->unsignedInteger('daily_sequence')->index();
            $table->date('token_date')->index();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->foreignId('provider_id')->nullable()->constrained('service_providers')->nullOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_name', 150);
            $table->string('customer_phone', 50)->nullable();
            $table->unsignedTinyInteger('priority')->default(2)->comment('1=Booked/VIP, 2=Walkin, 3=Emergency');
            $table->string('counter_number', 50)->nullable();
            $table->enum('status', [
                'waiting',
                'serving',
                'completed',
                'skipped',
                'cancelled',
                'no_show',
            ])->default('waiting')->index();
            $table->timestamp('called_at')->nullable();
            $table->timestamp('serving_start_at')->nullable();
            $table->timestamp('serving_end_at')->nullable();
            $table->unsignedInteger('wait_time_minutes')->nullable();
            $table->unsignedInteger('service_time_minutes')->nullable();
            $table->unsignedTinyInteger('recall_count')->default(0);
            $table->timestamps();

            // Composite indexes for rapid queue retrieval and display board polling
            $table->index(['branch_id', 'token_date', 'status'], 'idx_queue_branch_date_status');
            $table->index(['branch_id', 'token_date', 'daily_sequence'], 'idx_queue_branch_date_seq');
            $table->index(['service_id', 'token_date', 'status'], 'idx_queue_service_date_status');
        });

        Schema::create('queue_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('queue_token_id')->constrained('queue_tokens')->cascadeOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('counter_number', 50)->nullable();
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['queue_token_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('queue_status_histories');
        Schema::dropIfExists('queue_tokens');
    }
};
