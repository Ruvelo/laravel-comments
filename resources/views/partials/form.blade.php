{{--
    The comment form: new comments, replies and edits.
    $mode: new | reply | edit. $comment: the comment replied to or edited.
--}}
@php
    $formId = match ($mode) { 'reply' => 'reply-'.$comment?->id, 'edit' => 'edit-'.$comment?->id, default => 'new' };
    $isCurrent = old('_comments_form') === $formId;
    $bag = session('errors')?->getBag('comments');
    $error = $isCurrent ? $bag?->first() : null;
    $preview = $isCurrent ? session('comments.preview') : null;
    $value = $isCurrent ? old('body') : ($mode === 'edit' ? $comment?->body : '');
    $honeypot = config('comments.honeypot');
    $label = match ($mode) { 'reply' => __('comments::comments.form.write_reply'), 'edit' => __('comments::comments.form.edit_comment'), default => __('comments::comments.form.write_comment') };
@endphp
<form class="comments-form {{ $mode === 'new' ? '' : 'comments-inline' }}" id="{{ $formId }}" method="post"
      action="{{ $mode === 'edit' ? route('comments.update', $comment) : $ctx->storeUrl() }}"
      data-comments-form="{{ $mode === 'edit' ? 'update' : 'create' }}">
    @csrf
    @if ($mode === 'edit') <input type="hidden" name="_method" value="PATCH"> @endif
    <input type="hidden" name="_comments_form" value="{{ $formId }}">
    @if ($mode === 'reply') <input type="hidden" name="parent_id" value="{{ $comment?->id }}"> @endif
    @if ($mode !== 'edit' && (int) config('comments.min_seconds', 0) > 0)
        <input type="hidden" name="{{ \Ruvelo\Comments\Http\Controllers\CommentController::TIMESTAMP_FIELD }}" value="{{ \Illuminate\Support\Facades\Crypt::encryptString((string) time()) }}">
    @endif
    @if (is_string($honeypot) && $honeypot !== '')
        <div class="comments-hp" aria-hidden="true"><label>{{ __('comments::comments.form.honeypot') }} <input type="text" name="{{ $honeypot }}" tabindex="-1" autocomplete="off"></label></div>
    @endif

    <div class="comments-box">
        <div class="comments-tabs" role="tablist" aria-label="{{ __('comments::comments.form.editor_mode') }}" data-comments-tabs hidden>
            <button type="button" class="comments-tab" role="tab" aria-selected="true" data-comments-tab="write">{{ __('comments::comments.form.write') }}</button>
            <button type="button" class="comments-tab" role="tab" aria-selected="false" data-comments-tab="preview">{{ __('comments::comments.form.preview') }}</button>
        </div>
        <label class="comments-hp" for="{{ $formId }}-body">{{ $label }}</label>
        <textarea id="{{ $formId }}-body" name="body" rows="3" maxlength="{{ config('comments.max_length', 5000) }}"
                  placeholder="{{ $mode === 'reply' ? __('comments::comments.form.placeholder_reply') : __('comments::comments.form.placeholder') }}" required
                  @if ($error) aria-invalid="true" aria-describedby="{{ $formId }}-error" @endif
                  @if ($isCurrent || $mode !== 'new') autofocus @endif>{{ $value }}</textarea>
        <div class="comments-preview comments-prose" data-comments-preview-pane aria-live="polite" @if (! $preview) hidden @endif>{!! $preview !!}</div>
        <div class="comments-foot">
            <p class="comments-hint">{{ __('comments::comments.form.markdown') }} <code>**bold**</code> <code>`code`</code> <code>[link](url)</code>@if (config('comments.mentions.resolver')) <code>@name</code>@endif</p>
            <div class="comments-buttons">
                @if ($mode !== 'new')
                    <a class="comments-btn comments-btn--quiet" href="{{ request()->fullUrlWithQuery(['comments_reply' => null, 'comments_edit' => null]) }}#{{ $comment?->anchor() }}" data-comments-cancel>{{ __('comments::comments.form.cancel') }}</a>
                @endif
                <button type="submit" class="comments-btn comments-btn--quiet" name="action" value="preview" data-comments-nojs>{{ __('comments::comments.form.preview') }}</button>
                <button type="submit" class="comments-btn">{{ match ($mode) { 'reply' => __('comments::comments.form.reply'), 'edit' => __('comments::comments.form.save'), default => __('comments::comments.form.post') } }}</button>
            </div>
        </div>
    </div>
    <p class="comments-error" id="{{ $formId }}-error" role="alert" data-comments-error @if (! $error) hidden @endif>{{ $error }}</p>
</form>
