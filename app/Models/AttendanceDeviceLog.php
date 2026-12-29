<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceDeviceLog extends Model
{
    use HasFactory, HasUuids;

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSED = 'processed';
    public const STATUS_UNMATCHED_WORKER = 'unmatched_worker';
    public const STATUS_IGNORED_DUPLICATE = 'ignored_duplicate';
    public const STATUS_IGNORED_OFFDAY = 'ignored_offday';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'attendance_device_id',
        'serial_number',
        'worker_id',
        'attendance_id',
        'device_pin',
        'punched_at',
        'punch_state',
        'verify_mode',
        'work_code',
        'raw_line',
        'process_status',
        'process_message',
        'processed_at',
    ];

    protected $casts = [
        'punched_at' => 'datetime',
        'processed_at' => 'datetime',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(AttendanceDevice::class, 'attendance_device_id');
    }

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }

    public function getVerifyModeLabelAttribute(): string
    {
        return match ((string) $this->verify_mode) {
            '0', '3' => 'Kata Sandi / PIN',
            '1' => 'Sidik Jari',
            '2', '4' => 'Kartu',
            '15' => 'Wajah',
            '25' => 'Telapak Tangan',
            default => $this->verify_mode !== null && $this->verify_mode !== ''
                ? 'Kode ' . $this->verify_mode
                : '-',
        };
    }

    public function getPunchStateLabelAttribute(): string
    {
        return match ((string) $this->punch_state) {
            '0' => 'Masuk',
            '1' => 'Keluar',
            '2' => 'Istirahat Keluar',
            '3' => 'Istirahat Masuk',
            '4' => 'Lembur Masuk',
            '5' => 'Lembur Keluar',
            default => $this->punch_state !== null && $this->punch_state !== ''
                ? 'Status ' . $this->punch_state
                : '-',
        };
    }

    public function getStatusBadgeAttribute(): array
    {
        return match ($this->process_status) {
            self::STATUS_PROCESSED => ['label' => 'Diproses', 'class' => 'bg-green-100 text-green-800'],
            self::STATUS_UNMATCHED_WORKER => ['label' => 'PIN Belum Cocok', 'class' => 'bg-amber-100 text-amber-800'],
            self::STATUS_IGNORED_DUPLICATE => ['label' => 'Duplikat Diabaikan', 'class' => 'bg-gray-100 text-gray-700'],
            self::STATUS_IGNORED_OFFDAY => ['label' => 'Hari Libur/Cuti', 'class' => 'bg-blue-100 text-blue-800'],
            self::STATUS_FAILED => ['label' => 'Gagal', 'class' => 'bg-red-100 text-red-800'],
            default => ['label' => 'Menunggu', 'class' => 'bg-yellow-100 text-yellow-800'],
        };
    }
}
