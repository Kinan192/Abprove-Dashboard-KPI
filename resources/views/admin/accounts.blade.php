@extends('layouts.app')
@section('content')
@php($roles = \App\Services\Admin\AccountService::ROLE_LABELS)
<div class="page-content page-stack admin-page" data-admin-accounts>
    <div class="toolbar">
        <div class="compact-heading"><h2 class="lead">Akun pengguna</h2><p class="mt-2 text-sm text-muted">Akun login Super HC, Kepala Divisi, Kepala Unit/Ruang dan Admin. Kepala Divisi/Unit dapat masuk setelah ditunjuk Super HC sebagai kepala area.</p></div>
        <button class="btn btn-primary" type="button" data-account-new><x-abprove.icon name="plus"/>Tambah akun</button>
    </div>
    <section class="card table-card admin-card">
        <div class="card-toolbar">
            <div class="admin-card-title"><h3 class="section-title">Daftar akun</h3><span class="admin-count" data-account-stats aria-live="polite"></span></div>
            <div class="table-tools">
                <label class="inline-filter"><span>Role</span><select class="field" data-filter="role" aria-label="Filter role"><option value="">Semua role</option>@foreach($roles as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
                <label class="inline-filter"><span>Status</span><select class="field" data-filter="status" aria-label="Filter status"><option value="">Semua status</option><option value="active">Aktif</option><option value="inactive">Nonaktif</option></select></label>
                <input class="field" type="search" data-filter="search" placeholder="Cari nama, email atau NIP" aria-label="Cari akun">
            </div>
        </div>
        <div class="table-wrap"><table class="data-table admin-table admin-accounts-table"><thead><tr><th>Nama / NIP login</th><th>Email</th><th>Role</th><th>Penugasan</th><th>Login terakhir</th><th>Status</th><th class="numeric">Tindakan</th></tr></thead><tbody data-account-rows></tbody></table></div>
        <div data-account-pager></div>
    </section>
</div>
@push('dialogs')
<x-abprove.dialog id="account-form-dialog" title="Akun pengguna" :narrow="true">
    <form id="account-form" method="post" class="space-y-4" novalidate data-password-form>
        <input type="hidden" name="id">
        <x-abprove.flow-input name="name" label="Nama lengkap" :required="true" maxlength="160" autocomplete="off"/>
        <x-abprove.flow-input name="login_nip" label="NIP login" :required="true" maxlength="64" autocomplete="off"/>
        <x-abprove.flow-input name="email" label="Email" type="email" :required="true" maxlength="190" autocomplete="off" hint="Dipakai untuk login dan menerima email pengingat."/>
        <x-abprove.flow-input name="role_key" label="Role akses" type="select" :required="true">@foreach($roles as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</x-abprove.flow-input>
        <div data-password-field>
            <x-abprove.password-input name="password" id="account-password" label="Kata sandi awal" :required="true" :rules="true" maxlength="255"/>
            <button class="link mt-2 inline-flex items-center gap-1.5 text-xs" type="button" data-password-generate="account-password" data-no-busy><x-abprove.icon name="refresh"/>Buat kata sandi acak</button>
            <p class="mt-1 text-xs text-muted">Klik ikon mata untuk melihat kata sandi sebelum disimpan, lalu sampaikan ke pemilik akun secara pribadi.</p>
        </div>
        <label class="flex items-center gap-3 text-sm"><input type="checkbox" name="is_active" checked class="size-4 accent-primary">Aktif</label>
        <p class="notice text-xs" data-role-hint></p>
        <p data-form-error hidden class="notice notice-error" role="alert"></p>
    </form>
    <x-slot:footer><button class="btn" type="button" data-dialog-close>Batal</button><button class="btn btn-primary" type="submit" form="account-form">Simpan</button></x-slot:footer>
</x-abprove.dialog>
<x-abprove.dialog id="password-reset-dialog" title="Atur ulang kata sandi" :narrow="true">
    <form id="password-reset-form" method="post" class="space-y-4" novalidate data-password-form>
        <input type="hidden" name="id">
        <p class="text-sm text-muted" data-reset-name></p>
        <div>
            <x-abprove.password-input name="password" id="reset-password" label="Kata sandi baru" :required="true" :rules="true" maxlength="255"/>
            <button class="link mt-2 inline-flex items-center gap-1.5 text-xs" type="button" data-password-generate="reset-password" data-no-busy><x-abprove.icon name="refresh"/>Buat kata sandi acak</button>
            <p class="mt-1 text-xs text-muted">Semua sesi aktif akun ini akan diakhiri. Pemilik akun juga bisa mengatur ulang sendiri lewat “Lupa kata sandi?” di halaman masuk.</p>
        </div>
        <p data-form-error hidden class="notice notice-error" role="alert"></p>
    </form>
    <x-slot:footer><button class="btn" type="button" data-dialog-close>Batal</button><button class="btn btn-primary" type="submit" form="password-reset-form">Simpan kata sandi</button></x-slot:footer>
</x-abprove.dialog>
@endpush
@endsection
