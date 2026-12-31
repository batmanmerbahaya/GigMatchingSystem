<?php

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\RedirectResponse;
use RuntimeException;

/**
 * A move on the job tracker that was allowed when the page opened, but not any
 * more, because someone else acted first. Nothing was saved and no email was
 * sent. The user goes back to the page with the message.
 */
class MoveNotPossible extends RuntimeException implements ShouldntReport
{
    public function render(): RedirectResponse
    {
        return back()->with('error', $this->getMessage());
    }
}
