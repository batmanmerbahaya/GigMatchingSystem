{{--
    One job as a wide ticket, the same on My Postings, My Applications and both History pages. The left side
    never changes: icon, title, details, pay and stage. The slot is the torn-off side: a <span> with a few
    words, then the buttons in .post-acts. $note is an optional line under the details.
--}}
@props(['job', 'url', 'status', 'details' => [], 'needs' => false, 'level' => 3, 'note' => null])

<li @class(['post', 'needs' => $needs])>
    <div class="post-main">
        <x-cat-tile :category="$job->category" />
        <div>
            <h{{ $level }} class="post-title"><a href="{{ $url }}" data-skeleton="detail">{{ $job->title }}</a></h{{ $level }}>
            <div class="post-sub">
                @foreach ($details as $detail)
                    <span>{{ $detail }}</span>
                @endforeach
            </div>
            @if ($note)
                <div class="post-note">{{ $note }}</div>
            @endif
        </div>
        <div class="post-end"><x-pay :job="$job" /><x-badge :status="$status" /></div>
    </div>
    <div class="post-stub">{{ $slot }}</div>
</li>
