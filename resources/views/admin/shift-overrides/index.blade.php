@extends('layouts.admin')

@section('title', 'Penyesuaian Shift')

@section('content')
<div class="space-y-6">
    <x-page-header
        title="Penyesuaian Shift (Override)"
        description="Daftar penyesuaian jadwal shift sementara per tanggal."
        icon="fas fa-calendar-day">
        <x-slot:actions>
            <a href="{{ route('admin.shift-overrides.create') }}"
               class="inline-flex items-center px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-semibold rounded-lg transition">
                <i class="fas fa-plus mr-2"></i>Tambah Penyesuaian
            </a>
        </x-slot:actions>
    </x-page-header>

    @if(session('success'))
        <div class="bg-green-50 border border-green-200 text-green-800 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
    @endif

    <x-card>
        <form method="GET" action="{{ route('admin.shift-overrides.index') }}" class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Pegawai</label>
                <select name="worker_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <option value="">Semua Pegawai</option>
                    @foreach($workers as $w)
                        <option value="{{ $w->id }}" {{ request('worker_id') == $w->id ? 'selected' : '' }}>{{ $w->name }} ({{ $w->nip }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal</label>
                <input type="date" name="override_date" value="{{ request('override_date') }}" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-semibold rounded-lg">Filter</button>
                <a href="{{ route('admin.shift-overrides.index') }}" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm rounded-lg">Reset</a>
            </div>
        </form>
    </x-card>

    <x-card>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left font-semibold text-gray-600">Tanggal</th>
                        <th class="px-4 py-3 text-left font-semibold text-gray-600">Pegawai</th>
                        <th class="px-4 py-3 text-left font-semibold text-gray-600">Shift Pengganti</th>
                        <th class="px-4 py-3 text-left font-semibold text-gray-600">Keterangan</th>
                        <th class="px-4 py-3 text-right font-semibold text-gray-600">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white">
                    @forelse($shiftOverrides as $override)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 whitespace-nowrap font-mono text-xs">{{ \Carbon\Carbon::parse($override->override_date)->format('d M Y') }}</td>
                            <td class="px-4 py-3 font-medium text-gray-900">{{ $override->worker->name ?? '-' }}</td>
                            <td class="px-4 py-3 text-gray-700">{{ $override->shift->name ?? '-' }}</td>
                            <td class="px-4 py-3 text-gray-600 text-xs">{{ $override->reason ?: '-' }}</td>
                            <td class="px-4 py-3 text-right">
                                <form action="{{ route('admin.shift-overrides.destroy', $override->id) }}" method="POST" class="inline"
                                      onsubmit="return confirm('Hapus penyesuaian shift ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2.5 py-1 text-xs bg-red-100 hover:bg-red-200 text-red-700 rounded-lg">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-gray-500">Belum ada penyesuaian shift.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($shiftOverrides->hasPages())
            <div class="mt-4">{{ $shiftOverrides->links() }}</div>
        @endif
    </x-card>
</div>
@endsection
