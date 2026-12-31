{{-- UC12 reject. Needs $application at Applied. --}}
<x-reason-dialog :id="'reject-'.$application->id" :action="route('employer.applications.reject', $application)"
                 button="Reject" button-class="btn btn-outline btn-sm"
                 :title="'Reject '.$application->worker->name.'?'"
                 :reasons="\App\Enums\Reason::forReject()"
                 reader="Only you and this applicant can read the reason. It is included in the email to the applicant." ok="Yes, reject" />
