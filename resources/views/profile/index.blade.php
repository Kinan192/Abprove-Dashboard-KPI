@extends('layouts.app')
@section('content')
@php($account=$vm->actor)
<div class="page-content mx-auto max-w-[1060px] page-stack reference-profile compact-workspace" data-panel-group data-default-panel="profile">
<x-abprove.tabs :items="['profile'=>'Data diri','security'=>'Keamanan','preferences'=>'Pemberitahuan']" active="profile" label="Bagian profil"/>
<section class="card" id="profile" data-panel="profile"><div class="flex flex-wrap items-center gap-5 border-b border-line profile-avatar-header"><span class="avatar" data-profile-avatar>{{ \App\ViewModels\AbproveDesign::initials($vm->actor['nama']) }}</span><div class="grow"><h2 class="text-xl font-semibold tracking-[-0.02em]" data-profile-name>{{ $vm->actor['nama'] }}</h2><p class="mt-1 text-sm text-muted">{{ $vm->actor['short'] }}, {{ $vm->scope() }}</p></div><label class="btn btn-small cursor-pointer"><x-abprove.icon name="user"/><span class="photo-label">Ganti foto</span><input type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" data-avatar-file></label></div>
<form data-local-form="profile" method="post"><div class="grid gap-5 p-6 min-[850px]:grid-cols-2"><x-abprove.flow-input name="name" label="Nama lengkap" :value="$vm->actor['nama']" :required="true" maxlength="160"/><label><span class="label">{{ $vm->role==='ku'?'Unit':'Divisi' }}</span><input class="field bg-subtle! text-muted" value="{{ $vm->scope() }}" readonly aria-readonly="true"></label><x-abprove.flow-input name="email" label="Email" type="email" :value="$account['email']??''" :required="true"/><x-abprove.flow-input name="phone" label="Nomor HP" type="tel" placeholder="+62 812 1234 7800"/></div><div class="dialog-footer"><button class="btn" type="reset">Batal</button><button class="btn btn-primary" type="submit">Simpan</button></div></form></section>
<section class="card" id="security" data-panel="security" hidden>
    <div class="border-b border-line px-6 py-4">
        <h2 class="section-title">Ubah kata sandi</h2>
        <p class="mt-0.5 text-xs text-muted">Masukkan kata sandi saat ini, lalu buat kata sandi baru. Setelah disimpan, semua perangkat (termasuk perangkat ini) dikeluarkan dan Anda masuk kembali dengan kata sandi baru.</p>
    </div>
    <form data-local-form="password" data-password-form method="post" novalidate>
        <div class="grid gap-6 p-6 min-[900px]:grid-cols-[minmax(0,1fr)_minmax(0,300px)]">
            <div class="grid max-w-[480px] content-start gap-5">
                <input type="text" class="hidden" name="username" autocomplete="username" value="{{ $account['email'] ?? '' }}" tabindex="-1" aria-hidden="true">
                <div>
                    <x-abprove.password-input name="current_password" id="profile-current-password" label="Kata sandi saat ini" autocomplete="current-password" :required="true"/>
                    <a class="link mt-1.5 inline-block text-xs" href="{{ url('/forgot-password') }}">Lupa kata sandi saat ini?</a>
                </div>
                <x-abprove.password-input name="new_password" id="profile-new-password" label="Kata sandi baru" :required="true" :rules="true" current="profile-current-password" maxlength="255"/>
                <x-abprove.password-input name="confirmation" id="profile-confirm-password" label="Ulangi kata sandi baru" :required="true" confirms="profile-new-password" maxlength="255"/>
                <p class="notice notice-error" data-form-error hidden role="alert"></p>
            </div>
            <aside class="h-fit rounded-card border border-line bg-subtle p-4 text-xs leading-5 text-muted" aria-label="Tips kata sandi">
                <p class="mb-2 flex items-center gap-2 text-[13px] font-semibold text-ink"><x-abprove.icon name="lock"/>Tips kata sandi aman</p>
                <ul class="list-disc space-y-1 pl-4">
                    <li>Gunakan kombinasi huruf besar, huruf kecil, angka, dan simbol.</li>
                    <li>Hindari tanggal lahir, NIP, nama, atau kata sandi bawaan.</li>
                    <li>Jangan pakai kata sandi yang sama dengan akun lain.</li>
                    <li>Jangan bagikan kata sandi, termasuk kepada Admin.</li>
                </ul>
            </aside>
        </div>
        <div class="dialog-footer"><button class="btn" type="reset">Kosongkan</button><button class="btn btn-primary" type="submit" data-password-submit disabled>Ubah kata sandi</button></div>
    </form>
</section>
<section class="card" id="preferences" data-panel="preferences" hidden>
    <div class="border-b border-line px-6 py-4"><h2 class="section-title">Pemberitahuan</h2><p class="mt-0.5 text-xs text-muted">Perubahan tersimpan otomatis saat pilihan diubah.</p></div>
    <div class="p-6"><label class="flex items-start gap-3 text-sm"><input type="checkbox" class="mt-0.5 size-4 accent-primary" checked data-profile-notification aria-describedby="notification-preference-help"><span><span class="block font-semibold text-ink">Terima email pengingat penilaian KPI</span><span id="notification-preference-help" class="mt-1 block text-xs text-muted">Bila dimatikan, akun ini dilewati saat Admin mengirim pengingat email.</span></span></label></div>
</section>
</div>
@endsection
