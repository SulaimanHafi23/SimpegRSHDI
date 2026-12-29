@extends('layouts.admin')

@section('title', 'Log Mesin Absensi (ADMS)')

@section('content')
<div class="space-y-6">
    <x-page-header
        title="Log Push Mesin Absensi (ADMS)"
        description="Riwayat mentah setiap scan sidik jari, wajah, atau telapak tangan yang dikirim mesin absensi."
        icon="fas fa-stream">
        <x-slot:actions>
            <div class="flex flex-wrap gap-2">
                <form action="{{ route('admin.attendance-devices.logs.reprocess') }}" method="POST" class="inline">
                    @csrf
                    <button type="submit"
                            class="inline-flex items-center px-4 py-2 bg-amber-500 hover:bg-amber-600 text-white text-sm font-semibold rounded-lg transition">
                        <i class="fas fa-sync-alt mr-2"></i>
                        Proses Ulang Log Pending/Belum Cocok
                    </button>
                </form>
                <a href="{{ route('admin.attendance-devices.index') }}"
                   class="inline-flex items-center px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-800 text-sm font-semibold rounded-lg transition">
                    <i class="fas fa-arrow-left mr-2"></i>
                    Kembali ke Daftar Mesin
                </a>
            </div>
        </x-slot:actions>
    </x-page-header>

    @if(session('success'))
        <div class="bg-green-50 border border-green-200 text-green-800 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
            <i class="fas fa-check-circle text-green-600"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    {{-- Filter --}}
    <x-card>
        <form method="GET" action="{{ route('admin.attendance-devices.logs') }}" class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Mesin</label>
                <select name="device_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <option value="">Semua Mesin</option>
                    @foreach($devices as $d)
                        <option value="{{ $d->id }}" {{ request('device_id') == $d->id ? 'selected' : '' }}>
                            {{ $d->name }} ({{ $d->serial_number }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Status Proses</label>
                <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <option value="">Semua ({{ $statusCounts['all'] }})</option>
                    <option value="processed" {{ request('status') === 'processed' ? 'selected' : '' }}>Diproses ({{ $statusCounts['processed'] }})</option>
                    <option value="unmatched_worker" {{ request('status') === 'unmatched_worker' ? 'selected' : '' }}>PIN Belum Cocok ({{ $statusCounts['unmatched_worker'] }})</option>
                    <option value="ignored_duplicate" {{ request('status') === 'ignored_duplicate' ? 'selected' : '' }}>Duplikat ({{ $statusCounts['ignored_duplicate'] }})</option>
                    <option value="failed" {{ request('status') === 'failed' ? 'selected' : '' }}>Gagal ({{ $statusCounts['failed'] }})</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Cari PIN / Nama / SN</label>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Ketik PIN, nama pegawai, atau SN..."
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-semibold rounded-lg">
                    <i class="fas fa-filter mr-1"></i>Filter
                </button>
                <a href="{{ route('admin.attendance-devices.logs') }}" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm rounded-lg">
                    Reset
                </a>
            </div>
        </form>
    </x-card>

    {{-- Tabel Log --}}
    <x-card>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left font-semibold text-gray-600">Waktu Scan</th>
                        <th class="px-4 py-3 text-left font-semibold text-gray-600">Mesin</th>
                        <th class="px-4 py-3 text-left font-semibold text-gray-600">PIN &amp; Pegawai</th>
                        <th class="px-4 py-3 text-left font-semibold text-gray-600">Verifikasi</th>
                        <th class="px-4 py-3 text-left font-semibold text-gray-600">Status &amp; Keterangan</th>
                        <th class="px-4 py-3 text-right font-semibold text-gray-600">Absensi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white">
                    @forelse($logs as $log)
                        @php $badge = $log->status_badge; @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 whitespace-nowrap font-mono text-xs text-gray-800">
                                {{ $log->punched_at->format('d M Y H:i:s') }}
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-gray-900">{{ $log->device->name ?? 'Mesin Terhapus' }}</div>
                                <div class="text-xs text-gray-400 font-mono">{{ $log->serial_number }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-mono text-xs font-semibold text-indigo-700">PIN: {{ $log->device_pin }}</div>
                                @if($log->worker)
                                    <div class="text-gray-900 font-medium">{{ $log->worker->name }}</div>
                                @else
                                    <div class="text-amber-600 text-xs">Belum terhubung ke pegawai</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-gray-700">
                                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-medium">{{ $log->verify_mode_label }}</span>
                                <div class="text-gray-400 mt-0.5">{{ $log->punch_state_label }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold {{ $badge['class'] }}">
                                    {{ $badge['label'] }}
                                </span>
                                @if($log->process_message)
                                    <div class="text-xs text-gray-500 mt-1 max-w-md">{{ $log->process_message }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                @if($log->attendance_id)
                                    <a href="{{ route('admin.attendance.show', $log->attendance_id) }}" class="text-blue-600 hover:underline text-xs font-medium">
                                        Lihat Absensi &rarr;
                                    </a>
                                @else
                                    <span class="text-gray-400 text-xs">-</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-gray-500">
                                Belum ada log yang diterima dari mesin absensi.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($logs->hasPages())
            <div class="mt-4">
                {{ $logs->links() }}
            </div>
        @endif
    </x-card>
</div>
@endsection
