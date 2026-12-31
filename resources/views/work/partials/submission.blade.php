{{-- One Finish job click by the Gig Worker, with its note and files. --}}
<article class="submission-card">
    <header class="submission-header">
        <h3 class="submission-title">Finish job note {{ $number }}</h3>
        <x-badge :status="$submission->status" />
        <span class="text-muted text-small">{{ $submission->submitted_at->format('j M Y, g:i A') }}</span>
    </header>

    @if ($reason = $submission->returnReasonText())
        <p class="detail-text"><strong>Reason for Not finished:</strong> {{ $reason }}</p>
    @endif

    @if (filled($submission->note))
        <p class="detail-text text-prewrap">{{ $submission->note }}</p>
    @else
        <p class="text-muted">No note was added.</p>
    @endif

    @if ($submission->files->isNotEmpty())
        <ul class="file-list">
            @foreach ($submission->files as $file)
                <li>
                    <a href="{{ route('files.download', $file) }}" class="file-link">{{ $file->original_name }}</a>
                    <span class="text-muted text-small">{{ $file->sizeLabel() }}</span>
                </li>
            @endforeach
        </ul>
    @endif
</article>
