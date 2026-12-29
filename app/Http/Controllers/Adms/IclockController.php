<?php

namespace App\Http\Controllers\Adms;

use App\Http\Controllers\Controller;
use App\Models\AttendanceDevice;
use App\Services\Adms\AdmsAttendanceService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class IclockController extends Controller
{
    public function __construct(
        private readonly AdmsAttendanceService $admsService
    ) {
    }

    /**
     * GET /iclock/cdata
     * Handshake & pengiriman konfigurasi ke mesin ZKTeco / Solution X901-S.
     */
    public function handshake(Request $request): Response
    {
        $sn = $this->extractSerialNumber($request);
        if ($sn === '') {
            return $this->plainText('ERROR: Missing SN', 400);
        }

        $device = $this->findOrAutoRegisterDevice($sn, $request);
        if (!$device) {
            Log::warning('ADMS handshake rejected: unregistered SN', ['sn' => $sn, 'ip' => $request->ip()]);

            return $this->plainText('ERROR: Device not registered', 403);
        }

        if (!$device->is_active) {
            Log::info('ADMS handshake from inactive device', ['sn' => $sn, 'ip' => $request->ip()]);

            return $this->plainText('OK');
        }

        $stamp = $device->last_attlog_stamp ?: 'None';
        $delay = (int) config('attendance.adms.delay_seconds', 10);
        $errorDelay = (int) config('attendance.adms.error_delay_seconds', 30);
        $timezone = (int) config('attendance.adms.timezone_offset', 8);

        $lines = [
            "GET OPTION FROM: {$sn}",
            "ATTLOGStamp={$stamp}",
            'OPERLOGStamp=9999',
            'ATTPHOTOStamp=None',
            "ErrorDelay={$errorDelay}",
            "Delay={$delay}",
            'TransTimes=00:00;14:05',
            'TransInterval=1',
            "TransFlag=TransData AttLog\tOpLog",
            "TimeZone={$timezone}",
            'Realtime=1',
            'Encrypt=0',
        ];

        return $this->plainText(implode("\n", $lines) . "\n");
    }

    /**
     * POST /iclock/cdata
     * Menerima unggahan data absensi (table=ATTLOG) maupun log operasional (OPERLOG/USER).
     */
    public function receive(Request $request): Response
    {
        $sn = $this->extractSerialNumber($request);
        if ($sn === '') {
            return $this->plainText('ERROR: Missing SN', 400);
        }

        $device = $this->findOrAutoRegisterDevice($sn, $request);
        if (!$device || !$device->is_active) {
            Log::warning('ADMS upload rejected: device not registered or inactive', [
                'sn' => $sn,
                'ip' => $request->ip(),
                'table' => $request->query('table'),
            ]);

            return $this->plainText('ERROR: Device not active', 403);
        }

        $table = strtoupper(trim((string) $request->query('table', '')));
        $stamp = $request->query('Stamp') ?? $request->query('stamp');
        $rawBody = (string) $request->getContent();

        if ($table === 'ATTLOG') {
            $summary = $this->admsService->ingestAttlogs($device, $rawBody, is_string($stamp) ? $stamp : null);

            Log::info('ADMS ATTLOG ingested', [
                'sn' => $sn,
                'device' => $device->name,
                'summary' => $summary,
            ]);

            return $this->plainText($summary['received'] > 0 ? 'OK:' . $summary['received'] : 'OK');
        }

        // Table lain (OPERLOG, USER, BIODATA, dll.) dicatat heartbeat-nya dan dijawab OK
        $device->forceFill([
            'last_seen_at' => now(),
            'ip_address' => $request->ip(),
        ])->save();

        Log::info('ADMS non-ATTLOG payload received', [
            'sn' => $sn,
            'table' => $table ?: 'UNKNOWN',
            'bytes' => strlen($rawBody),
        ]);

        return $this->plainText('OK');
    }

    /**
     * GET /iclock/getrequest
     * Polling heartbeat berkala dari mesin.
     */
    public function getRequest(Request $request): Response
    {
        $sn = $this->extractSerialNumber($request);
        if ($sn !== '') {
            $this->findOrAutoRegisterDevice($sn, $request);
        }

        return $this->plainText('OK');
    }

    /**
     * POST /iclock/devicecmd
     * Konfirmasi eksekusi perintah dari mesin.
     */
    public function deviceCmd(Request $request): Response
    {
        $sn = $this->extractSerialNumber($request);
        if ($sn !== '') {
            $this->findOrAutoRegisterDevice($sn, $request);
        }

        return $this->plainText('OK');
    }

    private function extractSerialNumber(Request $request): string
    {
        return trim((string) ($request->query('SN') ?? $request->query('sn') ?? ''));
    }

    private function findOrAutoRegisterDevice(string $sn, Request $request): ?AttendanceDevice
    {
        $device = AttendanceDevice::withTrashed()->where('serial_number', $sn)->first();

        if ($device) {
            if ($device->trashed()) {
                return null;
            }

            $options = is_array($device->device_options) ? $device->device_options : [];
            $incomingQuery = $request->query();
            if (!empty($incomingQuery)) {
                $options = array_merge($options, array_filter($incomingQuery, fn ($v) => is_scalar($v)));
            }

            $device->forceFill([
                'ip_address' => $request->ip(),
                'last_seen_at' => now(),
                'device_options' => $options,
            ])->save();

            return $device;
        }

        if (!config('attendance.adms.auto_register_inactive', true)) {
            return null;
        }

        return AttendanceDevice::create([
            'serial_number' => $sn,
            'name' => 'Mesin Baru (' . $sn . ')',
            'model' => 'X901-S',
            'ip_address' => $request->ip(),
            'is_active' => false,
            'last_seen_at' => now(),
            'device_options' => array_filter($request->query(), fn ($v) => is_scalar($v)),
            'notes' => 'Terdeteksi otomatis melalui handshake ADMS. Aktifkan secara manual untuk mulai memproses absensi.',
        ]);
    }

    private function plainText(string $content, int $status = 200): Response
    {
        return response($content, $status)->header('Content-Type', 'text/plain; charset=utf-8');
    }
}
