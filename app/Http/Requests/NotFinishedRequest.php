<?php

namespace App\Http\Requests;

use App\Enums\Reason;

/**
 * UC13 Not finished: a reason, and a note that tells the Gig Worker what
 * remains to be done. The note is required only for Other, where it is the reason.
 * As with Finish job, JobTracker checks whether it is still possible.
 */
class NotFinishedRequest extends ReasonRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view', $this->route('application')) ?? false;
    }

    protected function choices(): array
    {
        return Reason::forNotFinished();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reason' => parent::rules()['reason'],
            'comment' => ['nullable', 'required_if:reason,'.Reason::Other->value, 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return parent::messages() + ['comment.required_if' => 'Please write what remains to be done when you choose Other.'];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['comment' => 'note'];
    }
}
