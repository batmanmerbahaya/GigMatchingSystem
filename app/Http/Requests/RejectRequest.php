<?php

namespace App\Http\Requests;

use App\Enums\Reason;

/**
 * UC12 reject.
 */
class RejectRequest extends ReasonRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('reject', $this->route('application')) ?? false;
    }

    protected function choices(): array
    {
        return Reason::forReject();
    }
}
