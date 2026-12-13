{{-- To the unit head when staff assessments became Final with scores the division head corrected. Variables: $subject,
     $period, $recipientName, $area, $by, $auto (finalized at period close), $staff (list of name, position,
     proposal, final, category, changes [name, from, to, note]), $actionUrl, $profileUrl, $localLink. --}}
@php($t = config('mail_theme'))
@php($count = count($staff))
<x-mail.layout
    :title="$subject"
    :preheader="($count === 1 ? 'Nilai '.$staff[0]['name'] : 'Nilai '.$count.' staf').' diubah Kepala Divisi dan sudah Final.'"
    :eyebrow="'Nilai dikoreksi · '.$period"
    :heading="'Nilai dikoreksi dan difinalkan'"
    :lead="'<strong>'.e($by).'</strong> (Kepala Divisi) mengubah nilai yang Anda ajukan untuk '.($count === 1 ? 'penilaian berikut' : $count.' staf berikut').'. '.($auto ? 'Penilaian difinalkan otomatis saat periode ditutup dengan nilai koreksi tersebut.' : 'Penilaian sudah difinalkan dengan nilai koreksi tersebut.')"
    :profile-url="$profileUrl"
    :fallback-url="$actionUrl"
    :local-link="$localLink">

    <x-mail.section :top="20"><x-mail.recipient :name="$recipientName" role="Kepala Unit/Ruang" :area="$area"/></x-mail.section>

    @foreach ($staff as $person)
    <x-mail.section :top="$loop->first ? 24 : 20" :label="$loop->first ? ($count === 1 ? 'Hasil penilaian' : 'Staf yang nilainya dikoreksi') : null">
        <p style="margin:0;font-size:15px;font-weight:700;line-height:22px;color:{{ $t['ink'] }};word-break:break-word">{{ $person['name'] }}</p>
        <p style="margin:0 0 10px;font-size:13px;line-height:20px;color:{{ $t['muted'] }};word-break:break-word">{{ $person['position'] }}</p>
        <x-mail.callout tone="brand" label="Nilai Final" :value="$person['final'].' · '.$person['category']" badge="Final">Nilai yang Anda ajukan: <strong>{{ $person['proposal'] }}</strong>.</x-mail.callout>
        <p style="margin:14px 0 8px;font-size:11px;font-weight:600;line-height:16px;letter-spacing:1px;text-transform:uppercase;color:{{ $t['faint'] }}">KPI yang diubah</p>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate;border-spacing:0;border:1px solid {{ $t['line'] }};border-radius:8px">
            @foreach ($person['changes'] as $change)
            <tr><td style="padding:10px 16px;{{ $loop->last ? '' : 'border-bottom:1px solid '.$t['line'].';' }}">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse"><tr>
                    <td valign="top" style="font-size:13px;font-weight:600;line-height:20px;color:{{ $t['ink'] }};word-break:break-word">{{ $change['name'] }}</td>
                    <td valign="top" align="right" style="padding-left:12px;white-space:nowrap;font-size:13px;line-height:20px;color:{{ $t['muted'] }}"><span style="text-decoration:line-through">{{ $change['from'] }}</span> &rarr; <strong style="color:{{ $t['ink'] }}">{{ $change['to'] }}</strong></td>
                </tr></table>
                @if ($change['note'])<p style="margin:4px 0 0;font-size:13px;line-height:20px;color:{{ $t['body'] }};word-break:break-word">Catatan: {{ $change['note'] }}</p>@endif
            </td></tr>
            @endforeach
        </table>
    </x-mail.section>
    @endforeach

    <x-mail.section :top="24">
        <x-mail.button :href="$actionUrl" :label="$count === 1 ? 'Lihat penilaian' : 'Buka penilaian staf'"/>
        <p style="margin:12px 0 0;font-size:13px;line-height:20px;color:{{ $t['muted'] }}">Nilai Final sudah terkunci. Email ini hanya pemberitahuan; tidak ada yang perlu diajukan ulang.</p>
    </x-mail.section>
</x-mail.layout>
