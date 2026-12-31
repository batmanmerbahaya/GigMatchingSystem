<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ApplyJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('apply', $this->route('job')) ?? false;
    }

    /**
     * The page may have been open since before the job closed, or since before
     * the worker applied in another tab. Say so instead of a bare 403 page.
     */
    protected function failedAuthorization(): void
    {
        $job = $this->route('job');
        $application = $job->applications()->where('user_id', $this->user()->id)->first();

        if ($application !== null) {
            throw new HttpResponseException(redirect()
                ->route('applications.show', $application)
                ->with('error', 'You have already applied for this job.'));
        }

        if (! $job->isOpen()) {
            throw new HttpResponseException(redirect()
                ->route('worker.jobs.index')
                ->with('error', 'This job is no longer open.'));
        }

        parent::failedAuthorization();
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'message' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
