<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;

class GoogleController extends Controller
{
    public function redirect()
    {
        // Selalu tampilkan pilihan akun, biar bisa ganti akun Google
        return Socialite::driver('google')->with(['prompt' => 'select_account'])->redirect();
    }

    public function callback()
    {
        try {
            $googleUser = Socialite::driver('google')->stateless()->user();
        } catch (\Throwable $e) {
            // Misal: login dibatalkan, atau halaman callback di-refresh (kode Google cuma sekali pakai)
            report($e);

            return Auth::check()
                ? redirect()->route('dashboard')
                : redirect()->route('landing')->with('error', 'Login Google gagal. Silakan coba lagi.');
        }

        $user = User::where('email', $googleUser->getEmail())->first();

        if ($user) {
            $user->update([
                'google_id' => $googleUser->getId(),
                'avatar' => $googleUser->getAvatar(),
            ]);
        } else {
            $user = User::create([
                'name' => $googleUser->getName() ?: $googleUser->getNickname(),
                'email' => $googleUser->getEmail(),
                'google_id' => $googleUser->getId(),
                'avatar' => $googleUser->getAvatar(),
                'password' => null,
            ]);
        }

        // Buang buku aktif milik akun sebelumnya
        session()->forget('current_book_id');

        Auth::login($user, remember: true);

        // Otomatis proses semua undangan kolaborasi yang cocok dengan email ini
        $this->attachPendingInvitations($user);

        return redirect()->intended(route('dashboard'));
    }

    protected function attachPendingInvitations(User $user): void
    {
        $invitations = Invitation::where('email', $user->email)
            ->where('status', 'pending')
            ->get();

        foreach ($invitations as $invitation) {
            DB::table('book_members')->updateOrInsert(
                ['book_id' => $invitation->book_id, 'user_id' => $user->id],
                ['role' => 'member', 'created_at' => now(), 'updated_at' => now()]
            );

            $invitation->update(['status' => 'accepted']);

            // Buku dari undangan terakhir dijadikan buku aktif
            session(['current_book_id' => $invitation->book_id]);
        }
    }
}
