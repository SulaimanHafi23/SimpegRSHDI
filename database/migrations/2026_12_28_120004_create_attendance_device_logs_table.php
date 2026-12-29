<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_device_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('attendance_device_id')->nullable()->constrained('attendance_devices')->nullOnDelete();
            $table->string('serial_number', 64);
            $table->foreignUuid('worker_id')->nullable()->constrained('workers')->nullOnDelete();
            $table->foreignUuid('attendance_id')->nullable()->constrained('attendances')->nullOnDelete();
            $table->string('device_pin', 32);
            $table->dateTime('punched_at');
            $table->string('punch_state', 16)->nullable();
            $table->string('verify_mode', 32)->nullable();
            $table->string('work_code', 32)->nullable();
            $table->text('raw_line');
            $table->string('process_status', 32)->default('pending');
            $table->text('process_message')->nullable();
            $table->dateTime('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['serial_number', 'device_pin', 'punched_at'], 'uq_device_log_punch');
            $table->index(['process_status', 'punched_at'], 'idx_device_logs_status_time');
            $table->index(['device_pin', 'punched_at'], 'idx_device_logs_pin_time');
            $table->index('serial_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_device_logs');
    }
};
