<?php

namespace App\Http\Requests;

use App\Enums\Reason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An action that asks for a reason: one choice from its own list, and the
 * user's own words when the choice is Other.
 */
abstract class ReasonRequest extends FormRequest
{
    /**
     * @return array<int, Reason>
     */
    abstract protected function choices(): array;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', Rule::enum(Reason::class)->only($this->choices())],
            'reason_note' => ['nullable', 'required_if:reason,'.Reason::Other->value, 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Please choose a reason.',
            'reason.enum' => 'Please choose a reason from the list.',
            'reason_note.required_if' => 'Please write your reason when you choose Other.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['reason_note' => 'reason'];
    }

    public function reason(): Reason
    {
        return Reason::from($this->validated('reason'));
    }

    /**
     * The user's own words, kept only when the choice is Other.
     */
    public function ownWords(): ?string
    {
        return $this->reason() === Reason::Other ? $this->validated('reason_note') : null;
    }
}
