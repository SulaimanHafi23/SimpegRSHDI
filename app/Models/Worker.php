<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Carbon\Carbon;
use App\Traits\Auditable;

class Worker extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected $auditExclude = ['photo_url'];

    protected $fillable = [
        'nip',
        'device_pin',
        'name',
        'email',
        'phone_number',
        'address',
        'birth_date',
        'birth_place',
        'gender',
        'religion',
        'department_id',
        'shift_id',
        'hire_date',
        'resign_date',
        'employment_status',
        'status',
        'photo_url',
    ];

    protected $casts = [
        'birth_date' => 'date',
        'hire_date' => 'date',
        'resign_date' => 'date',
        'gender' => 'string',
        'religion' => 'string',
    ];

    // Relationships
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    public function workerShifts(): HasMany
    {
        return $this->hasMany(WorkerShift::class);
    }

    public function shiftOverrides(): HasMany
    {
        return $this->hasMany(ShiftOverride::class);
    }

    public function shiftHistories(): HasMany
    {
        return $this->hasMany(WorkerShiftHistory::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function workerDocuments(): HasMany
    {
        return $this->hasMany(WorkerDocument::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function shiftSwapRequestsAsRequester(): HasMany
    {
        return $this->hasMany(ShiftSwapRequest::class, 'requester_id');
    }

    public function shiftSwapRequestsAsTarget(): HasMany
    {
        return $this->hasMany(ShiftSwapRequest::class, 'target_worker_id');
    }

    public function offDays(): HasMany
    {
        return $this->hasMany(WorkerOffDay::class);
    }

    public function deviceLogs(): HasMany
    {
        return $this->hasMany(AttendanceDeviceLog::class);
    }

    /**
     * Get active worker shift
     */
    public function activeWorkerShift(): HasOne
    {
        return $this->hasOne(WorkerShift::class)
            ->where('is_active', true)
            ->where('effective_from', '<=', now())
            ->where(function ($query) {
                $query->whereNull('effective_until')
                    ->orWhere('effective_until', '>=', now());
            })
            ->latestOfMany();
    }

    /**
     * Get shift for specific date
     * Note: Consider off-days (exceptions + patterns) before returning shift
     * For overnight shifts: off-day check only affects CHECK-IN date,
     * allowing check-out on off-day if shift started previous day
     */
    public function getShiftForDate(\DateTime $date): ?string
    {
        // Check if this date is an off-day
        // For check-in: reject if off-day
        if ($this->isOffDay($date)) {
            return null;
        }

        // Check override first
        $override = $this->shiftOverrides()
            ->where('override_date', $date->format('Y-m-d'))
            ->first();

        if ($override) {
            return $override->shift_id;
        }

        // Get active worker shift
        $workerShift = $this->workerShifts()
            ->where('is_active', true)
            ->where('effective_from', '<=', $date->format('Y-m-d'))
            ->where(function ($query) use ($date) {
                $query->whereNull('effective_until')
                    ->orWhere('effective_until', '>=', $date->format('Y-m-d'));
            })
            ->first();

        return $workerShift?->getShiftForDate($date);
    }

    /**
     * Check if date is an off-day (exception or pattern-based)
     */
    public function isOffDay(\DateTime $date): bool
    {
        return WorkerOffDay::isOffDay($this->id, $date);
    }

    /**
     * Check if worker can check-out on date (allow if shift started previous day)
     * Used for overnight shift handling
     */
    public function canCheckOutOnDate(\DateTime $checkOutDate, \DateTime $checkInDate): bool
    {
        // If check-out date is off-day but check-in was on previous day, allow
        if ($this->isOffDay($checkOutDate) && $checkInDate->format('Y-m-d') !== $checkOutDate->format('Y-m-d')) {
            return true;
        }

        return false;
    }

    /**
     * Get current shift for today
     */
    public function getCurrentShift(): ?Shift
    {
        $today = now();

        // Check override first
        $override = $this->shiftOverrides()
            ->where('override_date', $today->format('Y-m-d'))
            ->with('shift')
            ->first();

        if ($override && $override->shift) {
            return $override->shift;
        }

        // Get active worker shift
        $workerShift = $this->workerShifts()
            ->where('is_active', true)
            ->where('effective_from', '<=', $today->format('Y-m-d'))
            ->where(function ($query) use ($today) {
                $query->whereNull('effective_until')
                    ->orWhere('effective_until', '>=', $today->format('Y-m-d'));
            })
            ->with('shift')
            ->first();

        if ($workerShift && $workerShift->shift) {
            return $workerShift->shift;
        }

        // Fallback to default shift
        return $this->shift;
    }

    /**
     * Tentukan tanggal shift (business date) untuk suatu waktu.
     *
     * Jika kemarin adalah hari kerja dengan shift malam (lintas hari) yang belum
     * berakhir pada waktu tersebut, dan sesi kemarin belum selesai (belum check-in
     * atau masih aktif belum check-out), maka tanggal shift adalah kemarin.
     * Selain itu, tanggal shift adalah tanggal dari waktu tersebut.
     */
    public function resolveShiftContextAt($at): array
    {
        $at = $at instanceof Carbon ? $at->copy() : Carbon::parse($at);
        $today = $at->format('Y-m-d');
        $yesterdayCarbon = $at->copy()->subDay()->startOfDay();
        $yesterday = $yesterdayCarbon->format('Y-m-d');

        $prev = $this->resolveShiftForDate($yesterday);
        $prevSchedule = $prev['schedule'] ?? null;

        if (is_array($prevSchedule) && !empty($prevSchedule['is_overnight']) && !empty($prevSchedule['end_time'])) {
            $prevShiftEnd = Carbon::parse($today . ' ' . $prevSchedule['end_time']);

            if ($at->lessThan($prevShiftEnd) && $this->isWorkDayForOvernightContext($yesterdayCarbon)) {
                $prevAttendance = $this->findAttendanceForDate($yesterday);

                // Masih dianggap konteks shift kemarin jika belum check-in sama sekali,
                // atau masih aktif (status present dan belum check-out).
                $prevStillOpen = !$prevAttendance
                    || ($prevAttendance->status === 'present' && !$prevAttendance->check_out);

                if ($prevStillOpen) {
                    return ['date' => $yesterday, 'shift_info' => $prev];
                }
            }
        }

        return ['date' => $today, 'shift_info' => null];
    }

    protected function findAttendanceForDate(string $date): ?Attendance
    {
        return Attendance::where('worker_id', $this->id)
            ->whereDate('attendance_date', $date)
            ->first();
    }

    /**
     * Pastikan tanggal kemarin benar-benar hari kerja (bukan off-day, libur nasional,
     * cuti disetujui, atau perjalanan dinas disetujui).
     */
    protected function isWorkDayForOvernightContext(Carbon $date): bool
    {
        if ($this->isOffDay($date)) {
            return false;
        }

        $dateStr = $date->format('Y-m-d');

        $isHoliday = Holiday::where('is_national', true)
            ->whereDate('date', $dateStr)
            ->exists();
        if ($isHoliday) {
            $deptRequires = (bool) ($this->department?->requires_holiday_attendance ?? false);
            if (!$deptRequires) {
                return false;
            }
        }

        $onLeave = LeaveRequest::where('worker_id', $this->id)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $dateStr)
            ->whereDate('end_date', '>=', $dateStr)
            ->exists();
        if ($onLeave) {
            return false;
        }

        $onTrip = BusinessTrip::where('worker_id', $this->id)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $dateStr)
            ->whereDate('end_date', '>=', $dateStr)
            ->exists();
        if ($onTrip) {
            return false;
        }

        return true;
    }

    /**
     * Resolve effective shift for a specific date.
     *
     * Priority:
     * 1) Shift override on that date (including executed shift swap override)
     * 2) Active worker shift assignment on that date
     * 3) Default worker shift
     */
    public function resolveShiftForDate($date): array
    {
        $dateObj = $date instanceof Carbon ? $date->copy() : Carbon::parse($date);
        $dateStr = $dateObj->format('Y-m-d');

        $override = $this->shiftOverrides()
            ->whereDate('override_date', $dateStr)
            ->with([
                'shift',
                'shiftSwapRequest.requester',
                'shiftSwapRequest.targetWorker',
            ])
            ->first();

        if ($override && $override->shift) {
            $swapRequest = $override->shiftSwapRequest;
            $swapWithName = null;

            if ($swapRequest) {
                $swapWithName = $swapRequest->requester_id === $this->id
                    ? optional($swapRequest->targetWorker)->name
                    : optional($swapRequest->requester)->name;
            }

            return [
                'shift' => $override->shift,
                'worker_shift_id' => null, // Overrides don't have a worker_shift_id
                'schedule' => $override->shift->getScheduleForDate($dateObj),
                'source' => $override->shift_swap_request_id ? 'shift_swap' : 'override',
                'override' => $override,
                'swap_request' => $swapRequest,
                'swap_with_name' => $swapWithName,
            ];
        }

        $workerShift = $this->workerShifts()
            ->where('is_active', true)
            ->where('effective_from', '<=', $dateStr)
            ->where(function ($query) use ($dateStr) {
                $query->whereNull('effective_until')
                    ->orWhere('effective_until', '>=', $dateStr);
            })
            ->with('shift')
            ->orderByDesc('effective_from')
            ->first();

        if ($workerShift && $workerShift->shift) {
            return [
                'shift' => $workerShift->shift,
                'worker_shift_id' => $workerShift->id,
                'schedule' => $workerShift->shift->getScheduleForDate($dateObj),
                'source' => 'worker_shift',
                'override' => null,
                'swap_request' => null,
                'swap_with_name' => null,
            ];
        }

        if ($this->shift) {
            return [
                'shift' => $this->shift,
                'worker_shift_id' => null,
                'schedule' => $this->shift->getScheduleForDate($dateObj),
                'source' => 'default_shift',
                'override' => null,
                'swap_request' => null,
                'swap_with_name' => null,
            ];
        }

        return [
            'shift' => null,
            'worker_shift_id' => null,
            'schedule' => null,
            'source' => 'none',
            'override' => null,
            'swap_request' => null,
            'swap_with_name' => null,
        ];
    }
}
