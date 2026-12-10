<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->string('reference_code', 25)->unique();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->foreignId('provider_id')->nullable()->constrained('service_providers')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_name', 150);
            $table->string('customer_email', 150)->nullable();
            $table->string('customer_phone', 50);
            $table->date('appointment_date')->index();
            $table->time('start_time')->index();
            $table->time('end_time')->index();
            $table->unsignedSmallInteger('duration_minutes')->default(15);
            $table->enum('status', [
                'pending',
                'confirmed',
                'checked_in',
                'waiting',
                'serving',
                'completed',
                'cancelled',
                'no_show',
                'rescheduled',
            ])->default('confirmed')->index();
            $table->enum('booking_source', ['online', 'walk_in', 'phone'])->default('online');
            $table->text('notes')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // Composite indexes for query optimization and concurrency checks
            $table->index(['branch_id', 'appointment_date', 'status'], 'idx_apt_branch_date_status');
            $table->index(['provider_id', 'appointment_date', 'status'], 'idx_apt_provider_date_status');
            $table->index(['appointment_date', 'start_time', 'end_time'], 'idx_apt_date_window');
        });

        Schema::create('appointment_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->constrained('appointments')->cascadeOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['appointment_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_status_histories');
        Schema::dropIfExists('appointments');
    }
};
