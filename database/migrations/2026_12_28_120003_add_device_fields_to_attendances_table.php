<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->string('source', 20)->default('web')->after('status');
            $table->foreignUuid('check_in_device_id')->nullable()->after('check_in_admin_id')
                ->constrained('attendance_devices')->nullOnDelete();
            $table->string('check_in_verify_mode', 32)->nullable()->after('check_in_device_id');
            $table->foreignUuid('check_out_device_id')->nullable()->after('check_out_admin_id')
                ->constrained('attendance_devices')->nullOnDelete();
            $table->string('check_out_verify_mode', 32)->nullable()->after('check_out_device_id');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('check_in_device_id');
            $table->dropConstrainedForeignId('check_out_device_id');
            $table->dropColumn(['source', 'check_in_verify_mode', 'check_out_verify_mode']);
        });
    }
};
