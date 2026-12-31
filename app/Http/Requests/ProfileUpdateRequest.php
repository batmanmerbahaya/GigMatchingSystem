<?php

namespace App\Http\Requests;

use App\Rules\MalaysianPhone;
use Illuminate\Foundation\Http\FormRequest;

/**
 * UC15 Manage Profile. Only the phone number, and the bio of a Gig Worker.
 * The role, name, email, account type and organisation name are fixed when
 * the account is made, so they are not accepted here (PRO-05).
 */
class ProfileUpdateRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'phone_number' => ['required', 'string', 'max:20', new MalaysianPhone],
        ] + ($this->user()->isGigWorker() ? ['bio' => ['nullable', 'string', 'max:1000']] : []);
    }
}
