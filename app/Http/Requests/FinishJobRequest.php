<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * UC06 Finish job, by the Gig Worker: an optional note and up to 5 optional
 * files of 10 MB each, of type PDF, Word, image or ZIP.
 *
 * Only who the user is is checked here. JobTracker checks the rest, so that a
 * second click gets a message instead of a 403 page.
 */
class FinishJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view', $this->route('application')) ?? false;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        $limits = config('gigs.submissions');

        return [
            'note' => ['nullable', 'string', 'max:2000'],
            'files' => ['nullable', 'array', 'max:'.$limits['max_files']],
            'files.*' => ['file', 'max:'.$limits['max_file_kb'], 'mimes:'.implode(',', $limits['extensions'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $limits = config('gigs.submissions');

        return [
            'files.max' => 'You may upload a maximum of '.$limits['max_files'].' files.',
            'files.*.max' => 'Each file must be '.($limits['max_file_kb'] / 1024).' MB or smaller.',
            'files.*.mimes' => 'Files must be PDF, Word, image or ZIP.',
            'files.*.file' => 'One of the files failed to upload. It may be larger than the server allows.',
        ];
    }
}
