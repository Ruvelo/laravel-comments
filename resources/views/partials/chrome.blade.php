<div class="comments comments-page">
    <header class="comments-bar">
        <span class="comments-mark" aria-hidden="true">{{ mb_strtoupper(mb_substr((string) config('app.name'), 0, 1)) }}</span>
        <a href="{{ url('/') }}">{{ config('app.name') }}</a>
        <span class="comments-crumb">{{ __('comments::comments.moderation.crumb') }}</span>
    </header>
    {{-- Inside your layout, your page already has its <main>. --}}
    @php($commentsShell = ($embedded ?? false) ? 'div' : 'main')
    <{{ $commentsShell }} class="comments-shell">
        @yield('content')
    </{{ $commentsShell }}>
</div>
