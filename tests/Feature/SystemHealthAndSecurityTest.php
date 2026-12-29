<?php

namespace Tests\Feature;

use App\Models\BusinessTrip;
use App\Models\Department;
use App\Models\LeaveType;
use App\Models\Shift;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerShift;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SystemHealthAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    private Department $deptA;
    private Department $deptB;
    private Shift $shiftPagi;
    private LeaveType $leaveType;
    private User $superAdmin;
    private User $hrUser;
    private User $managerA;
    private User $employeeA;
    private User $employeeB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->seed(RolePermissionSeeder::class);

        $this->deptA = Department::create(['name' => 'Keperawatan', 'code' => 'KEP', 'is_active' => true]);
        $this->deptB = Department::create(['name' => 'Farmasi', 'code' => 'FAR', 'is_active' => true]);

        $this->shiftPagi = Shift::create([
            'name' => 'Shift Pagi',
            'start_time' => '08:00:00',
            'end_time' => '16:00:00',
            'total_hours' => 8,
            'grace_period_minutes' => 15,
            'is_overnight' => false,
            'is_active' => true,
        ]);

        $this->leaveType = LeaveType::create([
            'name' => 'Cuti Tahunan',
            'code' => 'CT',
            'max_days_per_year' => 12,
            'days_notice' => 0,
            'is_active' => true,
        ]);

        $this->superAdmin = $this->makeUser('superadmin@test.com', 'superadmin', 'Super Admin', $this->deptA);
        $this->hrUser = $this->makeUser('hr@test.com', 'hruser', 'HR', $this->deptA);
        $this->managerA = $this->makeUser('manager.a@test.com', 'managera', 'Manager', $this->deptA);
        $this->employeeA = $this->makeUser('emp.a@test.com', 'empa', 'Employee', $this->deptA);
        $this->employeeB = $this->makeUser('emp.b@test.com', 'empb', 'Employee', $this->deptB);
    }

    private function makeUser(string $email, string $username, string $roleName, ?Department $dept): User
    {
        $workerId = null;
        if ($dept) {
            static $seq = 1;
            $n = $seq++;
            $worker = Worker::create([
                'nip' => '19900101' . str_pad((string) $n, 4, '0', STR_PAD_LEFT),
                'device_pin' => (string) (100 + $n),
                'name' => 'Pegawai ' . ucfirst($username),
                'email' => $email,
                'phone_number' => '08120000' . str_pad((string) $n, 4, '0', STR_PAD_LEFT),
                'birth_date' => '1990-01-01',
                'birth_place' => 'Banjarmasin',
                'gender' => 'Laki-laki',
                'religion' => 'Islam',
                'department_id' => $dept->id,
                'hire_date' => '2022-01-01',
                'employment_status' => 'permanent',
                'status' => 'active',
            ]);
            WorkerShift::create([
                'worker_id' => $worker->id,
                'shift_id' => $this->shiftPagi->id,
                'effective_from' => '2022-01-01',
                'is_active' => true,
            ]);
            $workerId = $worker->id;
        }

        $user = User::factory()->create([
            'worker_id' => $workerId,
            'email' => $email,
            'username' => $username,
            'is_active' => true,
        ]);
        $user->assignRole($roleName);

        return $user->fresh(['worker', 'roles', 'permissions']);
    }

    #[Test]
    public function super_admin_pages_load_without_errors(): void
    {
        $paths = [
            '/dashboard',
            '/attendance',
            '/attendance/create',
            '/attendance/report/daily',
            '/attendance/report/monthly',
            '/attendance-devices',
            '/attendance-devices/logs',
            '/workers',
            '/workers/create',
            '/worker-shifts',
            '/shift-overrides',
            '/shift-overrides/create',
            '/worker-documents',
            '/leaves',
            '/approvals/leaves',
            '/approvals/documents',
            '/approvals/business-trips',
            '/manager/shift-swap-approvals',
            '/hr/shift-swap-approvals',
            '/reports/attendance',
            '/reports/leaves',
            '/reports/worker-documents',
            '/reports/worker-documents?search=ktp',
            '/master/departments',
            '/master/shifts',
            '/master/leave-types',
            '/master/leave-types?search=cuti',
            '/master/document-types',
            '/master/department-document-types',
            '/holidays',
            '/users',
            '/roles',
            '/audit-logs',
            '/profile',
            '/profile/edit',
        ];

        foreach ($paths as $path) {
            $res = $this->actingAs($this->superAdmin)->get($path);
            $this->assertSame(200, $res->getStatusCode(), "Super Admin GET {$path} failed with {$res->getStatusCode()}");
            if ($path === '/dashboard') {
                $res->assertDontSee('Aksi Cepat');
            }
        }
    }

    #[Test]
    public function hr_and_manager_pages_load_without_errors(): void
    {
        $hrPaths = [
            '/hr/dashboard',
            '/attendance',
            '/attendance-devices',
            '/workers',
            '/worker-shifts',
            '/worker-documents',
            '/approvals/leaves',
            '/approvals/documents',
            '/approvals/business-trips',
            '/hr/shift-swap-approvals',
            '/reports/attendance',
            '/reports/leaves',
            '/reports/worker-documents',
            '/master/departments',
            '/master/shifts',
            '/master/document-types',
            '/users',
            '/profile',
        ];

        foreach ($hrPaths as $path) {
            $res = $this->actingAs($this->hrUser)->get($path);
            $this->assertSame(200, $res->getStatusCode(), "HR GET {$path} failed with {$res->getStatusCode()}");
        }

        $managerPaths = [
            '/manager/dashboard',
            '/workers',
            '/worker-shifts',
            '/worker-documents',
            '/approvals/leaves',
            '/approvals/documents',
            '/approvals/business-trips',
            '/manager/shift-swap-approvals',
            '/master/leave-types',
            '/profile',
        ];

        foreach ($managerPaths as $path) {
            $res = $this->actingAs($this->managerA)->get($path);
            $this->assertSame(200, $res->getStatusCode(), "Manager GET {$path} failed with {$res->getStatusCode()}");
        }
    }

    #[Test]
    public function employee_pages_load_and_admin_pages_return_403(): void
    {
        $employeePaths = [
            '/employee/dashboard',
            '/employee/attendance',
            '/employee/shifts',
            '/employee/leaves',
            '/employee/leaves/create',
            '/employee/business-trips',
            '/employee/documents',
            '/employee/documents?search=ktp',
            '/employee/documents/create',
            '/employee/shift-swaps',
            '/employee/profile',
            '/employee/notifications',
        ];

        foreach ($employeePaths as $path) {
            $res = $this->actingAs($this->employeeA)->get($path);
            $res->assertStatus(200, "Employee GET {$path} failed with {$res->getStatusCode()}");
            if ($path === '/employee/attendance') {
                $res->assertSee('Cuti/Sakit/Izin');
            }
        }

        $forbiddenPaths = [
            '/worker-shifts',
            '/shift-overrides',
            '/worker-documents',
            '/attendance-devices',
            '/approvals/documents',
            '/users',
            '/roles',
        ];

        foreach ($forbiddenPaths as $path) {
            $res = $this->actingAs($this->employeeA)->get($path);
            $res->assertStatus(403, "Employee GET {$path} should be 403, got {$res->getStatusCode()}");
        }
    }

    #[Test]
    public function hr_cannot_escalate_to_super_admin_or_delete_super_admin(): void
    {
        $superAdminRole = Role::where('name', 'Super Admin')->firstOrFail();

        $this->actingAs($this->hrUser)
            ->get(route('admin.users.edit', $this->superAdmin->id))
            ->assertStatus(403);

        $this->actingAs($this->hrUser)
            ->delete(route('admin.users.destroy', $this->superAdmin->id))
            ->assertStatus(403);

        $this->actingAs($this->hrUser)
            ->put(route('admin.users.update', $this->employeeA->id), [
                'worker_id' => $this->employeeA->worker_id,
                'email' => $this->employeeA->email,
                'username' => $this->employeeA->username,
                'roles' => [$superAdminRole->id],
            ])
            ->assertStatus(403);
    }

    #[Test]
    public function deactivated_user_is_logged_out_immediately(): void
    {
        $this->employeeA->update(['is_active' => false]);

        $res = $this->actingAs($this->employeeA)->get('/employee/dashboard');
        $res->assertRedirect(route('login'));
        $this->assertGuest();
    }

    #[Test]
    public function role_and_department_crud_work_without_sql_or_array_key_errors(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('admin.roles.store'), [
                'name' => 'Koordinator',
                'permissions' => [],
            ])
            ->assertRedirect(route('admin.roles.index'));

        $this->assertDatabaseHas('roles', ['name' => 'Koordinator']);

        $this->actingAs($this->superAdmin)
            ->put(route('admin.master.departments.update', $this->deptA->id), [
                'name' => 'Keperawatan Updated',
                'code' => 'KEP',
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.master.departments.show', $this->deptA->id));

        $this->assertDatabaseHas('departments', ['id' => $this->deptA->id, 'name' => 'Keperawatan Updated']);
    }

    #[Test]
    public function same_day_leave_request_is_accepted_when_days_notice_is_zero(): void
    {
        $today = now()->format('Y-m-d');

        $res = $this->actingAs($this->employeeA)->post(route('employee.leaves.store'), [
            'leave_type_id' => $this->leaveType->id,
            'start_date' => $today,
            'end_date' => $today,
            'reason' => 'Keperluan mendesak hari ini',
        ]);

        $res->assertRedirect(route('employee.leaves.index'));
        $this->assertDatabaseHas('leave_requests', [
            'worker_id' => $this->employeeA->worker_id,
            'status' => 'pending',
        ]);
    }

    #[Test]
    public function business_trip_two_stage_approval_enforces_manager_then_hr(): void
    {
        $trip = BusinessTrip::create([
            'worker_id' => $this->employeeA->worker_id,
            'destination' => 'Jakarta',
            'purpose' => 'Pelatihan SIMRS',
            'start_date' => now()->addDays(3)->format('Y-m-d'),
            'end_date' => now()->addDays(5)->format('Y-m-d'),
            'status' => 'pending',
        ]);

        // HR cannot verify stage 1
        $this->actingAs($this->hrUser)
            ->post(route('approvals.business-trips.verify', $trip->id))
            ->assertSessionHas('error');
        $this->assertSame('pending', $trip->fresh()->status);

        // Manager verifies stage 1 -> manager_verified
        $this->actingAs($this->managerA)
            ->post(route('approvals.business-trips.verify', $trip->id))
            ->assertRedirect(route('approvals.business-trips.index'));
        $this->assertSame('manager_verified', $trip->fresh()->status);

        // Manager CANNOT approve stage 2
        $this->actingAs($this->managerA)
            ->post(route('approvals.business-trips.approve', $trip->id))
            ->assertSessionHas('error');
        $this->assertSame('manager_verified', $trip->fresh()->status);

        // HR approves stage 2 -> approved
        $this->actingAs($this->hrUser)
            ->post(route('approvals.business-trips.approve', $trip->id))
            ->assertRedirect(route('approvals.business-trips.index'));
        $this->assertSame('approved', $trip->fresh()->status);
    }

    #[Test]
    public function user_without_worker_does_not_hit_infinite_redirect_loop(): void
    {
        $orphanEmployee = $this->makeUser('orphan@test.com', 'orphan', 'Employee', $this->deptA);
        $orphanEmployee->worker->delete(); // soft-delete worker so $user->worker is null
        $orphanEmployee = $orphanEmployee->fresh();

        $this->actingAs($orphanEmployee)
            ->get('/')
            ->assertRedirect(route('profile.show'));

        $this->actingAs($orphanEmployee)
            ->get('/employee/dashboard')
            ->assertRedirect(route('profile.show'));
    }
}
