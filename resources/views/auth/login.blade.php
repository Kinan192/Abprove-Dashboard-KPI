@extends('layouts.base')
@php
    $mode = $mode ?? (($forgot ?? false) ? 'forgot' : 'login');
    $titles = ['login' => ['Masuk', 'Masuk ke akun Anda'], 'forgot' => ['Lupa kata sandi', 'Kirim tautan atur ulang ke email akun'], 'reset' => ['Buat kata sandi baru', 'Atur ulang kata sandi akun Anda']];
    // Why the previous session ended: flashed by the server, or passed by the app after a 401 (?sesi=...).
    $reasons = ['perangkat-lain' => \App\Http\Middleware\ActiveContext::REPLACED, 'berakhir' => 'Sesi berakhir. Silakan masuk kembali.', 'sandi' => 'Kata sandi berhasil diubah. Semua perangkat sudah dikeluarkan; silakan masuk dengan kata sandi baru.'];
    $sessionNote = session('session_expired') ?? ($reasons[request('sesi')] ?? null);
@endphp
@section('title', $titles[$mode][0].' · ABprove')
@section('body-attributes') data-auth-page="{{ $mode }}" @endsection
@section('body')
<main class="login-grid">
    <section class="login-brand" aria-label="ABprove RS Awal Bros Botania">
        <x-abprove.brand :large="true"/>
        <div class="login-brand-copy"><p class="login-eyebrow">KPI Kinerja</p><h2>Penilaian kinerja bulanan yang rapi, terukur, dan transparan.</h2><p>Isi nilai, ajukan, dan pantau persetujuan KPI dalam satu ruang kerja.</p></div>
        <p class="text-xs text-muted">© RS Awal Bros Botania</p>
    </section>
    <section class="login-card-section">
        <div class="login-mark-mobile"><x-abprove.brand/></div>
        <div class="login-card">
            <h1>{{ $titles[$mode][0] }}</h1>
            <p class="mt-1 mb-6 text-sm text-muted">{{ $titles[$mode][1] }}</p>
            @if($errors->any())<div class="notice notice-error mb-5" role="alert">{{ $errors->first() }}</div>@endif
            @if(session('status'))<p class="notice notice-success mb-5" role="status">{{ session('status') }}</p>@endif
            @if($mode === 'login' && $sessionNote && ! session('status'))<p @class(['notice mb-5', request('sesi') === 'sandi' ? 'notice-success' : 'notice-warning']) role="status">{{ $sessionNote }}</p>@endif

            @if($mode === 'forgot')
                <p class="mb-5 text-sm leading-6 text-muted">Masukkan email atau NIP akun Anda. Tautan untuk membuat kata sandi baru akan dikirim ke email yang terdaftar dan berlaku 60 menit.</p>
                <form method="post" action="{{ url('/forgot-password') }}" data-auth-form>
                    @csrf
                    <label for="identifier" class="label">Email atau NIP</label><div class="login-input"><x-abprove.icon name="user"/><input id="identifier" name="identifier" type="text" value="{{ old('identifier') }}" autocomplete="username" required autofocus placeholder="nama@rs.co.id atau NIP"></div>
                    <button class="btn btn-primary mt-6 min-h-11 w-full text-sm" type="submit" data-busy-label="Mengirim tautan…">Kirim tautan atur ulang</button>
                </form>
                <p class="mt-5 text-xs leading-5 text-muted">Akun tanpa email atau email tidak diterima? Minta Admin mengatur ulang kata sandi Anda.</p>
                <a class="link mt-4 inline-flex items-center gap-2 text-sm" href="{{ url('/login') }}"><x-abprove.icon name="back"/>Kembali ke halaman masuk</a>

            @elseif($mode === 'reset')
                @if(! $valid)
                    <p class="notice notice-error mb-5" role="alert">Tautan atur ulang tidak valid, sudah dipakai, atau kedaluwarsa (berlaku 60 menit).</p>
                    <a class="btn btn-primary min-h-11 w-full text-sm" href="{{ url('/forgot-password') }}">Minta tautan baru</a>
                    <a class="link mt-5 inline-flex items-center gap-2 text-sm" href="{{ url('/login') }}"><x-abprove.icon name="back"/>Kembali ke halaman masuk</a>
                @else
                    <p class="mb-5 text-sm leading-6 text-muted">Akun: <strong class="text-ink">{{ $email }}</strong>. Setelah disimpan, semua perangkat yang masih masuk akan dikeluarkan.</p>
                    <form method="post" action="{{ url('/reset-password') }}" data-auth-form data-password-form>
                        @csrf
                        <input type="hidden" name="token" value="{{ $token }}">
                        <input type="hidden" name="email" value="{{ $email }}">
                        <input type="text" class="hidden" autocomplete="username" value="{{ $email }}" tabindex="-1" aria-hidden="true">
                        <label for="password" class="label">Kata sandi baru</label>
                        <div class="login-input"><x-abprove.icon name="lock"/><input id="password" name="password" type="password" required autocomplete="new-password" autofocus placeholder="Minimal 12 karakter" data-password-new aria-describedby="password-rules"><button class="icon-button" type="button" data-password-toggle="password" aria-label="Tampilkan kata sandi"><x-abprove.icon name="eye"/></button></div>
                        <div class="password-meter mt-2" aria-hidden="true"><span data-password-meter="password"></span></div>
                        <ul id="password-rules" class="password-rules" data-password-rules="password" aria-live="polite">
                            <li data-rule="length">Minimal 12 karakter</li><li data-rule="letter">Mengandung huruf</li><li data-rule="number">Mengandung angka</li>
                            <li class="password-strength" data-password-strength="password">Kekuatan: -</li>
                        </ul>
                        <label for="password_confirmation" class="label mt-5">Ulangi kata sandi baru</label>
                        <div class="login-input"><x-abprove.icon name="lock"/><input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" placeholder="Ketik ulang kata sandi baru" data-password-confirm="password" aria-describedby="password_confirmation-match"><button class="icon-button" type="button" data-password-toggle="password_confirmation" aria-label="Tampilkan kata sandi"><x-abprove.icon name="eye"/></button></div>
                        <p id="password_confirmation-match" class="password-match" data-password-match="password_confirmation" aria-live="polite" hidden></p>
                        <button class="btn btn-primary mt-6 min-h-11 w-full text-sm" type="submit" data-password-submit data-busy-label="Menyimpan…" disabled>Simpan kata sandi baru</button>
                    </form>
                    <a class="link mt-5 inline-flex items-center gap-2 text-sm" href="{{ url('/login') }}"><x-abprove.icon name="back"/>Kembali ke halaman masuk</a>
                @endif

            @else
                <form method="post" action="{{ url('/login') }}" data-auth-form>
                    @csrf
                    <label for="identifier" class="label">Email atau NIP</label><div class="login-input"><x-abprove.icon name="user"/><input id="identifier" name="identifier" type="text" value="{{ old('identifier') }}" autocomplete="username" required autofocus placeholder="nama@rs.co.id atau NIP"></div>
                    <label for="password" class="label mt-5">Kata sandi</label><div class="login-input"><x-abprove.icon name="lock"/><input id="password" name="password" type="password" required autocomplete="current-password" placeholder="Masukkan kata sandi"><button class="icon-button" type="button" data-password-toggle="password" aria-label="Tampilkan kata sandi"><x-abprove.icon name="eye"/></button></div>
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3"><label class="flex items-center gap-2 text-sm"><input class="size-[18px] accent-primary" type="checkbox" name="remember">Ingat saya</label><a class="link text-sm" href="{{ url('/forgot-password') }}">Lupa kata sandi?</a></div>
                    <button class="btn btn-primary mt-6 min-h-11 w-full text-sm" type="submit" data-login-submit data-busy-label="Memeriksa akun…">Masuk</button>
                </form>
                <p class="mt-5 text-xs leading-5 text-muted">Satu akun hanya aktif di satu perangkat. Masuk di perangkat baru akan mengeluarkan sesi di perangkat lain.</p>
            @endif
        </div>
        <p class="text-center text-xs text-muted">Sistem Penilaian Kinerja Bulanan</p>
    </section>
</main>
<div id="toast-stack" class="fixed right-4 bottom-5 z-50 max-w-[calc(100vw-32px)]" aria-live="polite"></div>
@endsection
