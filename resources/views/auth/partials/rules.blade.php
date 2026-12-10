{{-- Password checklist: the same three rules the server uses (AppServiceProvider). Ticked off by gate.js while typing. --}}
<ul class="rules" data-rules aria-label="The password needs">
    @foreach (['8 characters', '1 letter', '1 number'] as $rule)
        <li><x-icon name="check" /><span>{{ $rule }}</span></li>
    @endforeach
</ul>
