<?php

namespace App\Services\IdentityAccess;

use App\Mail\KpiNoticeMail;
use App\Models\User;
use App\Services\Audit\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Self-service password reset: the account owner asks for a link by email or login NIP, receives it at the
 * account email and sets a new password. Admin can still reset any password from Akun pengguna.
 * The response never tells whether an account exists. Tokens are random, stored hashed, single use and valid
 * for 60 minutes; a new password signs the account out everywhere.
 */
class PasswordReset
{
    public const MINUTES = 60;

    public function __construct(private BetterAuth $auth, private AuditWriter $audit) {}

    /** Sends a reset link when the identifier belongs to exactly one active account with an email. */
    public function request(string $identifier): void
    {
        $identifier = trim($identifier);
        $matches = User::where('email', $identifier)->orWhere('login_nip', $identifier)->limit(2)->get();
        $user = $matches->count() === 1 ? $matches->first() : null;
        if (! $user || ! $user->is_active || ! $user->email) {
            return;
        }
        $token = Str::random(64);
        DB::table('password_reset_tokens')->upsert(
            [['user_id' => $user->id, 'token_hash' => hash('sha256', $token), 'created_at' => now()]],
            ['user_id'], ['token_hash', 'created_at'],
        );
        try {
            // Sent whatever the email preference: it is an account security message, not a reminder.
            Mail::to($user->email, $user->name)->send(new KpiNoticeMail('Atur ulang kata sandi ABprove', 'emails.password-reset', [
                'recipientName' => $user->name,
                'actionUrl' => url('/reset-password/'.$token).'?email='.rawurlencode($user->email),
                'minutes' => self::MINUTES,
            ]));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** The account a valid, unexpired token belongs to, or null. */
    public function find(string $email, string $token): ?User
    {
        $user = User::where('email', $email)->first();
        $row = $user ? DB::table('password_reset_tokens')->where('user_id', $user->id)->first() : null;
        if (! $row || ! hash_equals($row->token_hash, hash('sha256', $token))
            || now()->diffInMinutes($row->created_at, true) > self::MINUTES || ! $user->is_active) {
            return null;
        }

        return $user;
    }

    /** Sets the new password, consumes the token and signs the account out on every device. */
    public function reset(string $email, string $token, string $password): void
    {
        DB::transaction(function () use ($email, $token, $password) {
            $user = $this->find($email, $token);
            if (! $user) {
                throw ValidationException::withMessages(['email' => 'Tautan atur ulang tidak berlaku atau sudah kedaluwarsa. Minta tautan baru.']);
            }
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $user->password = $password;
            $user->save();
            DB::table('password_reset_tokens')->where('user_id', $user->id)->delete();
            $this->auth->revokeSessions($user->id);
            $this->audit->record(new AccessContext($user->id, $user->role_key, 0, null, null, now()->format('Y-m-d H:i:s.u')),
                'user', $user->id, 'password.reset_self', null, ['id' => $user->id]);
        });
    }
}
