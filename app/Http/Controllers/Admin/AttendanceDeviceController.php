<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttendanceDevice;
use App\Models\AttendanceDeviceLog;
use App\Models\Worker;
use App\Services\Adms\AdmsAttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AttendanceDeviceController extends Controller
{
    public function __construct(
        private readonly AdmsAttendanceService $admsService
    ) {
        $this->middleware(['auth', 'permission:attendance.manage']);
    }

    public function index()
    {
        $devices = AttendanceDevice::withCount('logs')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        $stats = [
            'total_devices' => $devices->count(),
            'active_devices' => $devices->where('is_active', true)->count(),
            'online_devices' => $devices->filter(fn (AttendanceDevice $d) => $d->isOnline())->count(),
            'logs_today' => AttendanceDeviceLog::whereDate('punched_at', today())->count(),
            'unmatched_logs' => AttendanceDeviceLog::where('process_status', AttendanceDeviceLog::STATUS_UNMATCHED_WORKER)->count(),
            'workers_without_pin' => Worker::where('status', 'active')->whereNull('device_pin')->count(),
        ];

        $workers = Worker::with('department')
            ->where('status', 'active')
            ->orderByRaw('CASE WHEN device_pin IS NULL THEN 1 ELSE 0 END')
            ->orderBy('name')
            ->get(['id', 'nip', 'device_pin', 'name', 'department_id']);

        return view('admin.attendance-devices.index', compact('devices', 'stats', 'workers'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'serial_number' => ['required', 'string', 'max:64', Rule::unique('attendance_devices', 'serial_number')],
            'name' => ['required', 'string', 'max:120'],
            'model' => ['nullable', 'string', 'max:64'],
            'location' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'serial_number.required' => 'Nomor seri (SN) mesin wajib diisi.',
            'serial_number.unique' => 'Nomor seri (SN) mesin sudah terdaftar.',
            'name.required' => 'Nama mesin wajib diisi.',
        ]);

        AttendanceDevice::create([
            'serial_number' => trim($validated['serial_number']),
            'name' => trim($validated['name']),
            'model' => trim((string) ($validated['model'] ?? '')) ?: 'X901-S',
            'location' => $validated['location'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('admin.attendance-devices.index')
            ->with('success', 'Mesin absensi berhasil ditambahkan.');
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $device = AttendanceDevice::findOrFail($id);

        $validated = $request->validate([
            'serial_number' => ['required', 'string', 'max:64', Rule::unique('attendance_devices', 'serial_number')->ignore($device->id)],
            'name' => ['required', 'string', 'max:120'],
            'model' => ['nullable', 'string', 'max:64'],
            'location' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'serial_number.required' => 'Nomor seri (SN) mesin wajib diisi.',
            'serial_number.unique' => 'Nomor seri (SN) mesin sudah digunakan mesin lain.',
            'name.required' => 'Nama mesin wajib diisi.',
        ]);

        $device->update([
            'serial_number' => trim($validated['serial_number']),
            'name' => trim($validated['name']),
            'model' => trim((string) ($validated['model'] ?? '')) ?: 'X901-S',
            'location' => $validated['location'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()
            ->route('admin.attendance-devices.index')
            ->with('success', 'Data mesin absensi berhasil diperbarui.');
    }

    public function toggle(string $id): RedirectResponse
    {
        $device = AttendanceDevice::findOrFail($id);
        $device->update(['is_active' => !$device->is_active]);

        $statusText = $device->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('admin.attendance-devices.index')
            ->with('success', "Mesin {$device->name} berhasil {$statusText}.");
    }

    public function destroy(string $id): RedirectResponse
    {
        $device = AttendanceDevice::findOrFail($id);
        $name = $device->name;
        $device->delete();

        return redirect()
            ->route('admin.attendance-devices.index')
            ->with('success', "Mesin {$name} berhasil dihapus.");
    }

    public function logs(Request $request)
    {
        $query = AttendanceDeviceLog::with(['device', 'worker', 'attendance'])
            ->orderByDesc('punched_at')
            ->orderByDesc('created_at');

        if ($request->filled('device_id')) {
            $query->where('attendance_device_id', $request->input('device_id'));
        }

        if ($request->filled('status')) {
            $query->where('process_status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('device_pin', 'like', "%{$search}%")
                    ->orWhere('serial_number', 'like', "%{$search}%")
                    ->orWhereHas('worker', fn ($wq) => $wq->where('name', 'like', "%{$search}%")->orWhere('nip', 'like', "%{$search}%"));
            });
        }

        $logs = $query->paginate(25)->withQueryString();
        $devices = AttendanceDevice::orderBy('name')->get(['id', 'name', 'serial_number']);

        $statusCounts = [
            'all' => AttendanceDeviceLog::count(),
            'processed' => AttendanceDeviceLog::where('process_status', AttendanceDeviceLog::STATUS_PROCESSED)->count(),
            'unmatched_worker' => AttendanceDeviceLog::where('process_status', AttendanceDeviceLog::STATUS_UNMATCHED_WORKER)->count(),
            'ignored_duplicate' => AttendanceDeviceLog::where('process_status', AttendanceDeviceLog::STATUS_IGNORED_DUPLICATE)->count(),
            'failed' => AttendanceDeviceLog::where('process_status', AttendanceDeviceLog::STATUS_FAILED)->count(),
        ];

        return view('admin.attendance-devices.logs', compact('logs', 'devices', 'statusCounts'));
    }

    public function reprocess(Request $request): RedirectResponse
    {
        $pin = $request->input('device_pin');
        $result = $this->admsService->reprocessPendingLogs(is_string($pin) ? $pin : null);

        return redirect()
            ->back()
            ->with(
                'success',
                "Proses ulang selesai: {$result['processed']} diproses, {$result['unmatched']} PIN belum cocok, {$result['duplicates']} duplikat, {$result['failed']} gagal (dari {$result['total']} log)."
            );
    }

    public function generatePins(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'mode' => ['required', Rule::in(['sequence', 'nip'])],
        ]);

        $mode = $validated['mode'];
        $assigned = 0;
        $skipped = 0;

        DB::transaction(function () use ($mode, &$assigned, &$skipped) {
            $existingPins = Worker::whereNotNull('device_pin')->pluck('device_pin')->all();
            $usedMap = array_flip($existingPins);

            $nextSeq = 1;
            foreach ($existingPins as $pin) {
                if (ctype_digit((string) $pin)) {
                    $nextSeq = max($nextSeq, ((int) $pin) + 1);
                }
            }

            $workers = Worker::where('status', 'active')
                ->whereNull('device_pin')
                ->orderBy('nip')
                ->orderBy('name')
                ->get();

            foreach ($workers as $worker) {
                if ($mode === 'nip') {
                    $candidate = preg_replace('/\D+/', '', (string) $worker->nip) ?: trim((string) $worker->nip);
                    $candidate = mb_substr($candidate, 0, 32);

                    if ($candidate === '' || isset($usedMap[$candidate])) {
                        $skipped++;
                        continue;
                    }
                } else {
                    while (isset($usedMap[(string) $nextSeq])) {
                        $nextSeq++;
                    }
                    $candidate = (string) $nextSeq;
                    $nextSeq++;
                }

                $worker->update(['device_pin' => $candidate]);
                $usedMap[$candidate] = true;
                $assigned++;
            }
        });

        $msg = "Berhasil menetapkan PIN mesin untuk {$assigned} pegawai.";
        if ($skipped > 0) {
            $msg .= " {$skipped} pegawai dilewati karena NIP kosong/bentrok.";
        }

        return redirect()
            ->route('admin.attendance-devices.index')
            ->with('success', $msg);
    }

    public function simulate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'device_id' => ['required', 'uuid', 'exists:attendance_devices,id'],
            'device_pin' => ['required', 'string', 'max:32'],
            'punched_at' => ['required', 'date'],
            'verify_mode' => ['nullable', 'string', 'max:16'],
            'punch_state' => ['nullable', 'string', 'max:16'],
        ], [
            'device_id.required' => 'Pilih mesin terlebih dahulu.',
            'device_pin.required' => 'PIN pegawai wajib diisi.',
            'punched_at.required' => 'Waktu scan wajib diisi.',
        ]);

        $device = AttendanceDevice::findOrFail($validated['device_id']);
        if (!$device->is_active) {
            return redirect()
                ->back()
                ->with('error', "Mesin {$device->name} sedang nonaktif. Aktifkan terlebih dahulu untuk simulasi.");
        }

        $timestamp = \Carbon\Carbon::parse($validated['punched_at'])->format('Y-m-d H:i:s');
        $state = $validated['punch_state'] ?? '0';
        $verify = $validated['verify_mode'] ?? '15';
        $rawLine = sprintf("%s\t%s\t%s\t%s\t0\t0", trim($validated['device_pin']), $timestamp, $state, $verify);

        $summary = $this->admsService->ingestAttlogs($device, $rawLine);

        return redirect()
            ->route('admin.attendance-devices.logs')
            ->with(
                'success',
                "Simulasi push ADMS selesai: {$summary['processed']} diproses, {$summary['unmatched']} belum cocok, {$summary['duplicates']} duplikat, {$summary['failed']} gagal."
            );
    }
}
