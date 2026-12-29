<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AttendanceDevice extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected $fillable = [
        'serial_number',
        'name',
        'model',
        'location',
        'ip_address',
        'is_active',
        'last_seen_at',
        'last_sync_at',
        'last_attlog_stamp',
        'device_options',
        'notes',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'last_seen_at' => 'datetime',
        'last_sync_at' => 'datetime',
        'device_options' => 'array',
    ];

    public function logs(): HasMany
    {
        return $this->hasMany(AttendanceDeviceLog::class, 'attendance_device_id');
    }

    public function isOnline(): bool
    {
        if (!$this->last_seen_at) {
            return false;
        }

        $thresholdMinutes = (int) config('attendance.adms.online_threshold_minutes', 5);

        return $this->last_seen_at->greaterThanOrEqualTo(now()->subMinutes($thresholdMinutes));
    }
}
