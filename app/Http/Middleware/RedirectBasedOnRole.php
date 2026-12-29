<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectBasedOnRole
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth()->user();

        // If user not authenticated, continue
        if (!$user) {
            return $next($request);
        }

        $currentPath = $request->path();

        // If accessing /dashboard - check permission
        if ($currentPath === 'dashboard') {
            if ($user->can('dashboard.admin')) {
                return $next($request);
            }
            if ($user->can('dashboard.hr')) {
                return redirect()->route('hr.dashboard');
            }
            if ($user->can('dashboard.manager')) {
                return redirect()->route('manager.dashboard');
            }
            if ($user->can('dashboard.employee') && $user->worker) {
                return redirect()->route('employee.dashboard');
            }

            return redirect()->route('profile.show');
        }

        // If accessing /employee/* - allow employee/hr/manager who have a linked worker profile
        if (str_starts_with($currentPath, 'employee/')) {
            $canUsePortal = $user->can('dashboard.employee')
                || $user->can('dashboard.hr')
                || $user->can('dashboard.manager');

            if ($canUsePortal && $user->worker) {
                return $next($request);
            }

            if ($user->can('dashboard.admin')) {
                return redirect()->route('admin.dashboard');
            }
            if ($user->can('dashboard.hr')) {
                return redirect()->route('hr.dashboard');
            }
            if ($user->can('dashboard.manager')) {
                return redirect()->route('manager.dashboard');
            }

            return redirect()->route('profile.show')
                ->with('error', 'Akun Anda belum terhubung dengan data pegawai.');
        }

        return $next($request);
    }
}
