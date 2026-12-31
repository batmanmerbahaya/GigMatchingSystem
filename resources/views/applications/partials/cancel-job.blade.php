{{-- Cancel job: only before the start date (ApplicationPolicy::cancel). Needs $application at Accepted. --}}
@can('cancel', $application)
    <x-reason-dialog :id="'cancel-'.$application->id" :action="route('employer.applications.cancel', $application)"
                     button="Cancel job" title="Cancel this job?"
                     text="The job will be closed. This cannot be undone."
                     :reasons="\App\Enums\Reason::forCancel()"
                     :reader="'Only you and '.$application->worker->name.' can read the reason. It is included in the email to the Gig Worker.'"
                     ok="Yes, cancel job" />
@endcan
