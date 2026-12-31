{{-- One Submit files click by the Gig Worker, with its files and note. --}}
<article class="submission-card">
    <header class="submission-header">
        <h3 class="submission-title">Submission {{ $number }}</h3>
        <span class="text-muted text-small">{{ $submission->submitted_at->format('j M Y, g:i A') }}</span>
    </header>

    @if (filled($submission->note))
        <p class="detail-text text-prewrap">{{ $submission->note }}</p>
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
