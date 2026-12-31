<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * How a job became Completed: both parties clicked Finish job, or only one
 * did and the other did not respond in time.
 */
enum ApprovalMethod: string
{
    use HasValues;

    case Manual = 'manual';
    case Automatic = 'automatic';
}
