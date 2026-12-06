<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\MutationRequest;
use App\Services\Admin\AccountService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AccountRequest extends MutationRequest
{
    public function rules(): array
    {
        if ($this->isMethod('DELETE')) {
            return $this->baseRules();
        }
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        // Same rules as resources/js/admin/account-rules.js (shown under each field before sending).
        return $this->baseRules() + [
            'name' => [$required, 'string', 'min:3', 'max:160', 'regex:'.self::NAME],
            'email' => [$required, 'string', 'max:190', 'email:rfc', 'regex:'.self::EMAIL],
            'login_nip' => [$required, 'string', 'min:3', 'max:64', 'regex:'.self::NIP],
            'role_key' => [$required, Rule::in(AccountService::ROLES)],
            'password' => [$required, 'string', 'max:255', Password::min(12)->letters()->numbers()],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** Letters (any script), spaces and the punctuation of names and titles: "dr. Rina, Sp.PD", "Nur'aini". */
    private const NAME = "/^[\\pL\\pM\\s.,'’-]+$/u";

    private const NIP = '/^[A-Za-z0-9._-]+$/';

    /** A deliverable address: something@domain.tld (rejects "nama@gmail"). */
    private const EMAIL = '/^[^\s@]+@[^\s@]+\.[A-Za-z]{2,}$/';

    public function messages(): array
    {
        return [
            'name.required' => 'Nama lengkap wajib diisi.',
            'name.min' => 'Nama lengkap minimal 3 karakter.',
            'name.max' => 'Nama lengkap maksimal 160 karakter.',
            'name.regex' => 'Nama lengkap hanya boleh berisi huruf, spasi, titik, koma, apostrof atau tanda hubung (tanpa angka dan simbol lain).',
            'login_nip.required' => 'NIP login wajib diisi.',
            'login_nip.min' => 'NIP login minimal 3 karakter.',
            'login_nip.max' => 'NIP login maksimal 64 karakter.',
            'login_nip.regex' => 'NIP login hanya boleh berisi huruf, angka, titik, garis bawah atau tanda hubung, tanpa spasi.',
            'email.required' => 'Email wajib diisi.',
            'email.max' => 'Email maksimal 190 karakter.',
            'email.email' => 'Format email tidak valid. Contoh: nama@rsabotania.co.id',
            'email.regex' => 'Format email tidak valid. Contoh: nama@rsabotania.co.id',
            'role_key.required' => 'Pilih role akun.',
            'password.required' => 'Kata sandi wajib diisi.',
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'nama lengkap', 'login_nip' => 'NIP login', 'role_key' => 'role', 'password' => 'kata sandi'];
    }
}
