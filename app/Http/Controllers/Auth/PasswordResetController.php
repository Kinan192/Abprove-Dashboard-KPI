<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\IdentityAccess\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

/** "Lupa kata sandi": request a reset link by email, then set a new password from that link. */
class PasswordResetController extends Controller
{
    public function __construct(private PasswordReset $resets) {}

    public function send(Request $r)
    {
        $d = $r->validate(['identifier' => ['required', 'string', 'max:190']], [], ['identifier' => 'email atau NIP']);
        $this->resets->request($d['identifier']);

        // Same answer whether or not the account exists.
        return back()->with('status', 'Bila akun terdaftar dan aktif, tautan atur ulang kata sandi sudah dikirim ke email akun. Periksa juga folder spam. Tautan berlaku '.PasswordReset::MINUTES.' menit.');
    }

    public function edit(Request $r, string $token)
    {
        $email = (string) $r->query('email', '');

        return view('auth.login', ['mode' => 'reset', 'token' => $token, 'email' => $email,
            'valid' => $email !== '' && $this->resets->find($email, $token) !== null]);
    }

    public function update(Request $r)
    {
        $d = $r->validate([
            'token' => ['required', 'string', 'max:200'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'string', 'max:255', 'confirmed', Password::min(12)->letters()->numbers()],
        ], [], ['password' => 'kata sandi baru']);
        $this->resets->reset($d['email'], $d['token'], $d['password']);

        return redirect('/login')->with('status', 'Kata sandi berhasil diubah. Silakan masuk dengan kata sandi baru.');
    }
}
