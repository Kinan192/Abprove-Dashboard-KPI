@extends('layouts.app')
@section('content')
@php($guide = \App\Support\UserGuide::for($vm->role))
<div class="page-content mx-auto w-full max-w-[1120px]" data-guide>
    <header class="mb-6">
        <p class="mb-1 text-xs font-semibold tracking-[0.08em] text-link uppercase">{{ $guide['title'] }}</p>
        <h2 class="lead">Cara memakai ABprove</h2>
        <p class="mt-2 max-w-[72ch] text-sm leading-6 text-muted">{{ $guide['intro'] }}</p>
        <label class="relative mt-4 block max-w-md">
            <span class="sr-only">Cari di panduan</span>
            <x-abprove.icon name="search" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-muted"/>
            <input class="field pl-9" type="search" data-guide-search placeholder="Cari fitur, misalnya: draft, perpanjangan, ekspor" autocomplete="off">
        </label>
    </header>

    <section class="card card-pad mb-6" aria-labelledby="guide-flow" data-guide-flow>
        <h3 id="guide-flow" class="section-title">Alur kerja singkat</h3>
        <ol class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach($guide['flow'] as [$title, $body])
                <li class="flex gap-3">
                    <span class="avatar size-8! shrink-0 text-[13px]!" aria-hidden="true">{{ $loop->iteration }}</span>
                    <span class="min-w-0"><strong class="block text-[13px] font-semibold">{{ $title }}</strong><span class="mt-1 block text-xs leading-5 text-muted">{{ $body }}</span></span>
                </li>
            @endforeach
        </ol>
    </section>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-[220px_minmax(0,1fr)]">
        <nav class="lg:sticky lg:top-20 lg:self-start" aria-label="Daftar isi panduan">
            <p class="mb-2 text-[11px] font-semibold tracking-[0.08em] text-muted uppercase">Daftar isi</p>
            <ul class="flex gap-1 overflow-x-auto pb-1 lg:flex-col lg:overflow-visible lg:pb-0">
                @foreach($guide['sections'] as $section)
                    <li data-guide-toc="{{ $section['id'] }}"><a class="block rounded-md px-2.5 py-1.5 text-[13px] whitespace-nowrap text-muted no-underline transition-colors hover:bg-subtle hover:text-ink aria-[current=true]:bg-subtle aria-[current=true]:font-semibold aria-[current=true]:text-ink lg:whitespace-normal" href="#{{ $section['id'] }}">{{ $section['title'] }}</a></li>
                @endforeach
                @if($guide['statuses'])<li data-guide-toc="status"><a class="block rounded-md px-2.5 py-1.5 text-[13px] whitespace-nowrap text-muted no-underline transition-colors hover:bg-subtle hover:text-ink aria-[current=true]:bg-subtle aria-[current=true]:font-semibold aria-[current=true]:text-ink lg:whitespace-normal" href="#status">Arti status penilaian</a></li>@endif
                <li data-guide-toc="faq"><a class="block rounded-md px-2.5 py-1.5 text-[13px] whitespace-nowrap text-muted no-underline transition-colors hover:bg-subtle hover:text-ink aria-[current=true]:bg-subtle aria-[current=true]:font-semibold aria-[current=true]:text-ink lg:whitespace-normal" href="#faq">Pertanyaan umum</a></li>
            </ul>
        </nav>

        <div class="min-w-0 space-y-4">
            @foreach($guide['sections'] as $section)
                <section id="{{ $section['id'] }}" class="card card-pad scroll-mt-20" data-guide-section aria-labelledby="{{ $section['id'] }}-title">
                    <div class="flex flex-wrap items-start gap-3">
                        <span class="avatar size-9! shrink-0" aria-hidden="true"><x-abprove.icon :name="$section['icon']"/></span>
                        <div class="min-w-0 grow basis-60">
                            <h3 id="{{ $section['id'] }}-title" class="section-title">{{ $section['title'] }}</h3>
                            <p class="mt-1 text-sm leading-6 text-muted">{{ $section['lead'] }}</p>
                        </div>
                        @if($section['page'])<a class="btn btn-small shrink-0" href="{{ $vm->link($section['page']) }}">Buka halaman</a>@endif
                    </div>
                    <p class="mt-4 text-xs font-semibold text-muted">Langkah</p>
                    <ol class="mt-2 list-decimal space-y-2 pl-5 text-sm leading-6 marker:text-muted">
                        @foreach($section['steps'] as $step)<li>{{ $step }}</li>@endforeach
                    </ol>
                    @if($section['notes'])
                        <div class="notice mt-4"><x-abprove.icon name="help" class="mt-0.5 shrink-0"/><ul class="list-disc space-y-1 pl-4">@foreach($section['notes'] as $note)<li>{{ $note }}</li>@endforeach</ul></div>
                    @endif
                </section>
            @endforeach

            @if($guide['statuses'])
                <section id="status" class="card card-pad scroll-mt-20" data-guide-section aria-labelledby="status-title">
                    <h3 id="status-title" class="section-title">Arti status penilaian</h3>
                    <dl class="mt-4 divide-y divide-line">
                        @foreach($guide['statuses'] as [$code, $label, $body])
                            <div class="grid gap-1 py-2.5 sm:grid-cols-[150px_minmax(0,1fr)] sm:gap-4"><dt><span class="status assessment-status" data-status="{{ $code }}">{{ $label }}</span></dt><dd class="text-sm leading-6 text-muted">{{ $body }}</dd></div>
                        @endforeach
                        @if($vm->role !== 'hc')
                            <div class="grid gap-1 py-2.5 sm:grid-cols-[150px_minmax(0,1fr)] sm:gap-4"><dt><span class="rounded-full bg-info-soft px-1.5 text-[10.5px] leading-[18px] font-medium text-info">Draft</span></dt><dd class="text-sm leading-6 text-muted">Isian yang belum dikirim. Tersimpan otomatis dan hanya terlihat oleh Anda.</dd></div>
                        @endif
                    </dl>
                </section>
            @endif

            <section id="faq" class="card card-pad scroll-mt-20" data-guide-section aria-labelledby="faq-title">
                <h3 id="faq-title" class="section-title">Pertanyaan umum</h3>
                <div class="mt-3 divide-y divide-line">
                    @foreach($guide['faq'] as [$question, $answer])
                        <details class="group py-2.5" data-guide-faq>
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-sm font-medium">{{ $question }}<x-abprove.icon name="chevron" class="shrink-0 text-muted transition-transform group-open:rotate-180"/></summary>
                            <p class="mt-2 text-sm leading-6 text-muted">{{ $answer }}</p>
                        </details>
                    @endforeach
                </div>
            </section>

            <p class="card card-pad text-sm text-muted" data-guide-empty role="status" hidden>Tidak ada bagian panduan yang cocok. Coba kata lain, misalnya "nilai", "status" atau "kata sandi".</p>
        </div>
    </div>
</div>
@endsection
