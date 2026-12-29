<?php

namespace Tests\Unit;

use App\Models\Attendance;
use App\Models\Worker;
use Carbon\Carbon;
use Tests\TestCase;

class OvernightShiftContextTest extends TestCase
{
    private function makeWorkerStub(
        array $shiftsByDate,
        array $workDaysByDate = [],
        array $attendancesByDate = []
    ): Worker {
        return new class($shiftsByDate, $workDaysByDate, $attendancesByDate) extends Worker {
            public function __construct(
                private array $shiftsByDate = [],
                private array $workDaysByDate = [],
                private array $attendancesByDate = []
            ) {
                parent::__construct();
            }

            public function resolveShiftForDate($date): array
            {
                $key = $date instanceof Carbon ? $date->format('Y-m-d') : Carbon::parse($date)->format('Y-m-d');

                return $this->shiftsByDate[$key] ?? ['shift' => null, 'schedule' => null];
            }

            protected function isWorkDayForOvernightContext(Carbon $date): bool
            {
                return $this->workDaysByDate[$date->format('Y-m-d')] ?? true;
            }

            protected function findAttendanceForDate(string $date): ?Attendance
            {
                return $this->attendancesByDate[$date] ?? null;
            }
        };
    }

    private function overnightShiftInfo(): array
    {
        return [
            'shift' => (object) ['name' => 'Shift Malam'],
            'schedule' => [
                'start_time' => '22:00:00',
                'end_time' => '06:00:00',
                'is_overnight' => true,
            ],
        ];
    }

    private function dayShiftInfo(): array
    {
        return [
            'shift' => (object) ['name' => 'Shift Pagi'],
            'schedule' => [
                'start_time' => '06:00:00',
                'end_time' => '14:00:00',
                'is_overnight' => false,
            ],
        ];
    }

    public function test_late_checkin_after_midnight_resolves_to_yesterday_overnight_shift(): void
    {
        $worker = $this->makeWorkerStub([
            '2026-12-28' => $this->overnightShiftInfo(),
            '2026-12-29' => $this->dayShiftInfo(),
        ]);

        $context = $worker->resolveShiftContextAt('2026-12-29 00:30:00');

        $this->assertSame('2026-12-28', $context['date']);
        $this->assertNotNull($context['shift_info']);
    }

    public function test_after_overnight_shift_ends_resolves_to_today(): void
    {
        $worker = $this->makeWorkerStub([
            '2026-12-28' => $this->overnightShiftInfo(),
        ]);

        $context = $worker->resolveShiftContextAt('2026-12-29 06:00:00');

        $this->assertSame('2026-12-29', $context['date']);
        $this->assertNull($context['shift_info']);
    }

    public function test_active_open_overnight_attendance_stays_on_yesterday_to_block_duplicate_checkin(): void
    {
        $openAttendance = new Attendance([
            'status' => 'present',
            'check_in' => '2026-12-28 22:00:00',
            'check_out' => null,
        ]);

        $worker = $this->makeWorkerStub(
            ['2026-12-28' => $this->overnightShiftInfo()],
            ['2026-12-28' => true],
            ['2026-12-28' => $openAttendance]
        );

        $context = $worker->resolveShiftContextAt('2026-12-29 01:00:00');

        $this->assertSame('2026-12-28', $context['date']);
    }

    public function test_completed_overnight_attendance_falls_back_to_today(): void
    {
        $closedAttendance = new Attendance([
            'status' => 'present',
            'check_in' => '2026-12-28 22:00:00',
            'check_out' => '2026-12-29 05:00:00',
        ]);

        $worker = $this->makeWorkerStub(
            ['2026-12-28' => $this->overnightShiftInfo()],
            ['2026-12-28' => true],
            ['2026-12-28' => $closedAttendance]
        );

        $context = $worker->resolveShiftContextAt('2026-12-29 05:30:00');

        $this->assertSame('2026-12-29', $context['date']);
    }

    public function test_yesterday_off_day_or_leave_does_not_capture_today_morning(): void
    {
        $worker = $this->makeWorkerStub(
            ['2026-12-28' => $this->overnightShiftInfo(), '2026-12-29' => $this->dayShiftInfo()],
            ['2026-12-28' => false]
        );

        $context = $worker->resolveShiftContextAt('2026-12-29 05:30:00');

        $this->assertSame('2026-12-29', $context['date']);
    }

    public function test_yesterday_day_shift_never_captures_today(): void
    {
        $worker = $this->makeWorkerStub([
            '2026-12-28' => $this->dayShiftInfo(),
        ]);

        $context = $worker->resolveShiftContextAt('2026-12-29 01:00:00');

        $this->assertSame('2026-12-29', $context['date']);
    }
}
