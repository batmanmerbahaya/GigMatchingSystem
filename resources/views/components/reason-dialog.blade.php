{{--
    A button that asks for a reason before the action is sent. The dialog is a popover, so it also
    opens without JavaScript. The text box is for Other; app.js hides it until Other is chosen.
    After a mistake the page comes back with this dialog open (data-reopen, app.js).
--}}
@props(['id', 'action', 'button', 'title', 'reasons', 'reader', 'ok', 'buttonClass' => 'btn btn-danger btn-sm', 'text' => null])

@php
    $failed = old('dialog') === $id;
@endphp

<button type="button" class="{{ $buttonClass }}" popovertarget="{{ $id }}">{{ $button }}</button>

@push('dialogs')
    <dialog class="dialog" id="{{ $id }}" popover aria-labelledby="{{ $id }}-title" @if ($failed) data-reopen @endif>
        <form method="POST" action="{{ $action }}">
            @csrf
            @method('PATCH')
            <input type="hidden" name="dialog" value="{{ $id }}">
            <div class="dlg-body">
                <span class="dlg-icon is-danger" aria-hidden="true"><x-icon name="alert" class="dlg-i-danger" /></span>
                <h2 class="dlg-title" id="{{ $id }}-title">{{ $title }}</h2>
                @if ($text)
                    <p class="dlg-text">{{ $text }}</p>
                @endif
                <div class="form-group dlg-field">
                    <label for="{{ $id }}-reason" class="form-label">Reason</label>
                    <select id="{{ $id }}-reason" name="reason" data-reason required
                            class="form-select @if ($failed && $errors->has('reason')) is-invalid @endif">
                        <option value="" disabled @selected(! $failed || ! old('reason'))>Choose a reason</option>
                        @foreach ($reasons as $reason)
                            <option value="{{ $reason->value }}" @selected($failed && old('reason') === $reason->value)>{{ $reason->label() }}</option>
                        @endforeach
                    </select>
                    @if ($failed && $errors->has('reason'))
                        <p class="form-error">{{ $errors->first('reason') }}</p>
                    @endif
                </div>
                <div class="form-group dlg-field" data-reason-other>
                    <label for="{{ $id }}-note" class="form-label">Your reason <span class="form-hint">(required for Other)</span></label>
                    <textarea id="{{ $id }}-note" name="reason_note" rows="3" maxlength="500" data-reason-note
                              class="form-textarea @if ($failed && $errors->has('reason_note')) is-invalid @endif">{{ $failed ? old('reason_note') : '' }}</textarea>
                    @if ($failed && $errors->has('reason_note'))
                        <p class="form-error">{{ $errors->first('reason_note') }}</p>
                    @endif
                </div>
                <p class="form-hint dlg-field">{{ $reader }}</p>
            </div>
            <div class="dlg-actions">
                <button type="button" class="btn btn-outline" popovertarget="{{ $id }}" popovertargetaction="hide">Go back</button>
                <button type="submit" class="btn btn-danger-solid">{{ $ok }}</button>
            </div>
        </form>
    </dialog>
@endpush
