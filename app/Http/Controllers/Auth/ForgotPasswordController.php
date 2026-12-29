<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Worker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

class ForgotPasswordController extends Controller
{
    /**
     * Show the forgot password form.
     */
    public function showLinkRequestForm()
    {
        return view('auth.forgot-password');
    }

    /**
     * Handle sending the password reset link.
     */
    public function sendResetLinkEmail(\App\Http\Requests\Auth\ForgotPasswordRequest $request)
    {

        $inputEmail = strtolower(trim((string) $request->input('email')));

        $targetUser = User::query()
            ->where('email', $inputEmail)
            ->first();

        if (!$targetUser) {
            $worker = Worker::query()
                ->where('email', $inputEmail)
                ->with('user')
                ->first();

            if ($worker && $worker->user) {
                $targetUser = $worker->user;
            }
        }

        // Jangan ungkap apakah email terdaftar atau nonaktif (mencegah enumerasi akun).
        if (!$targetUser || !$targetUser->is_active) {
            return back()->with('status', 'Jika email terdaftar dan aktif, link reset kata sandi telah dikirim ke email Anda.');
        }

        $status = Password::sendResetLink(
            ['email' => $targetUser->email]
        );

        return $status === Password::RESET_LINK_SENT
            ? back()->with('status', 'Jika email terdaftar dan aktif, link reset kata sandi telah dikirim ke email Anda.')
            : back()->withErrors(['email' => $this->getStatusMessage($status)]);
    }

    /**
     * Get human-readable status message in Indonesian.
     */
    protected function getStatusMessage(string $status): string
    {
        return match ($status) {
            Password::INVALID_USER => 'Email tidak ditemukan dalam sistem. Gunakan email akun yang terdaftar untuk login.',
            Password::RESET_THROTTLED => 'Terlalu banyak permintaan. Silakan tunggu beberapa saat.',
            default => 'Terjadi kesalahan. Silakan coba lagi.',
        };
    }
}
