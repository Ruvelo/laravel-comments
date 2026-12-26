{{-- <x-comments::thread :for="$post" />: the whole comment section for a model. --}}
@once
    @include('comments::partials.styles')
@endonce

<section {{ $attributes->class(['comments']) }} id="comments" aria-labelledby="comments-title"
         data-comments data-comments-sort="{{ $ctx->sort }}" data-comments-preview="{{ route('comments.preview') }}"
         @if ($ctx->canCreate && $ctx->mentionSuggestions) data-comments-mentions="{{ route('comments.mentions') }}" @endif>
    <header class="comments-head">
        <h2 class="comments-title" id="comments-title" data-comments-count>{{ trans_choice('comments::comments.thread.count', $count, ['count' => number_format($count)]) }}</h2>
        @if ($comments->total() > 1)
            <nav class="comments-sort" aria-label="{{ __('comments::comments.thread.sort') }}">
                @foreach (['oldest' => __('comments::comments.thread.oldest'), 'newest' => __('comments::comments.thread.newest')] as $value => $label)
                    <a href="{{ request()->fullUrlWithQuery(['comments_sort' => $value, 'comments_page' => null, 'comments_reply' => null, 'comments_edit' => null]) }}#comments" @if ($ctx->sort === $value) aria-current="true" @endif data-comments-sort-link="{{ $value }}">{{ $label }}</a>
                @endforeach
            </nav>
        @endif
    </header>

    <p class="comments-flash" role="status" data-comments-flash @unless (session('comments.status')) hidden @endunless>{{ session('comments.status') }}</p>

    @if (! $ctx->open)
        <p class="comments-closed">{{ __('comments::comments.thread.closed') }}</p>
    @elseif ($ctx->canCreate)
        <div class="comments-compose">
            @php($me = $ctx->viewerModel())
            @include('comments::partials.avatar', [
                'url' => $me instanceof \Ruvelo\Comments\Contracts\CommentAuthor ? $me->commentAuthorAvatarUrl() : null,
                'initials' => \Ruvelo\Comments\Models\Comment::initialsOf(\Ruvelo\Comments\Models\Comment::nameOf($me)),
            ])
            @include('comments::partials.form', ['mode' => 'new', 'comment' => null])
        </div>
        <template data-comments-template>
            @include('comments::partials.form', ['mode' => 'reply', 'comment' => null])
        </template>
    @elseif ($ctx->viewer === null)
        <p class="comments-signin">
            @if (Route::has('login'))
                <a href="{{ route('login') }}">{{ __('comments::comments.thread.sign_in_link') }}</a> {{ __('comments::comments.thread.sign_in_rest') }}
            @else
                {{ __('comments::comments.thread.sign_in') }}
            @endif
        </p>
    @endif

    @if ($comments->isEmpty() && $comments->currentPage() === 1)
        <p class="comments-empty" data-comments-empty>{{ $ctx->canCreate ? __('comments::comments.thread.empty_can_comment') : __('comments::comments.thread.empty') }}</p>
    @endif

    <ol class="comments-list" data-comments-list>
        @foreach ($comments as $comment)
            @include('comments::partials.comment')
        @endforeach
    </ol>

    @if ($comments->hasPages())
        <nav class="comments-pager" aria-label="{{ __('comments::comments.thread.more') }}">
            @if ($comments->previousPageUrl())
                <a href="{{ $comments->previousPageUrl() }}" rel="prev">{{ $ctx->sort === 'newest' ? __('comments::comments.thread.newer') : __('comments::comments.thread.earlier') }}</a>
            @else
                <span></span>
            @endif
            <span>{{ __('comments::comments.thread.page', ['current' => $comments->currentPage(), 'last' => $comments->lastPage()]) }}</span>
            @if ($comments->nextPageUrl())
                <a href="{{ $comments->nextPageUrl() }}" rel="next">{{ $ctx->sort === 'newest' ? __('comments::comments.thread.older') : __('comments::comments.thread.later') }}</a>
            @else
                <span></span>
            @endif
        </nav>
    @endif
</section>

@once
    @include('comments::partials.script')
@endonce
