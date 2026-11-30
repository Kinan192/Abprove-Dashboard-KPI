{{-- "Lupa kata sandi" link. Variables: $subject, $recipientName, $actionUrl, $minutes, $localLink. --}}
<x-mail.layout
    :title="$subject"
    :preheader="'Tautan atur ulang kata sandi ABprove, berlaku '.$minutes.' menit.'"
    eyebrow="Keamanan akun"
    heading="Atur ulang kata sandi"
    :lead="e('Kami menerima permintaan untuk mengatur ulang kata sandi akun ABprove Anda. Buat kata sandi baru melalui tombol di bawah.')"
    :fallback-url="$actionUrl"
    :local-link="$localLink">

    <x-mail.section :top="20"><p style="margin:0;font-size:15px;line-height:22px">Halo, <strong>{{ $recipientName }}</strong>.</p></x-mail.section>

    <x-mail.section :top="24">
        <x-mail.button :href="$actionUrl" label="Buat kata sandi baru"/>
    </x-mail.section>

    <x-mail.section :top="20">
        <x-mail.callout tone="warn" label="Masa berlaku tautan" :value="$minutes.' menit'">Tautan hanya bisa dipakai sekali. Setelah kata sandi diubah, semua perangkat yang masih masuk dengan akun ini akan dikeluarkan.</x-mail.callout>
    </x-mail.section>

    <x-mail.section :top="16">
        <p style="margin:0;font-size:13px;line-height:20px;color:{{ config('mail_theme.muted') }}">Tidak merasa meminta? Abaikan email ini. Kata sandi Anda tetap sama dan tidak ada perubahan pada akun.</p>
    </x-mail.section>
</x-mail.layout>
