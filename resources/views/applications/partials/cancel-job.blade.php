{{-- Cancel job: only before the start date (ApplicationPolicy::cancel). Needs $application at Accepted. --}}
@can('cancel', $application)
    <form method="POST" action="{{ route('employer.applications.cancel', $application) }}"
          data-confirm="Cancel this job? {{ $application->worker->name }} will be notified by email and the job will be closed. This cannot be undone."
          data-confirm-ok="Yes, cancel job" data-confirm-tone="danger">
        @csrf
        @method('PATCH')
        <button type="submit" class="btn btn-danger btn-sm">Cancel job</button>
    </form>
@endcan
