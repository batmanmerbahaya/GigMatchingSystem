{{--
    The top bar. Computers show the pages in it; phones and tablets show them in a bar frozen to the bottom of
    the screen instead. Profile and Log out live in the account menu (a paper ticket) under the user's name.
--}}
@php
    $user = auth()->user();
    $links = $user->isContractEntity()
        ? [
            ['route' => 'employer.jobs.index', 'active' => ['employer.jobs.index', 'employer.jobs.show', 'employer.jobs.edit', 'applications.show'], 'icon' => 'briefcase', 'label' => 'My Postings', 'short' => 'My Postings', 'skeleton' => 'posts'],
            ['route' => 'employer.jobs.create', 'active' => ['employer.jobs.create'], 'icon' => 'plus', 'label' => 'Post a Job', 'short' => 'Post a Job', 'skeleton' => 'form'],
            ['route' => 'employer.history', 'active' => ['employer.history'], 'icon' => 'history', 'label' => 'History', 'short' => 'History', 'skeleton' => 'table'],
        ]
        : [
            ['route' => 'worker.jobs.index', 'active' => ['worker.jobs.*'], 'icon' => 'search', 'label' => 'Find Jobs', 'short' => 'Find Jobs', 'skeleton' => 'jobs'],
            ['route' => 'worker.applications.index', 'active' => ['worker.applications.*', 'applications.show'], 'icon' => 'file', 'label' => 'My Applications', 'short' => 'Applications', 'skeleton' => 'list'],
            ['route' => 'worker.history', 'active' => ['worker.history'], 'icon' => 'history', 'label' => 'History', 'short' => 'History', 'skeleton' => 'table'],
        ];

    // One job belongs to the list its Back link names: a job that has ended is in History.
    $list = trim($__env->yieldContent('list'));
    $isActive = fn (array $link) => $list !== '' ? $link['route'] === $list : request()->routeIs(...$link['active']);
@endphp

<header class="topnav" data-topnav>
    <div class="topnav-inner">
        <a href="{{ route('dashboard') }}" class="brand" aria-label="{{ config('app.name') }}, home">
            <x-logo />
            <span class="brand-name">{{ config('app.name') }}</span>
        </a>

        <nav class="tnav" aria-label="Main navigation">
            @foreach ($links as $link)
                @php $active = $isActive($link); @endphp
                <a href="{{ route($link['route']) }}" @class(['on' => $active]) @if ($active) aria-current="page" @endif
                   data-skeleton="{{ $link['skeleton'] }}">
                    <x-icon :name="$link['icon']" />{{ $link['label'] }}
                </a>
            @endforeach
        </nav>

        <div class="account">
            <button type="button" class="who-btn" data-account-toggle aria-expanded="false" aria-controls="account-menu"
                    aria-label="Account menu for {{ $user->displayName() }}">
                <x-avatar :user="$user" />
                <span class="who-text"><b>{{ $user->displayName() }}</b><span>{{ $user->role->label() }}</span></span>
                <x-icon name="chevron" class="chev" />
            </button>

            {{-- A paper ticket: who you are on top, your profile in the middle, and Log out as the strip you tear off. --}}
            <div class="acct-menu" id="account-menu" data-account-menu hidden>
                <div class="acct-top acct-piece">
                    <x-avatar :user="$user" size="md" />
                    <span class="acct-who"><b>{{ $user->displayName() }}</b><span>{{ $user->email }}</span></span>
                    <span class="role-tag">{{ $user->role->label() }}</span>
                </div>
                <div class="acct-body acct-piece">
                    <a href="{{ route('profile.edit') }}" class="acct-row" data-skeleton="form">
                        <span class="acct-tile"><x-icon name="user" /></span>
                        <span class="acct-words"><b>Manage your profile</b><small>Your details and password</small></span>
                        <x-icon name="chevron-right" class="acct-go" />
                    </a>
                </div>
                <form method="POST" action="{{ route('logout') }}" class="acct-tab acct-piece">
                    @csrf
                    <button type="submit"><x-icon name="logout" />Log out</button>
                </form>
            </div>
        </div>
    </div>
</header>

{{-- Phones and tablets: the pages in a bar frozen to the bottom of the screen. --}}
<nav class="bnav" aria-label="Pages" data-bottom-nav>
    @foreach ($links as $link)
        @php $active = $isActive($link); @endphp
        <a href="{{ route($link['route']) }}" @class(['on' => $active]) @if ($active) aria-current="page" @endif
           data-skeleton="{{ $link['skeleton'] }}">
            <x-icon :name="$link['icon']" /><span>{{ $link['short'] }}</span>
        </a>
    @endforeach
</nav>
