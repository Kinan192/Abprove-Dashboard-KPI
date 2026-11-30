@props(['name', 'label', 'id' => null, 'autocomplete' => 'new-password', 'required' => false, 'rules' => false, 'confirms' => null, 'current' => null, 'placeholder' => ''])
@php($id = $id ?? $name.'-'.\Illuminate\Support\Str::random(6))
{{-- Password field with a show/hide button. `rules`: live checklist (12+ characters, letter, number, and different
     from the `current` field when given) with a strength bar. `confirms`: id of the new password this field repeats. --}}
<div class="password-field">
    <label for="{{ $id }}" class="label">{{ $label }}@if($required)<span class="text-danger" aria-hidden="true"> *</span>@endif</label>
    <div class="relative">
        <input id="{{ $id }}" name="{{ $name }}" type="password" autocomplete="{{ $autocomplete }}" placeholder="{{ $placeholder }}" @required($required)
            {{ $attributes->class(['field pr-11']) }}
            @if($rules) data-password-new @if($current) data-password-current="{{ $current }}" @endif aria-describedby="{{ $id }}-rules" @endif
            @if($confirms) data-password-confirm="{{ $confirms }}" aria-describedby="{{ $id }}-match" @endif>
        <button class="icon-button absolute top-1/2 right-1 -translate-y-1/2" type="button" data-password-toggle="{{ $id }}" aria-label="Tampilkan kata sandi"><x-abprove.icon name="eye"/></button>
    </div>
    @if($rules)
        <div class="password-meter mt-2" aria-hidden="true"><span data-password-meter="{{ $id }}"></span></div>
        <ul id="{{ $id }}-rules" class="password-rules" data-password-rules="{{ $id }}" aria-live="polite">
            <li data-rule="length">Minimal 12 karakter</li>
            <li data-rule="letter">Mengandung huruf</li>
            <li data-rule="number">Mengandung angka</li>
            @if($current)<li data-rule="different">Berbeda dari kata sandi saat ini</li>@endif
            <li class="password-strength" data-password-strength="{{ $id }}">Kekuatan: -</li>
        </ul>
    @endif
    @if($confirms)
        <p id="{{ $id }}-match" class="password-match" data-password-match="{{ $id }}" aria-live="polite" hidden></p>
    @endif
</div>
