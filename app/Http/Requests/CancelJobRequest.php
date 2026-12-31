<?php

namespace App\Http\Requests;

use App\Enums\Reason;

/**
 * Cancel job. JobTracker checks the date, so an old page gets a message.
 */
class CancelJobRequest extends ReasonRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view', $this->route('application')) ?? false;
    }

    protected function choices(): array
    {
        return Reason::forCancel();
    }
}
