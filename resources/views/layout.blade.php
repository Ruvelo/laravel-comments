{{--
    The moderation page extends this. Without a layout of yours
    (COMMENTS_LAYOUT or RUVELO_LAYOUT) it is a page of its own; with one,
    it sits inside that layout's `section`, under your header, in your
    colours. A `layout` that is a plain view name (older configs) still
    works, with `layout_section`.
--}}
@php
    $commentsLayout = config('comments.layout');
    [$commentsLayout, $commentsSection, $commentsHead] = is_array($commentsLayout)
        ? [$commentsLayout['view'] ?? null, $commentsLayout['section'] ?? 'content', $commentsLayout['head_section'] ?? null]
        : [$commentsLayout, config('comments.layout_section', 'content'), null];
@endphp
@if ($commentsLayout)
    @if ($commentsHead)
        @section($commentsHead)
            {!! View::yieldContent($commentsHead) !!}
            @include('comments::partials.styles', ['embedded' => true])
            @include('comments::partials.page', ['embedded' => true])
            @stack('comments-head')
        @overwrite
    @endif
    {{-- The page's own `content` is printed in this frame first, so your section may be called `content` too. --}}
    @section($commentsSection ?: 'content')
        <div class="ruvelo-comments ruvelo-comments--embedded">
            @unless ($commentsHead)
                @include('comments::partials.styles', ['embedded' => true])
                @include('comments::partials.page', ['embedded' => true])
                @stack('comments-head')
            @endunless
            @include('comments::partials.chrome', ['embedded' => true])
        </div>
    @overwrite
@endif
@extends($commentsLayout ?: 'comments::standalone')
