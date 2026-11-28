<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class GoogleAuthController extends Controller
{
    /**
     * Arahkan user ke halaman login Google.
     */
    public function redirect()
    {
        return Socialite::driver('google')->redirect();
    }

    /**
     * Google mengembalikan user ke sini setelah login.
     */
    public function callback()
    {
        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (\Throwable $e) {
            Log::warning('Login Google gagal: ' . $e->getMessage());

            return redirect()->route('login')
                ->with('error', 'Login dengan Google gagal. Silakan coba lagi.');
        }

        // 1. Cari berdasarkan google_id (user yang pernah login lewat Google).
        $user = User::where('google_id', $googleUser->getId())->first();

        // 2. Kalau belum ada, cari berdasarkan email (user yang daftar manual).
        if (! $user) {
            $user = User::where('email', $googleUser->getEmail())->first();

            if ($user) {
                // Hubungkan akun lama dengan akun Google-nya.
                $user->update(['google_id' => $googleUser->getId()]);
            }
        }

        // 3. Kalau tetap belum ada, buat akun customer baru.
        if (! $user) {
            $user = User::create([
                'name' => $googleUser->getName() ?: $googleUser->getEmail(),
                'email' => $googleUser->getEmail(),
                'google_id' => $googleUser->getId(),
                'email_verified_at' => now(),
                'password' => Str::random(32), // otomatis di-hash oleh cast 'hashed'
                'role' => 'customer',
            ]);
        }

        Auth::login($user, true);
        request()->session()->regenerate();

        return redirect()->intended(
            $user->isAdmin() ? route('admin.dashboard') : '/'
        );
    }
}