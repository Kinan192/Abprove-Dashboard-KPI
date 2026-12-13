{{-- To the unit head when the division head returns staff assessments. Variables: $subject, $period, $recipientName,
     $area, $by, $staff (list of name, position, reason, notes [KPI name => note]), $dueLabel, $actionUrl,
     $profileUrl, $localLink. --}}
@php($t = config('mail_theme'))
@php($count = count($staff))
<x-mail.layout
    :title="$subject"
    :preheader="($count === 1 ? 'Penilaian '.$staff[0]['name'] : $count.' penilaian staf').' dikembalikan untuk diperbaiki. Ajukan ulang sebelum '.$dueLabel.'.'"
    :eyebrow="'Penilaian dikembalikan · '.$period"
    :heading="$count === 1 ? 'Penilaian dikembalikan' : $count.' penilaian dikembalikan'"
    :lead="'<strong>'.e($by).'</strong> (Kepala Divisi) mengembalikan '.($count === 1 ? 'penilaian berikut' : 'penilaian staf berikut').'. Perbaiki sesuai catatan, lalu ajukan ulang.'"
    :profile-url="$profileUrl"
    :fallback-url="$actionUrl"
    :local-link="$localLink">

    <x-mail.section :top="20"><x-mail.recipient :name="$recipientName" role="Kepala Unit/Ruang" :area="$area"/></x-mail.section>

    <x-mail.section :top="12">
        <x-mail.callout tone="warn" label="Ajukan ulang paling lambat" :value="$dueLabel" badge="Perlu perbaikan">Penilaian yang belum diajukan ulang saat periode ditutup ditandai <strong>Tidak dinilai</strong>.</x-mail.callout>
    </x-mail.section>

    @foreach ($staff as $person)
    <x-mail.section :top="$loop->first ? 24 : 16" :label="$loop->first ? ($count === 1 ? 'Catatan Kepala Divisi' : 'Staf yang dikembalikan') : null">
        <p style="margin:0;font-size:15px;font-weight:700;line-height:22px;color:{{ $t['ink'] }};word-break:break-word">{{ $person['name'] }}</p>
        <p style="margin:0 0 10px;font-size:13px;line-height:20px;color:{{ $t['muted'] }};word-break:break-word">{{ $person['position'] }}</p>
        <x-mail.quote label="Alasan pengembalian">{{ $person['reason'] }}</x-mail.quote>
        @if ($person['notes'])
        <div style="margin-top:12px"><x-mail.facts :rows="$person['notes']"/></div>
        @endif
        <p style="margin:8px 0 0;font-size:12px;line-height:18px;color:{{ $t['muted'] }}">{{ $person['notes'] ? 'Hanya KPI yang diberi catatan yang dibuka untuk diubah. KPI lainnya tetap memakai nilai yang sudah diajukan.' : 'Seluruh KPI dibuka kembali untuk diperbaiki.' }}</p>
    </x-mail.section>
    @endforeach

    <x-mail.section :top="24"><x-mail.button :href="$actionUrl" :label="$count === 1 ? 'Perbaiki penilaian' : 'Buka penilaian staf'"/></x-mail.section>
</x-mail.layout>
