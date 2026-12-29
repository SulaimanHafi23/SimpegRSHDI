<?php

namespace App\Services\Adms;

use App\Models\Attendance;
use App\Models\AttendanceDevice;
use App\Models\AttendanceDeviceLog;
use App\Models\BusinessTrip;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\Worker;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AdmsAttendanceService
{
    /**
     * Parse raw payload table=ATTLOG dari mesin ZKTeco / Solution (X901-S).
     *
     * Format umum per baris (dipisah tab atau spasi):
     * PIN\tYYYY-MM-DD HH:MM:SS\tPunchState\tVerifyMode\tWorkCode\tReserved1\tReserved2
     */
    public function parseAttlogPayload(string $rawBody): array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($rawBody)) ?: [];
        $parsed = [];

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                continue;
            }

            // Abaikan baris metadata non-ATTLOG jika ikut terkirim
            if (str_starts_with(strtoupper($line), 'OPLOG') || str_starts_with(strtoupper($line), 'USER ')) {
                continue;
            }

            $entry = $this->parseSingleAttlogLine($line);
            if ($entry !== null) {
                $parsed[] = $entry;
            }
        }

        usort($parsed, fn (array $a, array $b) => strcmp($a['punched_at'], $b['punched_at']));

        return $parsed;
    }

    private function parseSingleAttlogLine(string $line): ?array
    {
        // Format tab-separated standar ADMS
        if (str_contains($line, "\t")) {
            $parts = array_map('trim', explode("\t", $line));
            $pin = $parts[0] ?? '';
            $timestamp = $parts[1] ?? '';

            $punchedAt = $this->parseTimestamp($timestamp);
            if ($pin === '' || !$punchedAt) {
                return null;
            }

            return [
                'device_pin' => mb_substr($pin, 0, 32),
                'punched_at' => $punchedAt->format('Y-m-d H:i:s'),
                'punch_state' => isset($parts[2]) && $parts[2] !== '' ? mb_substr($parts[2], 0, 16) : null,
                'verify_mode' => isset($parts[3]) && $parts[3] !== '' ? mb_substr($parts[3], 0, 32) : null,
                'work_code' => isset($parts[4]) && $parts[4] !== '' ? mb_substr($parts[4], 0, 32) : null,
                'raw_line' => $line,
            ];
        }

        // Fallback: spasi sebagai pemisah
        if (preg_match('/^(\S+)\s+(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}(?::\d{2})?)(?:\s+(\S+))?(?:\s+(\S+))?(?:\s+(\S+))?/', $line, $m)) {
            $punchedAt = $this->parseTimestamp($m[2]);
            if (!$punchedAt) {
                return null;
            }

            return [
                'device_pin' => mb_substr($m[1], 0, 32),
                'punched_at' => $punchedAt->format('Y-m-d H:i:s'),
                'punch_state' => isset($m[3]) ? mb_substr($m[3], 0, 16) : null,
                'verify_mode' => isset($m[4]) ? mb_substr($m[4], 0, 32) : null,
                'work_code' => isset($m[5]) ? mb_substr($m[5], 0, 32) : null,
                'raw_line' => $line,
            ];
        }

        return null;
    }

    private function parseTimestamp(string $value): ?Carbon
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        foreach (['Y-m-d H:i:s', 'Y-m-d H:i'] as $format) {
            try {
                $dt = Carbon::createFromFormat($format, $value);
                if ($dt !== false) {
                    return $dt;
                }
            } catch (\Throwable $e) {
                // Coba format berikutnya
            }
        }

        return null;
    }

    /**
     * Cari pegawai berdasarkan PIN mesin (prioritas) atau NIP (fallback).
     */
    public function findWorkerByPin(string $pin): ?Worker
    {
        $pin = trim($pin);
        if ($pin === '') {
            return null;
        }

        $worker = Worker::with('department')->where('device_pin', $pin)->first();
        if ($worker) {
            return $worker;
        }

        return Worker::with('department')->where('nip', $pin)->first();
    }

    /**
     * Simpan log mentah dari mesin dan proses menjadi absensi.
     */
    public function ingestAttlogs(AttendanceDevice $device, string $rawBody, ?string $stamp = null): array
    {
        $entries = $this->parseAttlogPayload($rawBody);
        $summary = [
            'received' => count($entries),
            'inserted' => 0,
            'processed' => 0,
            'unmatched' => 0,
            'duplicates' => 0,
            'failed' => 0,
        ];

        foreach ($entries as $entry) {
            $log = AttendanceDeviceLog::firstOrCreate(
                [
                    'serial_number' => $device->serial_number,
                    'device_pin' => $entry['device_pin'],
                    'punched_at' => $entry['punched_at'],
                ],
                [
                    'attendance_device_id' => $device->id,
                    'punch_state' => $entry['punch_state'],
                    'verify_mode' => $entry['verify_mode'],
                    'work_code' => $entry['work_code'],
                    'raw_line' => $entry['raw_line'],
                    'process_status' => AttendanceDeviceLog::STATUS_PENDING,
                ]
            );

            if (!$log->wasRecentlyCreated) {
                $summary['duplicates']++;
                continue;
            }

            $summary['inserted']++;
            $log = $this->processLog($log, $device);

            match ($log->process_status) {
                AttendanceDeviceLog::STATUS_PROCESSED => $summary['processed']++,
                AttendanceDeviceLog::STATUS_UNMATCHED_WORKER => $summary['unmatched']++,
                AttendanceDeviceLog::STATUS_IGNORED_DUPLICATE,
                AttendanceDeviceLog::STATUS_IGNORED_OFFDAY => $summary['duplicates']++,
                default => $summary['failed']++,
            };
        }

        $device->forceFill([
            'last_seen_at' => now(),
            'last_sync_at' => now(),
            'last_attlog_stamp' => $stamp ?: $device->last_attlog_stamp,
        ])->save();

        return $summary;
    }

    /**
     * Proses satu baris AttendanceDeviceLog menjadi check-in atau check-out pada tabel attendances.
     */
    public function processLog(AttendanceDeviceLog $log, ?AttendanceDevice $device = null): AttendanceDeviceLog
    {
        $device = $device ?? $log->device;
        $worker = $this->findWorkerByPin($log->device_pin);

        if (!$worker) {
            return $this->markLog(
                $log,
                AttendanceDeviceLog::STATUS_UNMATCHED_WORKER,
                "Pegawai dengan PIN mesin/NIP '{$log->device_pin}' tidak ditemukan."
            );
        }

        $punchedAt = Carbon::parse($log->punched_at);
        $debounceSeconds = max(0, (int) config('attendance.adms.duplicate_debounce_minutes', 5)) * 60;
        $deviceName = $device?->name ?? $log->serial_number;
        $verifyLabel = $log->verify_mode_label;

        try {
            return DB::transaction(function () use ($log, $device, $worker, $punchedAt, $debounceSeconds, $deviceName, $verifyLabel) {
                // 1. Cek apakah scan ini adalah check-out (atau scan ulang) untuk shift malam kemarin
                $overnightAttendance = $this->findMatchingPreviousOvernightAttendance($worker, $punchedAt, $debounceSeconds);
                if ($overnightAttendance) {
                    return $this->applyPunchToExistingAttendance(
                        $log,
                        $worker,
                        $overnightAttendance,
                        $punchedAt,
                        $debounceSeconds,
                        $device,
                        $deviceName,
                        $verifyLabel
                    );
                }

                // 2. Tentukan tanggal shift aktif (mendukung telat check-in shift malam lewat tengah malam)
                $shiftContext = $worker->resolveShiftContextAt($punchedAt);
                $shiftDate = $shiftContext['date'];

                $existing = Attendance::where('worker_id', $worker->id)
                    ->whereDate('attendance_date', $shiftDate)
                    ->first();

                if ($existing) {
                    return $this->applyPunchToExistingAttendance(
                        $log,
                        $worker,
                        $existing,
                        $punchedAt,
                        $debounceSeconds,
                        $device,
                        $deviceName,
                        $verifyLabel
                    );
                }

                // 3. Cek hari libur / cuti / dinas jika konfigurasi menolak scan di hari libur
                $offReason = $this->detectOffDayReason($worker, $shiftDate);
                if ($offReason !== null && config('attendance.adms.reject_offday_punch', false)) {
                    return $this->markLog(
                        $log,
                        AttendanceDeviceLog::STATUS_IGNORED_OFFDAY,
                        "Scan diabaikan: {$offReason}.",
                        $worker->id
                    );
                }

                // 4. Buat record check-in baru
                $shiftInfo = $shiftContext['shift_info'] ?? $worker->resolveShiftForDate($shiftDate);
                $shift = $shiftInfo['shift'] ?? null;
                $schedule = $shiftInfo['schedule'] ?? null;

                if (!$shift || !$schedule) {
                    return $this->markLog(
                        $log,
                        AttendanceDeviceLog::STATUS_FAILED,
                        "Pegawai belum memiliki jadwal shift aktif pada tanggal {$shiftDate}.",
                        $worker->id
                    );
                }

                $shiftStartDateTime = Carbon::parse($shiftDate . ' ' . $schedule['start_time']);
                $graceTime = $shiftStartDateTime->copy()->addMinutes((int) ($shift->grace_period_minutes ?? 0));
                $isLate = $punchedAt->greaterThan($graceTime);
                $lateMinutes = $isLate ? (int) $shiftStartDateTime->diffInMinutes($punchedAt) : 0;

                $noteLines = ["[MESIN] Check-in via {$deviceName} ({$verifyLabel})"];
                if ($offReason !== null) {
                    $noteLines[] = "[MESIN] Catatan: {$offReason}";
                }

                $attendance = Attendance::create([
                    'worker_id' => $worker->id,
                    'shift_id' => $shift->id,
                    'attendance_date' => $shiftDate,
                    'check_in' => $punchedAt->format('Y-m-d H:i:s'),
                    'distance_check_in' => 0,
                    'check_in_by_admin' => false,
                    'check_in_admin_id' => null,
                    'check_in_device_id' => $device?->id,
                    'check_in_verify_mode' => $log->verify_mode,
                    'status' => 'present',
                    'source' => 'device',
                    'is_late' => $isLate,
                    'late_minutes' => $lateMinutes,
                    'notes' => implode("\n", $noteLines),
                ]);

                return $this->markLog(
                    $log,
                    AttendanceDeviceLog::STATUS_PROCESSED,
                    "Check-in tercatat untuk {$worker->name} ({$shiftDate} {$punchedAt->format('H:i:s')}).",
                    $worker->id,
                    $attendance->id
                );
            });
        } catch (\Throwable $e) {
            Log::error('ADMS processLog error', [
                'log_id' => $log->id,
                'pin' => $log->device_pin,
                'error' => $e->getMessage(),
            ]);

            return $this->markLog(
                $log,
                AttendanceDeviceLog::STATUS_FAILED,
                'Gagal memproses log: ' . $e->getMessage(),
                $worker->id
            );
        }
    }

    /**
     * Proses ulang semua log yang berstatus pending / unmatched_worker / failed.
     */
    public function reprocessPendingLogs(?string $devicePin = null): array
    {
        $query = AttendanceDeviceLog::with('device')
            ->whereIn('process_status', [
                AttendanceDeviceLog::STATUS_PENDING,
                AttendanceDeviceLog::STATUS_UNMATCHED_WORKER,
                AttendanceDeviceLog::STATUS_FAILED,
            ])
            ->orderBy('punched_at');

        if ($devicePin !== null && trim($devicePin) !== '') {
            $query->where('device_pin', trim($devicePin));
        }

        $result = ['total' => 0, 'processed' => 0, 'unmatched' => 0, 'duplicates' => 0, 'failed' => 0];

        foreach ($query->get() as $log) {
            $result['total']++;
            $updated = $this->processLog($log);

            match ($updated->process_status) {
                AttendanceDeviceLog::STATUS_PROCESSED => $result['processed']++,
                AttendanceDeviceLog::STATUS_UNMATCHED_WORKER => $result['unmatched']++,
                AttendanceDeviceLog::STATUS_IGNORED_DUPLICATE,
                AttendanceDeviceLog::STATUS_IGNORED_OFFDAY => $result['duplicates']++,
                default => $result['failed']++,
            };
        }

        return $result;
    }

    /**
     * Cek apakah scan pagi/dini hari adalah check-out (atau duplikat check-out)
     * dari shift malam hari kemarin yang masih dalam jendela check-out.
     */
    private function findMatchingPreviousOvernightAttendance(Worker $worker, Carbon $punchedAt, int $debounceSeconds): ?Attendance
    {
        $yesterday = $punchedAt->copy()->subDay()->format('Y-m-d');
        $prevAttendance = Attendance::with('shift')
            ->where('worker_id', $worker->id)
            ->whereDate('attendance_date', $yesterday)
            ->first();

        if (!$prevAttendance || $prevAttendance->status !== 'present' || !$prevAttendance->shift) {
            return null;
        }

        $schedule = $prevAttendance->shift->getScheduleForDate($prevAttendance->attendance_date);
        if (empty($schedule['is_overnight'])) {
            return null;
        }

        $shiftEnd = Carbon::parse($yesterday . ' ' . $schedule['end_time'])->addDay();
        $windowMinutes = (int) round((float) config('attendance.check_out_window_after_hours', 1.5) * 60);
        $maxCheckoutTime = $shiftEnd->copy()->addMinutes($windowMinutes);

        if ($punchedAt->greaterThan($maxCheckoutTime)) {
            return null;
        }

        // Masih terbuka (belum check-out) -> arahkan ke sesi kemarin
        if (!$prevAttendance->check_out) {
            return $prevAttendance;
        }

        // Sudah check-out, tapi scan dalam jeda debounce dari check-out kemarin -> tangkap sebagai duplikat
        if ($debounceSeconds > 0 && abs($punchedAt->diffInSeconds(Carbon::parse($prevAttendance->check_out))) < $debounceSeconds) {
            return $prevAttendance;
        }

        return null;
    }

    private function applyPunchToExistingAttendance(
        AttendanceDeviceLog $log,
        Worker $worker,
        Attendance $attendance,
        Carbon $punchedAt,
        int $debounceSeconds,
        ?AttendanceDevice $device,
        string $deviceName,
        string $verifyLabel
    ): AttendanceDeviceLog {
        if ($attendance->status !== 'present') {
            return $this->markLog(
                $log,
                AttendanceDeviceLog::STATUS_IGNORED_OFFDAY,
                "Absensi tanggal {$attendance->attendance_date->format('Y-m-d')} sudah berstatus '{$attendance->status}'.",
                $worker->id,
                $attendance->id
            );
        }

        $checkIn = Carbon::parse($attendance->check_in);

        // Debounce terhadap check-in
        if ($debounceSeconds > 0 && abs($punchedAt->diffInSeconds($checkIn)) < $debounceSeconds) {
            return $this->markLog(
                $log,
                AttendanceDeviceLog::STATUS_IGNORED_DUPLICATE,
                "Scan ganda dalam jeda debounce terhadap check-in ({$checkIn->format('H:i:s')}).",
                $worker->id,
                $attendance->id
            );
        }

        // Debounce terhadap check-out yang sudah ada
        if ($attendance->check_out) {
            $checkOut = Carbon::parse($attendance->check_out);
            if ($debounceSeconds > 0 && abs($punchedAt->diffInSeconds($checkOut)) < $debounceSeconds) {
                return $this->markLog(
                    $log,
                    AttendanceDeviceLog::STATUS_IGNORED_DUPLICATE,
                    "Scan ganda dalam jeda debounce terhadap check-out ({$checkOut->format('H:i:s')}).",
                    $worker->id,
                    $attendance->id
                );
            }
        }

        $shift = $attendance->shift;
        $attendanceDateStr = Carbon::parse($attendance->attendance_date)->format('Y-m-d');
        $schedule = $shift ? $shift->getScheduleForDate($attendance->attendance_date) : null;

        // Jika mesin mengirim log tidak berurutan dan scan ini LEBIH AWAL dari check_in
        if ($punchedAt->lessThan($checkIn)) {
            $oldCheckIn = $checkIn;
            $update = [
                'check_in' => $punchedAt->format('Y-m-d H:i:s'),
                'check_in_device_id' => $device?->id ?? $attendance->check_in_device_id,
                'check_in_verify_mode' => $log->verify_mode ?? $attendance->check_in_verify_mode,
            ];

            if ($shift && $schedule) {
                $shiftStart = Carbon::parse($attendanceDateStr . ' ' . $schedule['start_time']);
                $graceTime = $shiftStart->copy()->addMinutes((int) ($shift->grace_period_minutes ?? 0));
                $isLate = $punchedAt->greaterThan($graceTime);
                $update['is_late'] = $isLate;
                $update['late_minutes'] = $isLate ? (int) $shiftStart->diffInMinutes($punchedAt) : 0;
            }

            // Geser check_in lama menjadi check_out jika belum ada check_out
            if (!$attendance->check_out) {
                $earlyInfo = $this->calculateEarlyLeave($attendanceDateStr, $schedule, $oldCheckIn);
                $update['check_out'] = $oldCheckIn->format('Y-m-d H:i:s');
                $update['distance_check_out'] = 0;
                $update['is_early_leave'] = $earlyInfo['is_early_leave'];
                $update['early_leave_minutes'] = $earlyInfo['early_leave_minutes'];
            }

            $attendance->update($update);

            return $this->markLog(
                $log,
                AttendanceDeviceLog::STATUS_PROCESSED,
                "Check-in diperbarui ke waktu lebih awal ({$punchedAt->format('H:i:s')}).",
                $worker->id,
                $attendance->id
            );
        }

        // Scan berada di antara check_in dan check_out yang sudah tercatat -> abaikan
        if ($attendance->check_out && $punchedAt->lessThan(Carbon::parse($attendance->check_out))) {
            return $this->markLog(
                $log,
                AttendanceDeviceLog::STATUS_IGNORED_DUPLICATE,
                'Scan berada di antara waktu check-in dan check-out yang sudah tercatat.',
                $worker->id,
                $attendance->id
            );
        }

        // Catat atau perbarui check-out (aturan first-in / last-out)
        $earlyInfo = $this->calculateEarlyLeave($attendanceDateStr, $schedule, $punchedAt);
        $noteLine = "[MESIN] Check-out via {$deviceName} ({$verifyLabel}) pada {$punchedAt->format('H:i')}";
        $notes = trim((string) $attendance->notes);
        $notes = $notes !== '' ? $notes . "\n" . $noteLine : $noteLine;

        $attendance->update([
            'check_out' => $punchedAt->format('Y-m-d H:i:s'),
            'distance_check_out' => 0,
            'check_out_by_admin' => false,
            'check_out_admin_id' => null,
            'check_out_device_id' => $device?->id,
            'check_out_verify_mode' => $log->verify_mode,
            'is_early_leave' => $earlyInfo['is_early_leave'],
            'early_leave_minutes' => $earlyInfo['early_leave_minutes'],
            'notes' => $notes,
        ]);

        return $this->markLog(
            $log,
            AttendanceDeviceLog::STATUS_PROCESSED,
            "Check-out tercatat untuk {$worker->name} ({$attendanceDateStr}, pulang {$punchedAt->format('H:i:s')}).",
            $worker->id,
            $attendance->id
        );
    }

    private function calculateEarlyLeave(string $attendanceDateStr, ?array $schedule, Carbon $checkOutTime): array
    {
        if (!$schedule || empty($schedule['start_time']) || empty($schedule['end_time'])) {
            return ['is_early_leave' => false, 'early_leave_minutes' => 0];
        }

        $shiftStart = Carbon::parse($attendanceDateStr . ' ' . $schedule['start_time']);
        $shiftEnd = Carbon::parse($attendanceDateStr . ' ' . $schedule['end_time']);
        if (!empty($schedule['is_overnight']) && $shiftEnd->lessThanOrEqualTo($shiftStart)) {
            $shiftEnd->addDay();
        }

        $isEarly = $checkOutTime->lessThan($shiftEnd);

        return [
            'is_early_leave' => $isEarly,
            'early_leave_minutes' => $isEarly ? (int) $checkOutTime->diffInMinutes($shiftEnd) : 0,
        ];
    }

    private function detectOffDayReason(Worker $worker, string $dateStr): ?string
    {
        $date = Carbon::parse($dateStr);

        if ($worker->isOffDay($date)) {
            return 'Hari libur pola shift pegawai';
        }

        $holiday = Holiday::where('is_national', true)->whereDate('date', $dateStr)->first();
        if ($holiday && !($worker->department?->requires_holiday_attendance ?? false)) {
            return 'Libur nasional: ' . $holiday->name;
        }

        $leave = LeaveRequest::where('worker_id', $worker->id)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $dateStr)
            ->whereDate('end_date', '>=', $dateStr)
            ->first();
        if ($leave) {
            return 'Sedang cuti yang disetujui';
        }

        $trip = BusinessTrip::where('worker_id', $worker->id)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $dateStr)
            ->whereDate('end_date', '>=', $dateStr)
            ->first();
        if ($trip) {
            return 'Sedang perjalanan dinas';
        }

        return null;
    }

    private function markLog(
        AttendanceDeviceLog $log,
        string $status,
        string $message,
        ?string $workerId = null,
        ?string $attendanceId = null
    ): AttendanceDeviceLog {
        $log->forceFill([
            'worker_id' => $workerId ?? $log->worker_id,
            'attendance_id' => $attendanceId ?? $log->attendance_id,
            'process_status' => $status,
            'process_message' => $message,
            'processed_at' => now(),
        ])->save();

        return $log;
    }
}
