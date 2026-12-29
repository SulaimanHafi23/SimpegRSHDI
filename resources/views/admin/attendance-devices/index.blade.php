@extends('layouts.admin')

@section('title', 'Mesin Absensi (ADMS)')

@section('content')
<div class="space-y-6" x-data="{
    showAddModal: false,
    showEditModal: false,
    showSimModal: false,
    editDevice: { id: '', serial_number: '', name: '', model: 'X901-S', location: '', notes: '', is_active: true },
    openEdit(device) {
        this.editDevice = {
            id: device.id,
            serial_number: device.serial_number,
            name: device.name,
            model: device.model || 'X901-S',
            location: device.location || '',
            notes: device.notes || '',
            is_active: Boolean(device.is_active)
        };
        this.showEditModal = true;
    }
}">
    <x-page-header
        title="Mesin Absensi Biometrik (ADMS)"
        description="Kelola perangkat sidik jari & wajah (Solution X901-S / ZKTeco ADMS) serta pemetaan PIN pegawai."
        icon="fas fa-fingerprint">
        <x-slot:actions>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('admin.attendance-devices.logs') }}"
                   class="inline-flex items-center px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-800 text-sm font-semibold rounded-lg transition">
                    <i class="fas fa-list-alt mr-2"></i>
                    Log ADMS
                    @if($stats['unmatched_logs'] > 0)
                        <span class="ml-2 px-2 py-0.5 text-xs font-bold rounded-full bg-amber-500 text-white">{{ $stats['unmatched_logs'] }}</span>
                    @endif
                </a>
                <button type="button" @click="showSimModal = true"
                        class="inline-flex items-center px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold rounded-lg transition">
                    <i class="fas fa-vial mr-2"></i>
                    Simulasi Scan
                </button>
                <button type="button" @click="showAddModal = true"
                        class="inline-flex items-center px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-semibold rounded-lg transition">
                    <i class="fas fa-plus mr-2"></i>
                    Tambah Mesin
                </button>
            </div>
        </x-slot:actions>
    </x-page-header>

    {{-- Alerts --}}
    @if(session('success'))
        <div class="bg-green-50 border border-green-200 text-green-800 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
            <i class="fas fa-check-circle text-green-600"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if(session('error'))
        <div class="bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
            <i class="fas fa-exclamation-circle text-red-600"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif
    @if($errors->any())
        <div class="bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-sm">
            <p class="font-semibold mb-1">Terdapat kesalahan input:</p>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Stats --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Total Mesin</p>
            <p class="text-2xl font-bold text-gray-900 mt-1">{{ $stats['total_devices'] }}</p>
            <p class="text-xs text-gray-500 mt-1">{{ $stats['active_devices'] }} aktif</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Status Online</p>
            <p class="text-2xl font-bold text-green-600 mt-1">{{ $stats['online_devices'] }}</p>
            <p class="text-xs text-gray-500 mt-1">Heartbeat &le; {{ config('attendance.adms.online_threshold_minutes', 5) }} mnt</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Log Masuk Hari Ini</p>
            <p class="text-2xl font-bold text-blue-600 mt-1">{{ $stats['logs_today'] }}</p>
            <p class="text-xs text-gray-500 mt-1">Dari semua mesin</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">PIN Belum Cocok</p>
            <p class="text-2xl font-bold {{ $stats['unmatched_logs'] > 0 ? 'text-amber-600' : 'text-gray-900' }} mt-1">{{ $stats['unmatched_logs'] }}</p>
            <p class="text-xs text-gray-500 mt-1">Menunggu pemetaan PIN</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 col-span-2 lg:col-span-1">
            <p class="text-xs text-gray-500">Pegawai Tanpa PIN</p>
            <p class="text-2xl font-bold {{ $stats['workers_without_pin'] > 0 ? 'text-orange-600' : 'text-green-600' }} mt-1">{{ $stats['workers_without_pin'] }}</p>
            <p class="text-xs text-gray-500 mt-1">Pegawai aktif</p>
        </div>
    </div>

    {{-- Panduan Pengaturan Mesin X901-S --}}
    <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 sm:p-5">
        <div class="flex items-start gap-3">
            <div class="w-9 h-9 rounded-lg bg-blue-100 text-blue-700 flex items-center justify-center shrink-0">
                <i class="fas fa-network-wired"></i>
            </div>
            <div class="text-sm text-blue-900 space-y-1.5 flex-1">
                <p class="font-semibold">Pengaturan Cloud Server / ADMS pada Mesin Solution X901-S:</p>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-2 text-xs">
                    <div class="bg-white/80 rounded-lg p-2.5 border border-blue-100">
                        <span class="text-blue-700 font-medium block">Server Address / Domain</span>
                        <code class="font-mono text-gray-900 font-semibold">{{ request()->getHost() }}</code>
                    </div>
                    <div class="bg-white/80 rounded-lg p-2.5 border border-blue-100">
                        <span class="text-blue-700 font-medium block">Server Port</span>
                        <code class="font-mono text-gray-900 font-semibold">{{ request()->getPort() }}</code>
                    </div>
                    <div class="bg-white/80 rounded-lg p-2.5 border border-blue-100">
                        <span class="text-blue-700 font-medium block">Endpoint ADMS Otomatis</span>
                        <code class="font-mono text-gray-900 font-semibold">{{ url('/iclock/cdata') }}</code>
                    </div>
                </div>
                <p class="text-xs text-blue-800">
                    Buka menu <strong>Komunikasi &rarr; Cloud Server / ADMS</strong> pada mesin, masukkan IP/Domain server (jangan gunakan <code>127.0.0.1</code>) dan port di atas. Mesin baru yang terhubung akan muncul otomatis di daftar di bawah ini dalam status <strong>Nonaktif</strong> hingga Anda mengaktifkannya.
                </p>
            </div>
        </div>
    </div>

    {{-- Daftar Mesin --}}
    <x-card title="Daftar Mesin Absensi">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left font-semibold text-gray-600">Mesin &amp; Serial Number</th>
                        <th class="px-4 py-3 text-left font-semibold text-gray-600">Lokasi / IP</th>
                        <th class="px-4 py-3 text-left font-semibold text-gray-600">Koneksi</th>
                        <th class="px-4 py-3 text-left font-semibold text-gray-600">Status</th>
                        <th class="px-4 py-3 text-left font-semibold text-gray-600">Sinkronisasi Terakhir</th>
                        <th class="px-4 py-3 text-right font-semibold text-gray-600">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white">
                    @forelse($devices as $device)
                        @php $online = $device->isOnline(); @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <div class="font-semibold text-gray-900">{{ $device->name }}</div>
                                <div class="text-xs text-gray-500 font-mono">SN: {{ $device->serial_number }} &middot; {{ $device->model }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="text-gray-800">{{ $device->location ?: '-' }}</div>
                                <div class="text-xs text-gray-500 font-mono">{{ $device->ip_address ?: 'Belum terhubung' }}</div>
                            </td>
                            <td class="px-4 py-3">
                                @if($online)
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-800">
                                        <span class="w-2 h-2 rounded-full bg-green-500 mr-1.5"></span>Online
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-700">
                                        <span class="w-2 h-2 rounded-full bg-gray-400 mr-1.5"></span>Offline
                                    </span>
                                @endif
                                @if($device->last_seen_at)
                                    <div class="text-xs text-gray-400 mt-0.5">{{ $device->last_seen_at->diffForHumans() }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if($device->is_active)
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">Aktif</span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">Nonaktif</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-gray-600">
                                <div>{{ $device->last_sync_at ? $device->last_sync_at->format('d M Y H:i') : 'Belum ada data' }}</div>
                                <div class="text-gray-400">{{ number_format($device->logs_count) }} log tercatat</div>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="{{ route('admin.attendance-devices.logs', ['device_id' => $device->id]) }}"
                                       class="px-2.5 py-1.5 text-xs font-medium bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg" title="Lihat Log">
                                        <i class="fas fa-history"></i>
                                    </a>
                                    <form action="{{ route('admin.attendance-devices.toggle', $device->id) }}" method="POST" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit"
                                                class="px-2.5 py-1.5 text-xs font-medium rounded-lg {{ $device->is_active ? 'bg-amber-100 hover:bg-amber-200 text-amber-800' : 'bg-green-100 hover:bg-green-200 text-green-800' }}"
                                                title="{{ $device->is_active ? 'Nonaktifkan' : 'Aktifkan' }}">
                                            {{ $device->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                    <button type="button"
                                            @click='openEdit(@json($device))'
                                            class="px-2.5 py-1.5 text-xs font-medium bg-blue-100 hover:bg-blue-200 text-blue-700 rounded-lg" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <form action="{{ route('admin.attendance-devices.destroy', $device->id) }}" method="POST" class="inline"
                                          onsubmit="return confirm('Hapus mesin {{ $device->name }}? Log yang sudah ada tetap tersimpan.')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="px-2.5 py-1.5 text-xs font-medium bg-red-100 hover:bg-red-200 text-red-700 rounded-lg" title="Hapus">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-gray-500">
                                Belum ada mesin absensi terdaftar. Klik <strong>Tambah Mesin</strong> atau hubungkan mesin Solution X901-S ke server ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>

    {{-- Pemetaan PIN Mesin Pegawai --}}
    <x-card title="Daftar PIN Mesin Pegawai Aktif">
        <x-slot:header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h3 class="text-base font-semibold text-gray-900">Daftar PIN Mesin Pegawai Aktif</h3>
                    <p class="text-xs text-gray-500 mt-0.5">PIN ini dimasukkan sebagai User ID / PIN saat mendaftarkan sidik jari &amp; wajah pegawai di mesin.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    @if($stats['workers_without_pin'] > 0)
                        <form action="{{ route('admin.attendance-devices.generate-pins') }}" method="POST"
                              onsubmit="return confirm('Tetapkan PIN urut otomatis (1, 2, 3, ...) untuk {{ $stats['workers_without_pin'] }} pegawai yang belum memiliki PIN?')">
                            @csrf
                            <input type="hidden" name="mode" value="sequence">
                            <button type="submit" class="px-3 py-1.5 bg-green-600 hover:bg-green-700 text-white text-xs font-semibold rounded-lg">
                                <i class="fas fa-magic mr-1"></i>Generate PIN Urut ({{ $stats['workers_without_pin'] }})
                            </button>
                        </form>
                        <form action="{{ route('admin.attendance-devices.generate-pins') }}" method="POST"
                              onsubmit="return confirm('Salin NIP menjadi PIN mesin untuk {{ $stats['workers_without_pin'] }} pegawai yang belum memiliki PIN?')">
                            @csrf
                            <input type="hidden" name="mode" value="nip">
                            <button type="submit" class="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold rounded-lg">
                                <i class="fas fa-id-card mr-1"></i>Samakan PIN dengan NIP
                            </button>
                        </form>
                    @endif
                    @if($stats['unmatched_logs'] > 0)
                        <form action="{{ route('admin.attendance-devices.logs.reprocess') }}" method="POST">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 bg-amber-500 hover:bg-amber-600 text-white text-xs font-semibold rounded-lg">
                                <i class="fas fa-sync mr-1"></i>Proses Ulang Log Belum Cocok ({{ $stats['unmatched_logs'] }})
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        </x-slot:header>

        <div class="overflow-x-auto max-h-96 overflow-y-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 sticky top-0">
                    <tr>
                        <th class="px-4 py-2.5 text-left font-semibold text-gray-600">PIN Mesin</th>
                        <th class="px-4 py-2.5 text-left font-semibold text-gray-600">Nama Pegawai</th>
                        <th class="px-4 py-2.5 text-left font-semibold text-gray-600">NIP</th>
                        <th class="px-4 py-2.5 text-left font-semibold text-gray-600">Departemen</th>
                        <th class="px-4 py-2.5 text-right font-semibold text-gray-600">Edit</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white">
                    @foreach($workers as $w)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2.5 font-mono">
                                @if($w->device_pin)
                                    <span class="px-2 py-0.5 rounded bg-green-100 text-green-800 font-semibold">{{ $w->device_pin }}</span>
                                @else
                                    <span class="px-2 py-0.5 rounded bg-gray-100 text-gray-500 text-xs">Belum diatur</span>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 font-medium text-gray-900">{{ $w->name }}</td>
                            <td class="px-4 py-2.5 text-gray-600 font-mono text-xs">{{ $w->nip }}</td>
                            <td class="px-4 py-2.5 text-gray-600">{{ $w->department->name ?? '-' }}</td>
                            <td class="px-4 py-2.5 text-right">
                                <a href="{{ route('admin.workers.edit', $w->id) }}" class="text-blue-600 hover:underline text-xs font-medium">
                                    Ubah PIN
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-card>

    {{-- Modal Tambah Mesin --}}
    <div x-show="showAddModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" role="dialog" aria-modal="true">
        <div class="bg-white rounded-2xl shadow-xl max-w-md w-full p-6" @click.away="showAddModal = false">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-bold text-gray-900">Tambah Mesin Absensi</h3>
                <button type="button" @click="showAddModal = false" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <form action="{{ route('admin.attendance-devices.store') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Serial Number (SN) <span class="text-red-500">*</span></label>
                    <input type="text" name="serial_number" required placeholder="Contoh: AJE1264200051"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:ring-2 focus:ring-green-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama Mesin <span class="text-red-500">*</span></label>
                    <input type="text" name="name" required placeholder="Contoh: Mesin Lobi Utama"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-green-500">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Model</label>
                        <input type="text" name="model" value="X901-S"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-green-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Lokasi</label>
                        <input type="text" name="location" placeholder="Lobi / IGD / Poli"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-green-500">
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
                    <textarea name="notes" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-green-500"></textarea>
                </div>
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="is_active" value="1" checked class="rounded border-gray-300 text-green-600 focus:ring-green-500">
                    <span>Aktifkan mesin segera</span>
                </label>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showAddModal = false" class="px-4 py-2 text-sm bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg">Batal</button>
                    <button type="submit" class="px-4 py-2 text-sm bg-green-600 hover:bg-green-700 text-white font-semibold rounded-lg">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Edit Mesin --}}
    <div x-show="showEditModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" role="dialog" aria-modal="true">
        <div class="bg-white rounded-2xl shadow-xl max-w-md w-full p-6" @click.away="showEditModal = false">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-bold text-gray-900">Edit Mesin Absensi</h3>
                <button type="button" @click="showEditModal = false" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <form :action="'{{ url('/attendance-devices') }}/' + editDevice.id" method="POST" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Serial Number (SN) <span class="text-red-500">*</span></label>
                    <input type="text" name="serial_number" required x-model="editDevice.serial_number"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:ring-2 focus:ring-green-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama Mesin <span class="text-red-500">*</span></label>
                    <input type="text" name="name" required x-model="editDevice.name"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-green-500">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Model</label>
                        <input type="text" name="model" x-model="editDevice.model"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-green-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Lokasi</label>
                        <input type="text" name="location" x-model="editDevice.location"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-green-500">
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
                    <textarea name="notes" rows="2" x-model="editDevice.notes" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-green-500"></textarea>
                </div>
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="is_active" value="1" x-model="editDevice.is_active" class="rounded border-gray-300 text-green-600 focus:ring-green-500">
                    <span>Mesin aktif</span>
                </label>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showEditModal = false" class="px-4 py-2 text-sm bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg">Batal</button>
                    <button type="submit" class="px-4 py-2 text-sm bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg">Perbarui</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Simulasi Push ADMS --}}
    <div x-show="showSimModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" role="dialog" aria-modal="true">
        <div class="bg-white rounded-2xl shadow-xl max-w-md w-full p-6" @click.away="showSimModal = false">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-bold text-gray-900">Simulasi Scan Mesin (ADMS)</h3>
                <button type="button" @click="showSimModal = false" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <p class="text-xs text-gray-500 mb-4">Gunakan form ini untuk menguji alur masuk data sidik jari/wajah sebelum mesin fisik terhubung.</p>
            <form action="{{ route('admin.attendance-devices.simulate') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Pilih Mesin <span class="text-red-500">*</span></label>
                    <select name="device_id" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                        <option value="">-- Pilih Mesin Aktif --</option>
                        @foreach($devices->where('is_active', true) as $dev)
                            <option value="{{ $dev->id }}">{{ $dev->name }} ({{ $dev->serial_number }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">PIN Mesin / NIP Pegawai <span class="text-red-500">*</span></label>
                    <input type="text" name="device_pin" required placeholder="Contoh: 1 atau NIP pegawai"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Waktu Scan <span class="text-red-500">*</span></label>
                    <input type="datetime-local" name="punched_at" required value="{{ now()->format('Y-m-d\TH:i') }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Metode Verifikasi</label>
                        <select name="verify_mode" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                            <option value="15">Wajah (15)</option>
                            <option value="1">Sidik Jari (1)</option>
                            <option value="25">Telapak Tangan (25)</option>
                            <option value="2">Kartu (2)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Status Mesin</label>
                        <select name="punch_state" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                            <option value="0">Masuk (0)</option>
                            <option value="1">Keluar (1)</option>
                        </select>
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showSimModal = false" class="px-4 py-2 text-sm bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg">Batal</button>
                    <button type="submit" class="px-4 py-2 text-sm bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-lg">Kirim Simulasi</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
