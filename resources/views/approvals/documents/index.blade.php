@extends('layouts.admin')

@section('title', 'Manajemen & Verifikasi Dokumen')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">
                <i class="fas fa-tasks text-green-600 mr-2"></i>
                Manajemen & Verifikasi Dokumen
            </h1>
            <p class="text-gray-600 mt-1">Verifikasi, setujui atau tolak dokumen yang diunggah pegawai</p>
            <div class="mt-2 flex items-center gap-2">
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                    <i class="fas fa-edit mr-1"></i>
                    Mode: Manajemen (Bisa Approve/Reject)
                </span>
                <a href="{{ route('reports.worker-documents') }}" class="text-xs text-blue-600 hover:text-blue-700 underline">
                    <i class="fas fa-chart-pie mr-1"></i>
                    Pergi ke Laporan Dokumen
                </a>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow p-6">
        <form method="GET" action="{{ route('approvals.documents.index') }}" class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                <select name="status" class="w-full rounded-lg border-gray-300 focus:border-blue-500 focus:ring focus:ring-blue-200">
                    <option value="">Semua Status</option>
                    <option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }}>Menunggu</option>
                    <option value="verified" {{ request('status') == 'verified' ? 'selected' : '' }}>Verified</option>
                    <option value="rejected" {{ request('status') == 'rejected' ? 'selected' : '' }}>Ditolak</option>
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Tipe Dokumen</label>
                <select name="document_type_id" class="w-full rounded-lg border-gray-300 focus:border-blue-500 focus:ring focus:ring-blue-200">
                    <option value="">Semua Tipe</option>
                    @foreach($documentTypes as $type)
                    <option value="{{ $type->id }}" {{ request('document_type_id') == $type->id ? 'selected' : '' }}>{{ $type->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Dari Tanggal</label>
                <input type="date" name="date_from" value="{{ request('date_from') }}" class="w-full rounded-lg border-gray-300 focus:border-blue-500 focus:ring focus:ring-blue-200">
            </div>

            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-2">Cari Pegawai</label>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Nama atau NIP..." class="w-full rounded-lg border-gray-300 focus:border-blue-500 focus:ring focus:ring-blue-200">
            </div>

            <div class="md:col-span-2 flex items-end gap-2">
                <button type="submit" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition"><i class="fas fa-search mr-2"></i>Filter</button>
                <a href="{{ route('approvals.documents.index') }}" class="px-6 py-2 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 transition"><i class="fas fa-redo mr-2"></i>Reset</a>
            </div>
        </form>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <div class="bg-white rounded-lg shadow p-6"><div class="flex items-center justify-between"><div><p class="text-sm font-medium text-gray-600">Total Dokumen</p><p class="text-2xl font-bold text-gray-900 mt-1">{{ $totalDocuments }}</p></div><div class="bg-blue-100 rounded-full p-3"><i class="fas fa-folder-open text-blue-600 text-xl"></i></div></div></div>
        <div class="bg-white rounded-lg shadow p-6"><div class="flex items-center justify-between"><div><p class="text-sm font-medium text-gray-600">Menunggu</p><p class="text-2xl font-bold text-yellow-600 mt-1">{{ $pendingCount }}</p></div><div class="bg-yellow-100 rounded-full p-3"><i class="fas fa-hourglass-half text-yellow-600 text-xl"></i></div></div></div>
        <div class="bg-white rounded-lg shadow p-6"><div class="flex items-center justify-between"><div><p class="text-sm font-medium text-gray-600">Terverifikasi</p><p class="text-2xl font-bold text-green-600 mt-1">{{ $verifiedCount }}</p></div><div class="bg-green-100 rounded-full p-3"><i class="fas fa-check-circle text-green-600 text-xl"></i></div></div></div>
        <div class="bg-white rounded-lg shadow p-6"><div class="flex items-center justify-between"><div><p class="text-sm font-medium text-gray-600">Ditolak</p><p class="text-2xl font-bold text-red-600 mt-1">{{ $rejectedCount }}</p></div><div class="bg-red-100 rounded-full p-3"><i class="fas fa-times-circle text-red-600 text-xl"></i></div></div></div>
    </div>

    <div class="bg-white rounded-lg shadow overflow-hidden">
        <!-- Mobile Card Layout -->
        <div class="md:hidden divide-y divide-gray-200">
            @forelse($documents as $doc)
            <div class="p-4">
                <div class="flex items-center justify-between mb-2">
                    <div>
                        <div class="text-sm font-semibold text-gray-900">{{ $doc->worker->name }}</div>
                        <div class="text-xs text-gray-500">{{ $doc->worker->nip }}@if($doc->worker->department) &bull; {{ $doc->worker->department->name }}@endif</div>
                    </div>
                    @if($doc->status === 'pending')
                        <span class="px-2 py-0.5 text-xs font-semibold rounded-full bg-yellow-100 text-yellow-800">Menunggu</span>
                    @elseif($doc->status === 'verified')
                        <span class="px-2 py-0.5 text-xs font-semibold rounded-full bg-green-100 text-green-800">Verified</span>
                    @elseif($doc->status === 'rejected')
                        <span class="px-2 py-0.5 text-xs font-semibold rounded-full bg-red-100 text-red-800">Ditolak</span>
                    @endif
                </div>
                <div class="flex items-center justify-between text-xs">
                    <div>
                        <span class="text-gray-500">Tipe:</span> <span class="font-medium text-gray-700">{{ $doc->documentType->name }}</span>
                        <span class="text-gray-400 mx-1">&bull;</span>
                        <span class="text-gray-500">{{ $doc->created_at->format('d M Y') }}</span>
                    </div>
                    <a href="{{ route('approvals.documents.show', $doc->id) }}" class="inline-flex items-center px-2 py-1 bg-blue-600 text-white text-xs rounded hover:bg-blue-700">
                        <i class="fas fa-eye mr-1"></i>Detail
                    </a>
                </div>
            </div>
            @empty
            <div class="p-6 text-center">
                <i class="fas fa-inbox text-gray-300 text-4xl mb-3"></i>
                <p class="text-gray-500 text-sm">Tidak ada dokumen untuk diverifikasi</p>
            </div>
            @endforelse
        </div>
        <div class="hidden md:block overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Pegawai</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tipe Dokumen</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Diunggah</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Aksi</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($documents as $doc)
                    <tr class="hover:bg-gray-50 transition">
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="flex items-center">
                                <div class="flex-shrink-0 h-10 w-10"><div class="h-10 w-10 rounded-full bg-blue-100 flex items-center justify-center"><span class="text-blue-600 font-semibold">{{ strtoupper(substr($doc->worker->name, 0, 2)) }}</span></div></div>
                                <div class="ml-4"><div class="text-sm font-medium text-gray-900">{{ $doc->worker->name }}</div><div class="text-sm text-gray-500">{{ $doc->worker->nip }}</div>@if($doc->worker->department)<div class="text-xs text-gray-400">{{ $doc->worker->department->name }}</div>@endif</div>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">{{ $doc->documentType->name }}</td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">{{ $doc->created_at->format('d M Y') }}</td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            @if($doc->status === 'pending')
                                <span class="px-3 py-1 text-xs font-semibold rounded-full bg-yellow-100 text-yellow-800"><i class="fas fa-clock mr-1"></i>Menunggu</span>
                            @elseif($doc->status === 'verified')
                                <span class="px-3 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800"><i class="fas fa-check mr-1"></i>Verified</span>
                            @elseif($doc->status === 'rejected')
                                <span class="px-3 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800"><i class="fas fa-times mr-1"></i>Ditolak</span>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium"><a href="{{ route('approvals.documents.show', $doc->id) }}" class="inline-flex items-center px-3 py-2 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700 transition"><i class="fas fa-eye mr-2"></i>Detail</a></td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-6 py-12 text-center"><div class="flex flex-col items-center"><i class="fas fa-inbox text-gray-300 text-5xl mb-4"></i><p class="text-gray-500 text-lg font-medium">Tidak ada dokumen untuk diverifikasi</p><p class="text-gray-400 text-sm">Belum ada data yang sesuai dengan filter</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($documents->hasPages())
        <div class="bg-white px-6 py-4 border-t border-gray-200">{{ $documents->links() }}</div>
        @endif
    </div>
</div>
@endsection
