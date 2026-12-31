{{-- UC04 Withdraw Application. Needs $application at Applied, $button and $buttonClass. --}}
<x-reason-dialog :id="'withdraw-'.$application->id" :action="route('worker.applications.withdraw', $application)"
                 :button="$button" :button-class="$buttonClass"
                 title="Withdraw this application?" text="You cannot apply for the same job again."
                 :reasons="\App\Enums\Reason::forWithdraw()"
                 reader="Only you and the Contract Entity can read the reason." ok="Yes, withdraw" />
