@php
    $commentsText = [
        'none' => trans_choice('comments::comments.thread.count', 0),
        'one' => trans_choice('comments::comments.thread.count', 1),
        'many' => trans_choice('comments::comments.thread.count', 2, ['count' => ':count']),
        'signIn' => __('comments::comments.thread.sign_in'),
        'expired' => __('comments::comments.script.session_expired'),
        'wrong' => __('comments::comments.script.went_wrong'),
        'nothing' => __('comments::comments.script.nothing_to_preview'),
        'rendering' => __('comments::comments.script.rendering'),
        'previewFailed' => __('comments::comments.script.preview_failed'),
        'previewOffline' => __('comments::comments.script.preview_offline'),
        'save' => __('comments::comments.form.save'),
        'mention' => __('comments::comments.script.people_to_mention'),
        'confirmDelete' => __('comments::comments.script.confirm_delete'),
        'offline' => __('comments::comments.script.offline'),
    ];
@endphp
<script @if (\Illuminate\Support\Facades\Vite::cspNonce()) nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" @endif>
    // ruvelo/laravel-comments: everything works as plain forms; this posts,
    // edits, deletes, reacts and previews in place instead of reloading.
    (() => {
        if (window.RuveloComments) return;
        window.RuveloComments = { version: 1 };

        const t = @json($commentsText);
        const esc = (text) => text.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);

        const headers = (form) => ({
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': form.querySelector('[name=_token]')?.value || document.querySelector('meta[name=csrf-token]')?.content || '',
        });
        const fragment = (html) => {
            const template = document.createElement('template');
            template.innerHTML = (html || '').trim();
            return template.content.firstElementChild;
        };
        const enhance = (scope) => {
            scope.querySelectorAll('[data-comments-tabs]').forEach((tabs) => { tabs.hidden = false; });
            scope.querySelectorAll('[data-comments-nojs]').forEach((button) => { button.hidden = true; });
        };
        const setError = (form, message) => {
            const slot = form.querySelector('[data-comments-error]');
            if (slot) { slot.textContent = message || ''; slot.hidden = !message; }
            else if (message) alert(message);
        };
        const flash = (root, message) => {
            const slot = root.querySelector('[data-comments-flash]');
            if (!slot) return;
            slot.textContent = message || '';
            slot.hidden = !message;
        };
        const setCount = (root, count) => {
            if (typeof count !== 'number') return;
            root.querySelector('[data-comments-count]').textContent =
                count === 0 ? t.none : count === 1 ? t.one : t.many.replace(':count', count.toLocaleString('en'));
            if (count > 0) root.querySelector('[data-comments-empty]')?.remove();
        };
        const errorFrom = (response, data) => {
            if (data.errors) return Object.values(data.errors)[0][0];
            if (response.status === 401) return t.signIn;
            if (response.status === 419) return t.expired;
            return data.message || t.wrong;
        };

        document.querySelectorAll('[data-comments]').forEach(enhance);

        // --- Write / Preview ---------------------------------------------
        const showTab = async (form, tab) => {
            const textarea = form.querySelector('textarea');
            const pane = form.querySelector('[data-comments-preview-pane]');
            form.querySelectorAll('[data-comments-tab]').forEach((button) => {
                button.setAttribute('aria-selected', String(button.dataset.commentsTab === tab));
            });
            textarea.hidden = tab === 'preview';
            pane.hidden = tab !== 'preview';
            if (tab === 'write') { textarea.focus(); return; }

            if (!textarea.value.trim()) {
                pane.innerHTML = '<p class="comments-preview-empty">' + esc(t.nothing) + '</p>';
                return;
            }
            pane.innerHTML = '<p class="comments-preview-empty">' + esc(t.rendering) + '</p>';
            const root = form.closest('[data-comments]');
            try {
                const response = await fetch(root.dataset.commentsPreview, {
                    method: 'POST', headers: headers(form), body: new URLSearchParams({ body: textarea.value }),
                });
                const data = await response.json().catch(() => ({}));
                pane.innerHTML = response.ok ? (data.html || '') : '<p class="comments-preview-empty">' + esc(t.previewFailed) + '</p>';
            } catch {
                pane.innerHTML = '<p class="comments-preview-empty">' + esc(t.previewOffline) + '</p>';
            }
        };

        // --- Inline reply and edit forms ----------------------------------
        const inlineForm = (root, kind, comment) => {
            const form = root.querySelector('template[data-comments-template]')?.content.firstElementChild?.cloneNode(true);
            if (!form) return null;
            const id = kind + '-' + comment;
            form.id = id;
            form.querySelector('[name=_comments_form]').value = id;
            const textarea = form.querySelector('textarea');
            textarea.id = id + '-body';
            form.querySelector('label[for]')?.setAttribute('for', textarea.id);
            form.querySelector('[data-comments-error]').id = id + '-error';
            enhance(form);
            return form;
        };

        const openReply = (link) => {
            const item = link.closest('[data-comment]');
            const open = item.querySelector(':scope > form.comments-inline');
            if (open) { open.querySelector('textarea').focus(); return; }
            const form = inlineForm(link.closest('[data-comments]'), 'reply', item.dataset.comment);
            if (!form) return;
            form.querySelector('[name=parent_id]').value = item.dataset.comment;
            item.querySelector(':scope > [data-comments-card]').after(form);
            form.querySelector('textarea').focus();
        };

        const openEdit = (link) => {
            const card = link.closest('[data-comments-card]');
            const item = link.closest('[data-comment]');
            if (card.querySelector('form.comments-inline')) return;
            const form = inlineForm(link.closest('[data-comments]'), 'edit', item.dataset.comment);
            if (!form) return;
            form.setAttribute('action', link.dataset.commentsEdit);
            form.dataset.commentsForm = 'update';
            form.querySelector('[name=parent_id]')?.remove();
            form.insertAdjacentHTML('afterbegin', '<input type="hidden" name="_method" value="PATCH">');
            const textarea = form.querySelector('textarea');
            textarea.value = card.dataset.commentsSource || '';
            textarea.placeholder = '';
            form.querySelector('button[type=submit]:not([data-comments-nojs])').textContent = t.save;
            card.querySelector('.comments-body').hidden = true;
            card.querySelector('.comments-actions').hidden = true;
            card.querySelector('.comments-meta').after(form);
            textarea.focus();
            textarea.setSelectionRange(textarea.value.length, textarea.value.length);
        };

        const closeInline = (form) => {
            const card = form.closest('[data-comments-card]');
            if (card) {
                card.querySelector('.comments-body')?.removeAttribute('hidden');
                card.querySelector('.comments-actions')?.removeAttribute('hidden');
            }
            const item = form.closest('[data-comment]');
            form.remove();
            item?.querySelector(':scope > [data-comments-card] a, :scope > [data-comments-card] button')?.focus();
        };

        document.addEventListener('click', (event) => {
            const target = event.target.closest('[data-comments-tab], [data-comments-reply], [data-comments-edit], [data-comments-cancel]');
            if (!target || !target.closest('[data-comments]')) {
                document.querySelectorAll('.comments-picker[open]').forEach((picker) => {
                    if (!picker.contains(event.target)) picker.open = false;
                });
                return;
            }
            event.preventDefault();
            if (target.dataset.commentsTab) showTab(target.closest('form'), target.dataset.commentsTab);
            else if (target.dataset.commentsReply) openReply(target);
            else if (target.dataset.commentsEdit) openEdit(target);
            else closeInline(target.closest('form'));
        });

        document.addEventListener('keydown', (event) => {
            if (!event.target.closest?.('[data-comments]')) return;
            if (event.key === 'Enter' && (event.metaKey || event.ctrlKey) && event.target.matches('textarea')) {
                event.preventDefault();
                event.target.form.requestSubmit();
            }
            if (event.key === 'Escape') {
                const picker = event.target.closest('.comments-picker[open]');
                if (picker) { picker.open = false; picker.querySelector('summary').focus(); }
                else if (event.target.closest('form.comments-inline')) closeInline(event.target.closest('form'));
            }
        });

        // --- @mention suggestions -------------------------------------------
        let suggest = null; // { textarea, list, items, active, start, timer, query }
        const closeSuggest = () => {
            if (!suggest) return;
            clearTimeout(suggest.timer);
            suggest.list?.remove();
            suggest.textarea.removeAttribute('aria-activedescendant');
            suggest.textarea.setAttribute('aria-expanded', 'false');
            suggest = null;
        };
        const mentionAt = (textarea) => {
            const before = textarea.value.slice(0, textarea.selectionStart);
            const match = before.match(/(^|[^\w@])@([A-Za-z0-9_][A-Za-z0-9_.\-]{0,29})$/);
            return match ? { query: match[2], start: before.length - match[2].length - 1 } : null;
        };
        const pick = (index) => {
            const person = suggest?.items[index];
            if (!person) return;
            const { textarea, start } = suggest;
            const end = textarea.selectionStart;
            const insert = '@' + person.handle + ' ';
            textarea.value = textarea.value.slice(0, start) + insert + textarea.value.slice(end);
            textarea.setSelectionRange(start + insert.length, start + insert.length);
            closeSuggest();
            textarea.focus();
        };
        const highlight = (index) => {
            suggest.active = (index + suggest.items.length) % suggest.items.length;
            suggest.list.querySelectorAll('li').forEach((li, i) => li.setAttribute('aria-selected', String(i === suggest.active)));
            suggest.textarea.setAttribute('aria-activedescendant', suggest.list.id + '-' + suggest.active);
        };
        const showSuggest = (textarea, items, start) => {
            const form = textarea.closest('form');
            const list = suggest?.list || document.createElement('ul');
            list.className = 'comments-suggest';
            list.id = textarea.id + '-mentions';
            list.setAttribute('role', 'listbox');
            list.setAttribute('aria-label', t.mention);
            list.replaceChildren(...items.map((person, i) => {
                const li = document.createElement('li');
                li.id = list.id + '-' + i;
                li.setAttribute('role', 'option');
                const avatar = document.createElement(person.avatar_url ? 'img' : 'span');
                avatar.className = 'comments-avatar';
                if (person.avatar_url) { avatar.src = person.avatar_url; avatar.alt = ''; }
                else avatar.textContent = (person.name || person.handle).split(/\s+/).slice(0, 2).map((w) => w[0] || '').join('').toUpperCase();
                const name = document.createElement('span');
                name.textContent = person.name;
                const handle = document.createElement('small');
                handle.textContent = '@' + person.handle;
                li.append(avatar, name, handle);
                li.addEventListener('mousedown', (event) => { event.preventDefault(); pick(i); });
                return li;
            }));
            list.style.top = (textarea.getBoundingClientRect().bottom - form.getBoundingClientRect().top + 4) + 'px';
            if (!list.isConnected) form.append(list);
            textarea.setAttribute('aria-controls', list.id);
            textarea.setAttribute('aria-expanded', 'true');
            suggest = { ...(suggest || {}), textarea, list, items, start, active: 0 };
            highlight(0);
        };

        document.addEventListener('input', (event) => {
            const textarea = event.target;
            const root = textarea.matches?.('textarea') && textarea.closest('[data-comments-mentions]');
            if (!root) return;
            const at = mentionAt(textarea);
            if (!at) { closeSuggest(); return; }
            textarea.setAttribute('aria-autocomplete', 'list');
            if (suggest && suggest.textarea !== textarea) closeSuggest();
            clearTimeout(suggest?.timer);
            const timer = setTimeout(async () => {
                try {
                    const url = new URL(root.dataset.commentsMentions, location.href);
                    url.searchParams.set('q', at.query);
                    const response = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                    const data = response.ok ? await response.json() : { data: [] };
                    if (document.activeElement !== textarea || mentionAt(textarea)?.query !== at.query) return;
                    (data.data || []).length ? showSuggest(textarea, data.data, at.start) : closeSuggest();
                } catch { closeSuggest(); }
            }, 150);
            suggest = suggest && suggest.textarea === textarea ? { ...suggest, timer } : { textarea, list: null, items: [], timer, start: at.start, active: 0 };
        });

        document.addEventListener('keydown', (event) => {
            if (!suggest || event.target !== suggest.textarea || !suggest.items.length) return;
            const keys = { ArrowDown: () => highlight(suggest.active + 1), ArrowUp: () => highlight(suggest.active - 1), Enter: () => pick(suggest.active), Tab: () => pick(suggest.active), Escape: closeSuggest };
            if (!keys[event.key] || event.metaKey || event.ctrlKey) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            keys[event.key]();
        }, true);
        document.addEventListener('focusout', (event) => { if (suggest && event.target === suggest.textarea) closeSuggest(); });

        // --- Submitting -----------------------------------------------------
        const done = {
            create(form, data, root) {
                const node = fragment(data.html);
                if (node) {
                    node.classList.add('comments-item--new');
                    enhance(node);
                    const parent = data.data?.parent_id ? root.querySelector('#comment-' + data.data.parent_id) : null;
                    if (parent) {
                        let replies = parent.querySelector(':scope > .comments-replies');
                        if (!replies) {
                            replies = document.createElement('ol');
                            replies.className = 'comments-replies';
                            parent.append(replies);
                        }
                        replies.append(node);
                    } else {
                        const list = root.querySelector('[data-comments-list]');
                        root.dataset.commentsSort === 'newest' ? list.prepend(node) : list.append(node);
                    }
                    node.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                }
                if (form.classList.contains('comments-inline')) {
                    closeInline(form);
                } else {
                    form.reset();
                    if (form.querySelector('[data-comments-tab]')) showTab(form, 'write');
                }
                setCount(root, data.comments_count);
                flash(root, data.data && !data.data.approved ? data.message : '');
            },
            update(form, data) {
                const card = form.closest('[data-comments-card]');
                const node = fragment(data.html);
                if (card && node) { enhance(node); card.replaceWith(node); }
            },
            delete(form, data, root) {
                const item = form.closest('[data-comment]');
                if (item.querySelector(':scope > .comments-replies > li')) {
                    item.querySelector(':scope > [data-comments-card]').replaceWith(fragment(data.html));
                } else {
                    item.remove();
                }
                setCount(root, data.comments_count);
                flash(root, data.message);
            },
            react(form, data, root, submitter) {
                const node = fragment(data.html);
                if (!node) return;
                form.replaceWith(node);
                const emoji = submitter?.value;
                const chip = [...node.querySelectorAll('.comments-reaction')].find((button) => button.value === emoji);
                (chip || node.querySelector('summary'))?.focus();
            },
        };

        document.addEventListener('submit', async (event) => {
            const form = event.target.closest('form[data-comments-form]');
            const root = form?.closest('[data-comments]');
            const kind = form?.dataset.commentsForm;
            if (!root || !done[kind]) return;
            const submitter = event.submitter;
            if (submitter?.dataset.commentsNojs !== undefined && submitter?.value === 'preview') return;

            event.preventDefault();
            if (kind === 'delete' && !confirm(t.confirmDelete)) return;
            if (form.dataset.commentsBusy) return;

            const body = new FormData(form);
            if (submitter?.name) body.set(submitter.name, submitter.value);
            form.dataset.commentsBusy = '1';
            form.querySelectorAll('button[type=submit]').forEach((button) => { button.disabled = true; });
            setError(form, '');

            try {
                const response = await fetch(form.getAttribute('action'), { method: 'POST', headers: headers(form), body, credentials: 'same-origin' });
                const data = await response.json().catch(() => ({}));
                if (response.status === 202) { form.reset(); return; }
                if (!response.ok) { setError(form, errorFrom(response, data)); return; }
                done[kind](form, data, root, submitter);
            } catch {
                setError(form, t.offline);
            } finally {
                delete form.dataset.commentsBusy;
                form.querySelectorAll('button[type=submit]').forEach((button) => { button.disabled = false; });
            }
        });
    })();
</script>
