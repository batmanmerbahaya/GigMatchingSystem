{{--
    A text box on the Log in / Sign up ticket, and the password boxes on Profile, with room for a tick, an eye (passwords), a Caps Lock warning and a message.
    check: what gate.js (on Profile, app.js) checks while typing. The server checks everything again.
--}}
@props(['id', 'name', 'label', 'type' => 'text', 'value' => '', 'error' => null, 'hint' => null, 'beside' => null, 'check' => null, 'group' => null])

<div @class(['form-group', $group])>
    <label for="{{ $id }}" class="form-label">{{ $label }} @if ($beside)<span class="form-hint">{{ $beside }}</span>@endif</label>
    <span class="field" data-field @if ($error) data-state="bad" @endif>
        <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" @if ($check) data-check="{{ $check }}" @endif
               @class(['form-input', 'is-invalid' => $error]) @if ($type !== 'password') value="{{ $value }}" @endif
               aria-describedby="{{ $id }}-note" @if ($error) aria-invalid="true" @endif {{ $attributes }}>
        <span class="tick" aria-hidden="true"><x-icon name="check" /></span>
        @if ($type === 'password')
            <button type="button" class="eye" data-eye aria-label="Show password" aria-pressed="false"><x-icon name="eye" /><x-icon name="eye-off" /></button>
        @endif
    </span>
    @if ($type === 'password')
        <p class="note note-caps" data-caps role="status" hidden><span><x-icon name="alert" />Caps Lock is on</span></p>
    @endif
    @if ($hint)
        <p class="form-hint">{{ $hint }}</p>
    @endif
    <p class="note note-bad" id="{{ $id }}-note" data-note role="status" @unless ($error) hidden @endunless><span>{{ $error }}</span></p>
</div>
