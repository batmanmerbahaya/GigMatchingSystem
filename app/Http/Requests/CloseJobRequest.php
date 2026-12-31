<?php

namespace App\Http\Requests;

use App\Enums\Reason;

/**
 * UC11 Close Job.
 */
class CloseJobRequest extends ReasonRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('close', $this->route('job')) ?? false;
    }

    protected function choices(): array
    {
        return Reason::forClose();
    }
}
