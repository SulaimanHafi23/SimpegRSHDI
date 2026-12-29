<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceDevice;
use App\Models\AttendanceDeviceLog;
use App\Models\Shift;
use App\Models\Worker;
use App\Services\Adms\AdmsAttendanceService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdmsIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->buildMinimalAdmsSchema();
    }

    private function buildMinimalAdmsSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('departments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->boolean('requires_holiday_attendance')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('shifts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->time('start_time');
            $table->time('end_time');
            $table->integer('total_hours')->default(8);
            $table->integer('grace_period_minutes')->default(15);
            $table->boolean('is_overnight')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('shift_day_times', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('shift_id');
            $table->unsignedTinyInteger('day_of_week');
            $table->time('start_time');
            $table->time('end_time');
            $table->timestamps();
        });

        Schema::create('workers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nip', 50)->unique();
            $table->string('device_pin', 32)->nullable()->unique();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone_number', 20)->nullable();
            $table->uuid('department_id')->nullable();
            $table->uuid('shift_id')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('worker_shifts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('worker_id');
            $table->uuid('shift_id');
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('shift_overrides', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('worker_id');
            $table->uuid('shift_id');
            $table->date('override_date');
            $table->uuid('shift_swap_request_id')->nullable();
            $table->timestamps();
        });

        Schema::create('worker_off_days', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('worker_id');
            $table->string('type')->default('exception');
            $table->unsignedTinyInteger('day_of_week')->nullable();
            $table->date('off_date')->nullable();
            $table->date('effective_from')->nullable();
            $table->date('effective_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->date('date');
            $table->boolean('is_national')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('worker_id');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status')->default('pending');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('business_trips', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('worker_id');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status')->default('pending');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('attendance_devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('serial_number', 64)->unique();
            $table->string('name', 120);
            $table->string('model', 64)->default('X901-S');
            $table->string('location', 150)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->boolean('is_active')->default(true);
            $table->dateTime('last_seen_at')->nullable();
            $table->dateTime('last_sync_at')->nullable();
            $table->string('last_attlog_stamp', 64)->nullable();
            $table->json('device_options')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('worker_id');
            $table->uuid('shift_id')->nullable();
            $table->date('attendance_date');
            $table->dateTime('check_in');
            $table->integer('distance_check_in')->default(0);
            $table->boolean('check_in_by_admin')->default(false);
            $table->uuid('check_in_admin_id')->nullable();
            $table->uuid('check_in_device_id')->nullable();
            $table->string('check_in_verify_mode', 32)->nullable();
            $table->dateTime('check_out')->nullable();
            $table->integer('distance_check_out')->nullable();
            $table->boolean('check_out_by_admin')->default(false);
            $table->uuid('check_out_admin_id')->nullable();
            $table->uuid('check_out_device_id')->nullable();
            $table->string('check_out_verify_mode', 32)->nullable();
            $table->string('status')->default('present');
            $table->string('source', 20)->default('web');
            $table->boolean('is_late')->default(false);
            $table->integer('late_minutes')->default(0);
            $table->boolean('is_early_leave')->default(false);
            $table->integer('early_leave_minutes')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['worker_id', 'attendance_date']);
        });

        Schema::create('attendance_device_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('attendance_device_id')->nullable();
            $table->string('serial_number', 64);
            $table->uuid('worker_id')->nullable();
            $table->uuid('attendance_id')->nullable();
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
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('action');
            $table->string('model_type')->nullable();
            $table->string('model_id')->nullable();
            $table->string('model_label')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->text('description')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->string('url')->nullable();
            $table->string('method')->nullable();
            $table->timestamps();
        });
    }

    private function createShiftAndWorker(array $shiftAttrs = [], array $workerAttrs = []): array
    {
        $deptId = (string) Str::uuid();
        DB::table('departments')->insert([
            'id' => $deptId,
            'name' => 'Keperawatan',
            'requires_holiday_attendance' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $shift = Shift::withoutEvents(function () use ($shiftAttrs) {
            return Shift::create(array_merge([
                'name' => 'Shift Pagi',
                'start_time' => '08:00:00',
                'end_time' => '16:00:00',
                'total_hours' => 8,
                'grace_period_minutes' => 15,
                'is_overnight' => false,
                'is_active' => true,
            ], $shiftAttrs));
        });

        $worker = Worker::withoutEvents(function () use ($deptId, $shift, $workerAttrs) {
            return Worker::create(array_merge([
                'nip' => '199001010001',
                'device_pin' => '101',
                'name' => 'Budi Santoso',
                'email' => 'budi@example.com',
                'department_id' => $deptId,
                'shift_id' => $shift->id,
                'status' => 'active',
            ], $workerAttrs));
        });

        return [$shift, $worker];
    }

    private function createDevice(string $sn = 'AJE1264200051', bool $active = true, string $name = 'Mesin Lobi'): AttendanceDevice
    {
        return AttendanceDevice::withoutEvents(function () use ($sn, $active, $name) {
            return AttendanceDevice::create([
                'serial_number' => $sn,
                'name' => $name,
                'model' => 'X901-S',
                'location' => 'Lobi Utama',
                'is_active' => $active,
            ]);
        });
    }

    public function test_handshake_auto_registers_unknown_device_as_inactive_and_blocks_upload_until_activated(): void
    {
        $handshake = $this->get('/iclock/cdata?SN=AJE1264200051&options=all&pushver=2.4.1');
        $handshake->assertStatus(200);
        $this->assertSame('OK', trim($handshake->getContent()));

        $device = AttendanceDevice::where('serial_number', 'AJE1264200051')->first();
        $this->assertNotNull($device);
        $this->assertFalse($device->is_active);

        // Upload while inactive must be rejected with 403 so machine retries later
        $upload = $this->call('POST', '/iclock/cdata?SN=AJE1264200051&table=ATTLOG&Stamp=9999', [], [], [], [
            'CONTENT_TYPE' => 'text/plain',
        ], "101\t2026-12-28 08:05:00\t0\t15\t0\t0\n");
        $upload->assertStatus(403);

        // Activate device and handshake again -> returns ADMS options
        $device->update(['is_active' => true]);
        $activeHandshake = $this->get('/iclock/cdata?SN=AJE1264200051&options=all');
        $activeHandshake->assertStatus(200);
        $this->assertStringContainsString('GET OPTION FROM: AJE1264200051', $activeHandshake->getContent());
        $this->assertStringContainsString('Realtime=1', $activeHandshake->getContent());
    }

    public function test_attlog_push_records_checkin_debounce_and_checkout_with_late_and_early_leave(): void
    {
        [$shift, $worker] = $this->createShiftAndWorker();
        $device = $this->createDevice('AJE1264200051', true, 'Mesin Lobi');

        // 08:25 (25 min late, grace 15 min) + double tap 08:26 (debounced) + 15:45 (15 min early leave)
        $payload = implode("\n", [
            "101\t2026-12-28 08:25:00\t0\t15\t0\t0",
            "101\t2026-12-28 08:26:30\t0\t15\t0\t0",
            "101\t2026-12-28 15:45:00\t1\t1\t0\t0",
        ]);

        $response = $this->call('POST', '/iclock/cdata?SN=AJE1264200051&table=ATTLOG&Stamp=12345', [], [], [], [
            'CONTENT_TYPE' => 'text/plain',
        ], $payload);

        $response->assertStatus(200);
        $this->assertSame('OK:3', trim($response->getContent()));

        $attendance = Attendance::where('worker_id', $worker->id)
            ->whereDate('attendance_date', '2026-12-28')
            ->first();

        $this->assertNotNull($attendance);
        $this->assertSame('device', $attendance->source);
        $this->assertSame('2026-12-28 08:25:00', $attendance->check_in->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-28 15:45:00', $attendance->check_out->format('Y-m-d H:i:s'));
        $this->assertTrue($attendance->is_late);
        $this->assertSame(25, $attendance->late_minutes);
        $this->assertTrue($attendance->is_early_leave);
        $this->assertSame(15, $attendance->early_leave_minutes);
        $this->assertSame('15', $attendance->check_in_verify_mode);
        $this->assertSame('1', $attendance->check_out_verify_mode);
        $this->assertSame($device->id, $attendance->check_in_device_id);

        // Verify middle double-tap was recorded as ignored_duplicate
        $this->assertSame(1, AttendanceDeviceLog::where('process_status', AttendanceDeviceLog::STATUS_IGNORED_DUPLICATE)->count());
        $this->assertSame(2, AttendanceDeviceLog::where('process_status', AttendanceDeviceLog::STATUS_PROCESSED)->count());
    }

    public function test_overnight_shift_checkin_and_next_morning_checkout_across_two_devices(): void
    {
        [$shift, $worker] = $this->createShiftAndWorker([
            'name' => 'Shift Malam',
            'start_time' => '22:00:00',
            'end_time' => '06:00:00',
            'is_overnight' => true,
        ]);

        $device1 = $this->createDevice('SN-LOBI-01', true, 'Mesin Lobi');
        $device2 = $this->createDevice('SN-IGD-02', true, 'Mesin IGD');

        // Check-in at Lobi on Mon 21:55
        $this->call('POST', '/iclock/cdata?SN=SN-LOBI-01&table=ATTLOG', [], [], [], [
            'CONTENT_TYPE' => 'text/plain',
        ], "101\t2026-12-28 21:55:00\t0\t15\t0\t0")->assertStatus(200);

        // Check-out at IGD on Tue 06:05 (after 06:00 shift end, inside 1.5h checkout window)
        $this->call('POST', '/iclock/cdata?SN=SN-IGD-02&table=ATTLOG', [], [], [], [
            'CONTENT_TYPE' => 'text/plain',
        ], "101\t2026-12-29 06:05:00\t1\t1\t0\t0")->assertStatus(200);

        $this->assertSame(1, Attendance::where('worker_id', $worker->id)->count());

        $attendance = Attendance::where('worker_id', $worker->id)->first();
        $this->assertSame('2026-12-28', $attendance->attendance_date->format('Y-m-d'));
        $this->assertSame('2026-12-28 21:55:00', $attendance->check_in->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-29 06:05:00', $attendance->check_out->format('Y-m-d H:i:s'));
        $this->assertFalse($attendance->is_late);
        $this->assertFalse($attendance->is_early_leave);
        $this->assertSame($device1->id, $attendance->check_in_device_id);
        $this->assertSame($device2->id, $attendance->check_out_device_id);
    }

    public function test_unmatched_pin_is_stored_and_reprocessed_after_pin_assignment(): void
    {
        [$shift, $worker] = $this->createShiftAndWorker([], ['device_pin' => null]);
        $device = $this->createDevice('AJE1264200051', true);

        // Push log for PIN 777 (not assigned yet)
        $this->call('POST', '/iclock/cdata?SN=AJE1264200051&table=ATTLOG', [], [], [], [
            'CONTENT_TYPE' => 'text/plain',
        ], "777\t2026-12-28 07:55:00\t0\t15\t0\t0")->assertStatus(200);

        $log = AttendanceDeviceLog::first();
        $this->assertSame(AttendanceDeviceLog::STATUS_UNMATCHED_WORKER, $log->process_status);
        $this->assertSame(0, Attendance::count());

        // Assign PIN 777 to worker and reprocess
        $worker->update(['device_pin' => '777']);
        $result = app(AdmsAttendanceService::class)->reprocessPendingLogs();

        $this->assertSame(1, $result['processed']);
        $this->assertSame(1, Attendance::count());
        $this->assertSame(AttendanceDeviceLog::STATUS_PROCESSED, $log->fresh()->process_status);
    }

    public function test_getrequest_and_devicecmd_return_ok_plain_text(): void
    {
        $this->createDevice('AJE1264200051', true);

        $r1 = $this->get('/iclock/getrequest?SN=AJE1264200051');
        $r1->assertStatus(200);
        $this->assertSame('OK', trim($r1->getContent()));

        $r2 = $this->post('/iclock/devicecmd?SN=AJE1264200051');
        $r2->assertStatus(200);
        $this->assertSame('OK', trim($r2->getContent()));
    }
}
