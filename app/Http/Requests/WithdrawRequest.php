<?php

namespace App\Http\Requests;

use App\Enums\Reason;

/**
 * UC04 Withdraw Application.
 */
class WithdrawRequest extends ReasonRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('withdraw', $this->route('application')) ?? false;
    }

    protected function choices(): array
    {
        return Reason::forWithdraw();
    }
}
