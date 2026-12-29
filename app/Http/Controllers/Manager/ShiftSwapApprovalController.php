<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ShiftOverride;
use App\Models\ShiftSwapAuditLog;
use App\Models\ShiftSwapRequest;
use App\Models\User;
use App\Models\Worker;
use App\Notifications\ShiftSwapNotification;
use App\Traits\DepartmentFilterable;
use App\Exports\ShiftSwapExport;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ShiftSwapApprovalController extends Controller
{
    use DepartmentFilterable;

    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('permission:shift-swap.approve');
    }

    /**
     * List pending approvals for manager
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $isHR = $user->hasRole(['HR', 'hr']) && !$user->hasRole(['Admin', 'Super Admin', 'admin', 'super admin', 'superadmin']);
        $isAdmin = $user->hasRole(['Admin', 'Super Admin', 'admin', 'super admin', 'superadmin']);
        $isManager = $user->hasRole(['Manager', 'manager']) && !$isHR && !$isAdmin;
        $departmentId = $this->getManagerDepartmentFilter();

        // Default to 'all' to show data immediately
        $defaultStatus = 'all';

        $status = $request->input('status');
        
        // Handle pagination where 'status' might be dropped if it was null ('all' selection)
        if ($status === null && $request->has('original_status')) {
            $status = $request->input('original_status');
        }
        
        if ($status === null) {
            if ($request->exists('status')) {
                $status = 'all'; 
            } else {
                $status = $defaultStatus;
            }
        }

        $displayStatus = $status;
        
        if ($status === 'all' || $status === '') {
            $status = null;
            $displayStatus = 'all';
        }

        // Role-based status constraints
        if ($isHR && !$isAdmin) {
            // HR cannot see pending or awaiting acceptance requests
            if ($status === 'pending' || $status === 'awaiting_approval') {
                $status = 'manager_verified';
                $displayStatus = 'manager_verified';
            }
        }

        try {
            $filters = [
                'status' => $status,
                'original_status' => $displayStatus,
                'requester_id' => $request->input('requester_id'),
                'date_from' => $request->input('date_from'),
                'date_to' => $request->input('date_to'),
                'per_page' => $request->input('per_page', 15),
                'hr_only_verified' => ($isHR && !$isAdmin),
            ];

            $items = $this->listPendingApprovalsForManager($user->id, $filters);

            // Get statistics filtered by department for Manager
            $statsQuery = ShiftSwapRequest::query();
            if ($departmentId) {
                $statsQuery->where(function($q) use ($departmentId) {
                    $q->whereHas('requester', fn($r) => $r->where('department_id', $departmentId))
                      ->orWhereHas('targetWorker', fn($r) => $r->where('department_id', $departmentId));
                });
            }

            // Statistics based on role access
            if ($isHR && !$isAdmin) {
                $statsQuery->where('status', '!=', 'pending')->where('status', '!=', 'awaiting_approval');
            }

            $statistics = [
                'total' => (clone $statsQuery)->count(),
                'awaiting_approval' => (clone $statsQuery)->where('status', 'awaiting_approval')->count(),
                'manager_verified' => (clone $statsQuery)->where('status', 'manager_verified')->count(),
                'approved' => (clone $statsQuery)->where('status', 'approved')->count(),
                'rejected' => (clone $statsQuery)->where('status', 'rejected')->count(),
                'executed' => (clone $statsQuery)->whereNotNull('executed_at')->count(),
            ];

            // Get workers filtered by department for Manager
            if ($departmentId) {
                $workers = Worker::where('department_id', $departmentId)->orderBy('name')->get();
            } else {
                $workers = Worker::orderBy('name')->get();
            }

            return view('manager.shift-swap-approvals.index', compact('items', 'statistics', 'workers', 'filters', 'isHR', 'isAdmin', 'isManager'));
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal mengambil data: ' . $e->getMessage());
        }
    }

    /**
     * Show detail of swap request
     */
    public function show(string $id)
    {
        $user = Auth::user();
        $isHR = $user->hasRole(['HR', 'hr']) && !$user->hasRole(['Admin', 'Super Admin', 'admin', 'super admin', 'superadmin']);
        $isAdmin = $user->hasRole(['Admin', 'Super Admin', 'admin', 'super admin', 'superadmin']);
        $isManager = $user->hasRole(['Manager', 'manager']) && !$isHR && !$isAdmin;

        $swap = ShiftSwapRequest::with([
            'requester.user',
            'requester.department',
            'targetWorker.user',
            'targetWorker.department',
            'requesterShift.shift',
            'targetShift.shift',
            'manager',
            'executedBy',
            'auditLogs.user',
        ])->findOrFail($id);

        // Department restriction applies only for manager-scoped users.
        $departmentId = $this->getManagerDepartmentFilter();
        if ($departmentId) {
            $requesterDept = $swap->requester->department_id ?? null;
            $targetDept = $swap->targetWorker->department_id ?? null;
            if ((string) $requesterDept !== (string) $departmentId && (string) $targetDept !== (string) $departmentId) {
                abort(403, 'Anda tidak memiliki akses untuk melihat permintaan tukar shift ini.');
            }
        }

        // Enrich with effective shifts (considering ShiftOverride)
        $this->enrichWithEffectiveShifts(collect([$swap]));

        return view('manager.shift-swap-approvals.show', compact('swap', 'isHR', 'isAdmin', 'isManager'));
    }

    /**
     * Verify swap request (manager only - first stage)
     */
    public function verify(Request $request, string $id)
    {
        $request->validate([
            'notes' => 'nullable|string|max:500',
        ]);

        $user = Auth::user();

        if ($user->hasRole('Super Admin')) {
            return back()->with('error', 'Super Admin hanya dapat menghapus data, tidak dapat melakukan verifikasi.');
        }

        try {
            $this->verifyByManager($id, $user->id, $request->input('notes'));
            return redirect()->route('manager.shift-swap-approvals.index')
                ->with('success', 'Permintaan tukar shift berhasil diverifikasi dan akan diteruskan ke HR.');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal memverifikasi permintaan: ' . $e->getMessage());
        }
    }

    /**
     * Approve swap request (manager only for backward compatibility - for execution)
     */
    public function approve(Request $request, string $id)
    {
        $request->validate([
            'notes' => 'nullable|string|max:500',
        ]);

        $user = Auth::user();

        if ($user->hasRole('Super Admin')) {
            return back()->with('error', 'Super Admin hanya dapat menghapus data, tidak dapat memberikan persetujuan.');
        }

        try {
            $swap = ShiftSwapRequest::findOrFail($id);

            // If swap is manager_verified, only HR can approve
            // If still pending, manager must verify first
            if ($swap->status === 'manager_verified') {
                throw new \Exception('Permintaan tukar shift sudah diverifikasi. Tunggu persetujuan dari HR.');
            }

            if ($swap->status === 'approved') {
                // Manager can execute an approved swap
                $this->executeSwap($id, $user->id);
                return redirect()->route('manager.shift-swap-approvals.index')
                    ->with('success', 'Pertukaran shift berhasil dieksekusi.');
            }

            throw new \Exception('Permintaan tukar shift harus diverifikasi Manager terlebih dahulu dan disetujui HR sebelum dieksekusi.');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menyetujui permintaan: ' . $e->getMessage());
        }
    }

    /**
     * Reject swap request
     */
    public function reject(Request $request, string $id)
    {
        $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $user = Auth::user();

        if ($user->hasRole('Super Admin')) {
            return back()->with('error', 'Super Admin hanya dapat menghapus data, tidak dapat menolak pengajuan.');
        }

        try {
            $this->rejectByManager($id, $user->id, $request->input('reason'));
            return redirect()->route('manager.shift-swap-approvals.index')
                ->with('success', 'Permintaan tukar shift ditolak.');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menolak permintaan: ' . $e->getMessage());
        }
    }

    /**
     * Execute approved swap
     */
    public function execute(Request $request, string $id)
    {
        $user = Auth::user();

        if ($user->hasRole('Super Admin')) {
            return back()->with('error', 'Super Admin hanya dapat menghapus data, tidak dapat mengeksekusi pertukaran.');
        }

        try {
            $this->executeSwap($id, $user->id);
            return redirect()->route('manager.shift-swap-approvals.index')
                ->with('success', 'Pertukaran shift berhasil dieksekusi.');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal mengeksekusi pertukaran: ' . $e->getMessage());
        }
    }

    /**
     * Revert an executed swap
     */
    public function revert(Request $request, string $id)
    {
        $user = Auth::user();

        try {
            $reason = $request->input('reason', '');
            $this->revertSwap($id, $user->id, $reason);
            return redirect()->route('manager.shift-swap-approvals.index')
                ->with('success', 'Pertukaran shift berhasil dikembalikan seperti semula.');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal mengembalikan pertukaran shift: ' . $e->getMessage());
        }
    }

    /**
     * Export shift swap data (PDF, Excel, CSV)
     */
    public function export(Request $request)
    {
        $user = Auth::user();
        $format = $request->input('format', 'pdf');

        $filters = [
            'status' => $request->input('status', ''),
            'requester_id' => $request->input('requester_id'),
            'date_from' => $request->input('date_from'),
            'date_to' => $request->input('date_to'),
            'per_page' => 10000,
        ];

        $items = $this->listPendingApprovalsForManager($user->id, $filters);
        $swaps = collect($items->items());

        if ($format === 'excel') {
            return Excel::download(
                new ShiftSwapExport($swaps),
                'tukar-shift-approvals-' . now()->format('Y-m-d') . '.xlsx'
            );
        }

        if ($format === 'csv') {
            return Excel::download(
                new ShiftSwapExport($swaps),
                'tukar-shift-approvals-' . now()->format('Y-m-d') . '.csv',
                \Maatwebsite\Excel\Excel::CSV
            );
        }

        // PDF
        $pdf = Pdf::loadView('exports.shift-swap-pdf', [
            'swaps' => $swaps,
            'dateFrom' => $request->date_from ? \Carbon\Carbon::parse($request->date_from)->translatedFormat('d M Y') : null,
            'dateTo' => $request->date_to ? \Carbon\Carbon::parse($request->date_to)->translatedFormat('d M Y') : null,
            'status' => $request->status,
        ]);
        $pdf->setPaper('a4', 'landscape');

        return $pdf->download('Tukar_Shift_Approvals_' . now()->format('YmdHis') . '.pdf');
    }

    private function listPendingApprovalsForManager(string $managerId, array $filters = [])
    {
        $manager = User::findOrFail($managerId);
        $worker = $manager->worker;

        $query = ShiftSwapRequest::with(['requester', 'targetWorker', 'requesterShift.shift', 'targetShift.shift']);

        $departmentId = null;
        if ($worker && $manager->can('dashboard.manager') && !$manager->can('dashboard.admin') && !$manager->can('dashboard.hr')) {
            $departmentId = $worker->department_id;
        }

        if ($departmentId) {
            $query->where(function ($q) use ($worker) {
                $q->whereHas('requester', function ($sub) use ($worker) {
                    $sub->where('department_id', $worker->department_id);
                })
                ->orWhereHas('targetWorker', function ($sub) use ($worker) {
                    $sub->where('department_id', $worker->department_id);
                });
            });
        }

        if ($filters['status']) {
            $query->where('status', $filters['status']);
        } elseif (!empty($filters['hr_only_verified'])) {
            // HR viewing 'all' should not see pending/awaiting_approval
            $query->whereNotIn('status', ['pending', 'awaiting_approval']);
        }

        if (!empty($filters['requester_id'])) {
            $query->where('requester_id', $filters['requester_id']);
        }

        if (!empty($filters['date_from'])) {
            $query->whereDate('requested_at', '>=', $filters['date_from']);
        }

        if (!empty($filters['date_to'])) {
            $query->whereDate('requested_at', '<=', $filters['date_to']);
        }

        $perPage = $filters['per_page'] ?? 15;
        $result = $query->orderBy('requested_at', 'desc')->paginate($perPage);
        $this->enrichWithEffectiveShifts($result->getCollection());

        return $result;
    }

    private function enrichWithEffectiveShifts($items): void
    {
        $items->each(function ($item) {
            $swapDate = $item->swap_date ?? $item->swap_start_date;
            if (!$swapDate) {
                return;
            }

            $dateStr = $swapDate->format('Y-m-d');

            if ($item->requester_id) {
                $overrideRequester = ShiftOverride::where('worker_id', $item->requester_id)
                    ->where('override_date', $dateStr)
                    ->with('shift')
                    ->first();
                $item->setAttribute('effective_requester_shift', $overrideRequester?->shift ?? $item->requesterShift?->shift);
            }

            if ($item->target_worker_id) {
                $overrideTarget = ShiftOverride::where('worker_id', $item->target_worker_id)
                    ->where('override_date', $dateStr)
                    ->with('shift')
                    ->first();
                $item->setAttribute('effective_target_shift', $overrideTarget?->shift ?? $item->targetShift?->shift);
            }
        });
    }

    private function ensureSwapScopeAndNoSelfAction(ShiftSwapRequest $swap, User $actor): void
    {
        if ($actor->worker_id && (
            (string) $swap->requester_id === (string) $actor->worker_id
            || (string) $swap->target_worker_id === (string) $actor->worker_id
        )) {
            throw new \Exception('Anda tidak dapat memproses permintaan tukar shift yang melibatkan Anda sendiri.');
        }

        $departmentId = $this->getManagerDepartmentFilter();
        if ($departmentId) {
            $swap->loadMissing(['requester', 'targetWorker']);
            $reqDept = (string) ($swap->requester?->department_id ?? '');
            $targetDept = (string) ($swap->targetWorker?->department_id ?? '');
            if ($reqDept !== (string) $departmentId && $targetDept !== (string) $departmentId) {
                throw new \Exception('Anda tidak memiliki akses untuk memproses permintaan tukar shift di luar departemen Anda.');
            }
        }
    }

    private function verifyByManager(string $swapId, string $managerId, ?string $notes = null): ShiftSwapRequest
    {
        $swap = ShiftSwapRequest::with(['requester', 'targetWorker'])->findOrFail($swapId);
        $verifier = User::findOrFail($managerId);

        if (!$verifier->can('shift-swap.approve')) {
            throw new \Exception('Anda tidak berhak memverifikasi permintaan tukar shift ini.');
        }

        $isHR = $verifier->hasRole(['HR', 'hr']) && !$verifier->hasRole(['Manager', 'manager']);
        if ($isHR) {
            throw new \Exception('Hanya Manager yang dapat melakukan verifikasi tahap pertama.');
        }

        $this->ensureSwapScopeAndNoSelfAction($swap, $verifier);

        if ($swap->status !== 'awaiting_approval') {
            throw new \Exception('Hanya permintaan tukar shift yang menunggu persetujuan yang dapat diverifikasi.');
        }

        DB::beginTransaction();
        try {
            $oldStatus = $swap->status;
            $swap->status = 'manager_verified';
            $swap->manager_id = $managerId;
            $swap->manager_verified_at = Carbon::now();

            if ($notes) {
                $metadata = $swap->metadata ?? [];
                $metadata['manager_verification_notes'] = $notes;
                $swap->metadata = $metadata;
            }

            $swap->save();

            ShiftSwapAuditLog::log(
                shiftSwapRequestId: $swap->id,
                action: 'verified_by_manager',
                newStatus: 'manager_verified',
                userId: $managerId,
                oldStatus: $oldStatus,
                notes: $notes ?? 'Manager memverifikasi permintaan tukar shift',
                metadata: [
                    'manager_id' => $managerId,
                    'verified_at' => Carbon::now()->toDateTimeString(),
                ]
            );

            Log::info('Shift swap verified by manager', [
                'swap_id' => $swapId,
                'manager_id' => $managerId,
                'notes' => $notes,
            ]);

            // Notify requester
            if ($swap->requester && $swap->requester->user) {
                \Log::info('Notifying requester for shift swap verification', ['user_id' => $swap->requester->user->id]);
                $swap->requester->user->notify(new ShiftSwapNotification($swap, 'manager_verified', $notes));
                \Log::info('Notified requester for shift swap verification', ['user_id' => $swap->requester->user->id]);
            } else {
                \Log::warning('Could not notify requester: user not found', ['requester_id' => $swap->requester_id]);
            }
            if ($swap->targetWorker && $swap->targetWorker->user) {
                $swap->targetWorker->user->notify(new ShiftSwapNotification($swap, 'verified_by_manager', $notes));
            }

            DB::commit();

            return $swap;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to verify shift swap', ['swap_id' => $swapId, 'error' => $e->getMessage()]);
            throw $e;
        }
    }

    private function approveByManager(string $swapId, string $managerId, ?string $notes = null): ShiftSwapRequest
    {
        $swap = ShiftSwapRequest::findOrFail($swapId);
        $approver = User::findOrFail($managerId);

        if (!$approver->can('shift-swap.approve')) {
            throw new \Exception('Anda tidak berhak menyetujui permintaan tukar shift ini.');
        }

        if ($swap->status !== 'awaiting_approval') {
            throw new \Exception('Permintaan tukar shift tidak sedang menunggu persetujuan.');
        }

        if (!$swap->requires_manager_approval) {
            throw new \Exception('Permintaan tukar shift ini tidak memerlukan persetujuan manager atau HR.');
        }

        DB::beginTransaction();
        try {
            $oldStatus = $swap->status;
            $swap->status = 'approved';
            $swap->manager_id = $managerId;
            $swap->manager_approved_at = Carbon::now();

            if ($notes) {
                $metadata = $swap->metadata ?? [];
                $metadata['manager_notes'] = $notes;
                $swap->metadata = $metadata;
            }

            $swap->save();

            ShiftSwapAuditLog::log(
                shiftSwapRequestId: $swap->id,
                action: 'approved_by_manager',
                newStatus: 'approved',
                userId: $managerId,
                oldStatus: $oldStatus,
                notes: $notes ?? 'Manager menyetujui permintaan tukar shift',
                metadata: [
                    'manager_id' => $managerId,
                    'approved_at' => Carbon::now()->toDateTimeString(),
                ]
            );

            Log::info('Shift swap approved by manager', [
                'swap_id' => $swapId,
                'manager_id' => $managerId,
                'notes' => $notes,
            ]);

            if ($swap->requester && $swap->requester->user) {
                $swap->requester->user->notify(new ShiftSwapNotification($swap, 'approved_by_manager', $notes));
            }
            if ($swap->targetWorker && $swap->targetWorker->user) {
                $swap->targetWorker->user->notify(new ShiftSwapNotification($swap, 'approved_by_manager', $notes));
            }

            DB::commit();

            return $this->executeSwap($swapId, $managerId);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to approve shift swap', ['swap_id' => $swapId, 'error' => $e->getMessage()]);
            throw $e;
        }
    }

    private function rejectByManager(string $swapId, string $managerId, string $reason): ShiftSwapRequest
    {
        $swap = ShiftSwapRequest::with(['requester', 'targetWorker'])->findOrFail($swapId);
        $approver = User::findOrFail($managerId);

        if (!$approver->can('shift-swap.approve')) {
            throw new \Exception('Anda tidak berhak menolak permintaan tukar shift ini.');
        }

        $this->ensureSwapScopeAndNoSelfAction($swap, $approver);

        if ($swap->status !== 'awaiting_approval') {
            throw new \Exception('Permintaan tukar shift tidak sedang menunggu persetujuan.');
        }

        DB::beginTransaction();
        try {
            $oldStatus = $swap->status;
            $swap->status = 'rejected';
            $swap->manager_id = $managerId;

            $metadata = $swap->metadata ?? [];
            $metadata['rejection_reason'] = $reason;
            $metadata['rejected_by'] = 'manager';
            $metadata['rejected_at'] = Carbon::now()->toDateTimeString();
            $swap->metadata = $metadata;

            $swap->save();

            ShiftSwapAuditLog::log(
                shiftSwapRequestId: $swap->id,
                action: 'rejected_by_manager',
                newStatus: 'rejected',
                userId: $managerId,
                oldStatus: $oldStatus,
                notes: $reason,
                metadata: [
                    'manager_id' => $managerId,
                    'rejected_by' => 'manager',
                    'rejected_at' => Carbon::now()->toDateTimeString(),
                ]
            );

            Log::info('Shift swap rejected by manager', [
                'swap_id' => $swapId,
                'manager_id' => $managerId,
                'reason' => $reason,
            ]);

            if ($swap->requester && $swap->requester->user) {
                $swap->requester->user->notify(new ShiftSwapNotification($swap, 'rejected_by_manager', $reason));
            }
            if ($swap->targetWorker && $swap->targetWorker->user) {
                $swap->targetWorker->user->notify(new ShiftSwapNotification($swap, 'rejected_by_manager', $reason));
            }

            DB::commit();
            return $swap;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to reject shift swap', ['swap_id' => $swapId, 'error' => $e->getMessage()]);
            throw $e;
        }
    }

    private function executeSwap(string $swapId, string $executedByUserId): ShiftSwapRequest
    {
        $swap = ShiftSwapRequest::with(['requester', 'targetWorker', 'requesterShift', 'targetShift'])
            ->findOrFail($swapId);

        $executor = User::findOrFail($executedByUserId);
        $this->ensureSwapScopeAndNoSelfAction($swap, $executor);

        if (!in_array($swap->status, ['approved', 'accepted'])) {
            throw new \Exception('Tukar shift hanya dapat dieksekusi jika sudah disetujui atau diterima.');
        }

        if (!$swap->target_shift_id) {
            throw new \Exception('Target shift tidak ditentukan, tidak dapat mengeksekusi swap.');
        }

        DB::beginTransaction();
        try {
            $requesterShift = $swap->requesterShift;
            $targetShift = $swap->targetShift;

            $dates = $this->getSwapDates($swap);
            if (empty($dates)) {
                throw new \Exception('Tidak ada tanggal yang valid untuk tukar shift.');
            }

            foreach ($dates as $date) {
                if (!$date) {
                    continue;
                }

                $dateStr = $date instanceof Carbon ? $date->toDateString() : $date;

                ShiftOverride::updateOrCreate(
                    [
                        'worker_id' => $swap->requester_id,
                        'override_date' => $dateStr,
                    ],
                    [
                        'shift_id' => $targetShift->shift_id,
                        'reason' => 'Tukar shift dengan ' . ($swap->targetWorker->name ?? 'pegawai lain') . ': ' . ($swap->reason ?? ''),
                        'created_by' => $executedByUserId,
                        'shift_swap_request_id' => $swap->id,
                    ]
                );

                if ($swap->target_worker_id) {
                    ShiftOverride::updateOrCreate(
                        [
                            'worker_id' => $swap->target_worker_id,
                            'override_date' => $dateStr,
                        ],
                        [
                            'shift_id' => $requesterShift->shift_id,
                            'reason' => 'Tukar shift dengan ' . ($swap->requester->name ?? 'pegawai lain') . ': ' . ($swap->reason ?? ''),
                            'created_by' => $executedByUserId,
                            'shift_swap_request_id' => $swap->id,
                        ]
                    );
                }
            }

            $oldStatus = $swap->status;
            $swap->status = 'executed';
            $swap->executed_at = Carbon::now();
            $swap->executed_by = $executedByUserId;
            $swap->save();

            ShiftSwapAuditLog::log(
                shiftSwapRequestId: $swap->id,
                action: 'executed',
                newStatus: 'executed',
                userId: $executedByUserId,
                oldStatus: $oldStatus,
                notes: 'Tukar shift berhasil dieksekusi dan penyesuaian tanggal dibuat',
                metadata: [
                    'requester_id' => $swap->requester_id,
                    'requester_original_shift' => $requesterShift->shift_id,
                    'requester_new_shift' => $targetShift->shift_id,
                    'target_id' => $swap->target_worker_id,
                    'target_original_shift' => $targetShift->shift_id,
                    'target_new_shift' => $requesterShift->shift_id,
                    'swap_dates' => $dates,
                    'executed_by' => $executedByUserId,
                    'executed_at' => Carbon::now()->toDateTimeString(),
                ]
            );

            if ($swap->requester && $swap->requester->user) {
                $swap->requester->user->notify(new ShiftSwapNotification($swap, 'executed'));
            }
            if ($swap->targetWorker && $swap->targetWorker->user) {
                $swap->targetWorker->user->notify(new ShiftSwapNotification($swap, 'executed'));
            }

            DB::commit();

            Log::info('Shift swap executed successfully', [
                'swap_id' => $swapId,
                'requester_id' => $swap->requester_id,
                'target_id' => $swap->target_worker_id,
                'executed_by' => $executedByUserId,
                'dates' => $dates,
            ]);

            return $swap;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to execute shift swap', [
                'swap_id' => $swapId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    private function revertSwap(string $swapId, string $revertedByUserId, string $reason = ''): ShiftSwapRequest
    {
        $swap = ShiftSwapRequest::with(['requester', 'targetWorker'])
            ->findOrFail($swapId);

        $actor = User::findOrFail($revertedByUserId);
        $this->ensureSwapScopeAndNoSelfAction($swap, $actor);

        if ($swap->status !== 'executed') {
            throw new \Exception('Hanya tukar shift yang sudah dieksekusi yang dapat dikembalikan.');
        }

        DB::beginTransaction();
        try {
            $deletedCount = ShiftOverride::where('shift_swap_request_id', $swap->id)->delete();

            $oldStatus = $swap->status;
            $metadata = $swap->metadata ?? [];
            $metadata['reverted'] = true;
            $metadata['reverted_by'] = $revertedByUserId;
            $metadata['reverted_at'] = Carbon::now()->toDateTimeString();
            $metadata['revert_reason'] = $reason;
            $swap->metadata = $metadata;
            $swap->status = 'cancelled';
            $swap->save();

            ShiftSwapAuditLog::log(
                shiftSwapRequestId: $swap->id,
                action: 'reverted',
                newStatus: 'cancelled',
                userId: $revertedByUserId,
                oldStatus: $oldStatus,
                notes: 'Shift swap reverted - ' . ($reason ?: 'overrides removed') . " ({$deletedCount} overrides deleted)",
                metadata: [
                    'reverted_by' => $revertedByUserId,
                    'reverted_at' => Carbon::now()->toDateTimeString(),
                    'overrides_deleted' => $deletedCount,
                    'reason' => $reason,
                ]
            );

            if ($swap->requester && $swap->requester->user) {
                $swap->requester->user->notify(new ShiftSwapNotification($swap, 'reverted'));
            }
            if ($swap->targetWorker && $swap->targetWorker->user) {
                $swap->targetWorker->user->notify(new ShiftSwapNotification($swap, 'reverted'));
            }

            DB::commit();

            Log::info('Shift swap reverted successfully', [
                'swap_id' => $swapId,
                'reverted_by' => $revertedByUserId,
                'overrides_deleted' => $deletedCount,
            ]);

            return $swap;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to revert shift swap', ['swap_id' => $swapId, 'error' => $e->getMessage()]);
            throw $e;
        }
    }

    private function getSwapDates(ShiftSwapRequest $swap): array
    {
        $dates = [];

        switch ($swap->swap_type ?? 'single_date') {
            case 'single_date':
                if ($swap->swap_date) {
                    $dates = [Carbon::parse($swap->swap_date)->toDateString()];
                }
                break;

            case 'date_range':
                if ($swap->swap_start_date && $swap->swap_end_date) {
                    $start = Carbon::parse($swap->swap_start_date);
                    $end = Carbon::parse($swap->swap_end_date);
                    while ($start->lte($end)) {
                        $dates[] = $start->toDateString();
                        $start->addDay();
                    }
                }
                break;

            case 'recurring':
                $dates = array_filter(array_map(function ($d) {
                    return $d ? Carbon::parse($d)->toDateString() : null;
                }, $swap->swap_dates ?? []));
                break;
        }

        if (empty($dates) && !empty($swap->metadata['swap_date'])) {
            $dates = [Carbon::parse($swap->metadata['swap_date'])->toDateString()];
        }

        if (empty($dates) && !empty($swap->swap_dates) && is_array($swap->swap_dates)) {
            $firstDate = $swap->swap_dates[0] ?? null;
            if ($firstDate) {
                $dates = [Carbon::parse($firstDate)->toDateString()];
            }
        }

        return $dates;
    }
}
