/**
 * Gig Matching System — application JavaScript.
 *
 * Everything is wired through data attributes so the markup stays free of
 * inline handlers (required by the strict Content-Security-Policy):
 *
 *   data-account-toggle / data-account-menu   account menu under the user's name
 *   data-bottom-nav                           the pages on phones; it steps aside while typing
 *   data-confirm="Question? Detail."          styled confirmation before a form submits
 *     data-confirm-ok="Yes, apply"            label of the confirm button
 *     data-confirm-tone="danger"              red confirm button for destructive actions
 *   data-reason / data-reason-note            the text box is required (and shown) only for Other
 *   data-reopen                               open this reason dialog again after a mistake
 *   data-flash                                toast that fades out automatically
 *   data-skeleton="jobs|list|table|detail|form"  show a skeleton while that link loads
 *   data-rate="url" data-rate-name="Name"     open the star rating dialog (History)
 *   data-modal-target="id" / data-modal-close modal overlays
 *
 * Find Jobs has its own file (find.js), and so do the stub (tickets.js) and Log in / Sign up (gate.js, landing.js). They use the helpers shared as window.GigApp.
 * Without JavaScript every link and form still works as a normal page load.
 */

(function () {
    'use strict';

    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var EASE = 'cubic-bezier(0.22, 1, 0.36, 1)';

    function canAnimate(el) {
        return !reduceMotion && !!el && typeof el.animate === 'function';
    }

    function templateContent(id) {
        var template = document.getElementById(id);
        return template ? template.content.cloneNode(true) : document.createDocumentFragment();
    }

    function isPlainClick(event) {
        return event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey;
    }

    function openDialog(dialog) {
        if (typeof dialog.showModal === 'function') {
            dialog.showModal();
        } else {
            dialog.setAttribute('open', '');
        }
    }

    function closeDialog(dialog) {
        if (typeof dialog.close === 'function') {
            dialog.close();
        } else {
            dialog.removeAttribute('open');
        }
    }

    function delay(ms) {
        return new Promise(function (resolve) { window.setTimeout(resolve, ms); });
    }

    function fetchPage(url, signal) {
        return fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' },
            credentials: 'same-origin',
            signal: signal
        }).then(function (response) {
            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }
            return response.text().then(function (html) {
                return {
                    url: response.url || url,
                    doc: new DOMParser().parseFromString(html, 'text/html')
                };
            });
        });
    }

    /* ----------------------------------------------------------------------
       Modals (kept for pages that use data-modal-target)
       ---------------------------------------------------------------------- */

    function initModals() {
        document.querySelectorAll('[data-modal-target]').forEach(function (trigger) {
            trigger.addEventListener('click', function () {
                var modal = document.getElementById(trigger.getAttribute('data-modal-target'));
                if (modal) {
                    modal.classList.add('is-open');
                    var firstField = modal.querySelector('input, select, textarea');
                    if (firstField) {
                        firstField.focus();
                    }
                }
            });
        });

        document.querySelectorAll('[data-modal-close]').forEach(function (button) {
            button.addEventListener('click', function () {
                var overlay = button.closest('.modal-overlay');
                if (overlay) {
                    overlay.classList.remove('is-open');
                }
            });
        });

        document.querySelectorAll('.modal-overlay').forEach(function (overlay) {
            overlay.addEventListener('click', function (event) {
                if (event.target === overlay) {
                    overlay.classList.remove('is-open');
                }
            });
        });
    }

    /* ----------------------------------------------------------------------
       Top bar: account menu and small-screen navigation
       ---------------------------------------------------------------------- */

    var closeMenus = function () {};

    function initTopnav() {
        var nav = document.querySelector('[data-topnav]');
        if (!nav) {
            return;
        }
        var accountButton = nav.querySelector('[data-account-toggle]');
        var accountMenu = nav.querySelector('[data-account-menu]');

        function setAccount(open) {
            if (!accountMenu) {
                return;
            }
            accountMenu.hidden = !open;
            accountButton.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open && canAnimate(accountMenu)) {
                accountMenu.animate([
                    { opacity: 0, transform: 'translateY(-4px) scale(0.98)' },
                    { opacity: 1, transform: 'none' }
                ], { duration: 140, easing: 'ease-out' });
            }
        }

        closeMenus = function () {
            setAccount(false);
        };

        if (accountButton) {
            accountButton.addEventListener('click', function () {
                setAccount(accountMenu.hidden);
            });
        }

        document.addEventListener('click', function (event) {
            if (accountMenu && !accountMenu.hidden && !accountMenu.contains(event.target) && !accountButton.contains(event.target)) {
                setAccount(false);
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && accountMenu && !accountMenu.hidden) {
                event.preventDefault();
                setAccount(false);
                accountButton.focus();
            }
        });

        // Phones: the bottom bar steps aside while typing, so it never sits on top of the keyboard.
        var typing = 'input:not([type="checkbox"]):not([type="radio"]):not([type="range"]):not([type="file"]):not([type="button"]):not([type="submit"]), textarea, select, [contenteditable]';
        document.addEventListener('focusin', function (event) {
            document.documentElement.classList.toggle('is-typing', !!(event.target.matches && event.target.matches(typing)));
        });
        document.addEventListener('focusout', function (event) {
            if (!event.relatedTarget || !event.relatedTarget.matches || !event.relatedTarget.matches(typing)) {
                document.documentElement.classList.remove('is-typing');
            }
        });
    }

    /* ----------------------------------------------------------------------
       Confirmation dialog for forms with data-confirm, and double-submit guard
       ---------------------------------------------------------------------- */

    function markBusy(form, submitter) {
        if ((form.getAttribute('method') || 'get').toLowerCase() === 'get') {
            return;
        }
        form.setAttribute('data-busy', '');
        var button = submitter || form.querySelector('[type="submit"]');
        if (button) {
            button.classList.add('is-busy');
            button.setAttribute('aria-disabled', 'true');
        }
    }

    function submitForm(form, submitter) {
        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
        } else {
            form.submit();
        }
    }

    // Asks in the styled dialog, and runs then() only if the answer is yes.
    var afterYes = null;

    function ask(question, then) {
        var dialog = document.querySelector('[data-confirm-dialog]');
        if (!dialog || typeof dialog.showModal !== 'function') {
            if (window.confirm(question.title + ' ' + question.text)) {
                then();
            }
            return;
        }
        var ok = dialog.querySelector('[data-confirm-ok]');
        dialog.querySelector('#confirm-title').textContent = question.title;
        dialog.querySelector('#confirm-text').textContent = question.text;
        dialog.querySelector('[data-confirm-icon]').classList.toggle('is-danger', !!question.danger);
        ok.textContent = question.ok || 'Confirm';
        ok.className = 'btn ' + (question.danger ? 'btn-danger-solid' : 'btn-primary');
        dialog.querySelector('[data-confirm-cancel]').textContent = question.cancel || 'Cancel';
        afterYes = then;
        openDialog(dialog);
    }

    function initConfirm() {
        var dialog = document.querySelector('[data-confirm-dialog]');

        document.addEventListener('submit', function (event) {
            var form = event.target;
            // Already handled by the page's own script (the Log in ticket sends its form itself).
            if (!(form instanceof HTMLFormElement) || event.defaultPrevented) {
                return;
            }

            if (form.hasAttribute('data-busy')) {
                event.preventDefault();
                return;
            }

            if (form.hasAttribute('data-confirm') && !form.hasAttribute('data-confirmed')) {
                event.preventDefault();
                var message = form.getAttribute('data-confirm');
                var mark = message.indexOf('?');
                var submitter = event.submitter || null;
                ask({
                    title: mark === -1 ? message : message.slice(0, mark + 1),
                    text: mark === -1 ? '' : message.slice(mark + 1).trim(),
                    ok: form.getAttribute('data-confirm-ok'),
                    danger: form.getAttribute('data-confirm-tone') === 'danger'
                }, function () {
                    form.setAttribute('data-confirmed', '');
                    submitForm(form, submitter);
                });
                return;
            }

            form.removeAttribute('data-confirmed');
            markBusy(form, event.submitter);
        });

        if (!dialog) {
            return;
        }

        dialog.querySelector('[data-confirm-ok]').addEventListener('click', function () {
            var then = afterYes;
            afterYes = null;
            closeDialog(dialog);
            if (then) {
                then();
            }
        });

        dialog.querySelector('[data-confirm-cancel]').addEventListener('click', function () {
            afterYes = null;
            closeDialog(dialog);
        });
    }

    /* ----------------------------------------------------------------------
       Post a Job and Edit job: ask before leaving when something was typed and not sent
       ---------------------------------------------------------------------- */

    function initGuard() {
        var form = document.querySelector('form[data-guard]');
        var leaving = false;
        if (!form) {
            return;
        }

        function unsaved() {
            // data-unsaved: the server sent the form back with a mistake, so nothing in it is saved.
            return !leaving && (form.hasAttribute('data-unsaved') || Array.from(form.elements).some(function (field) {
                if (field.tagName === 'SELECT') {
                    var first = Array.from(field.options).findIndex(function (option) { return option.defaultSelected; });
                    return field.selectedIndex !== Math.max(first, 0);
                }
                return field.type !== 'hidden' && 'defaultValue' in field && field.value !== field.defaultValue;
            }));
        }

        function stop(event, go) {
            event.preventDefault();
            event.stopPropagation();
            ask({
                title: 'Leave this page?',
                text: 'The details you entered have not been saved and will be lost.',
                ok: 'Yes, leave',
                cancel: 'Stay on this page',
                danger: true
            }, function () {
                leaving = true;
                go();
            });
        }

        // Before every other listener, so the loading screen does not start either.
        document.addEventListener('click', function (event) {
            var link = event.target.closest('a[href]');
            if (link && isPlainClick(event) && link.target !== '_blank' && link.getAttribute('href').charAt(0) !== '#' && unsaved()) {
                stop(event, function () { link.click(); });
            }
        }, true);

        document.addEventListener('submit', function (event) {
            if (event.target !== form && unsaved()) { // Log out
                stop(event, function () { submitForm(event.target); });
            }
        }, true);

        form.addEventListener('submit', function () { leaving = true; });

        // Back, refresh and closing the tab: only the browser's own question is possible here.
        window.addEventListener('beforeunload', function (event) {
            if (unsaved()) {
                event.preventDefault();
                event.returnValue = '';
            }
        });
        window.addEventListener('pageshow', function () { leaving = false; });
    }

    /* ----------------------------------------------------------------------
       Reason dialogs: the HTML is a popover, so it opens without JavaScript, but a popover leaves the page
       behind it in reach of the Tab key. Here each one becomes a modal dialog, like the confirmation.
       ---------------------------------------------------------------------- */

    function initReasonDialogs() {
        document.querySelectorAll('dialog[popover]').forEach(function (dialog) {
            if (typeof dialog.showModal !== 'function') {
                return;
            }
            dialog.removeAttribute('popover');
            document.querySelectorAll('[popovertarget="' + dialog.id + '"]').forEach(function (button) {
                var closes = button.getAttribute('popovertargetaction') === 'hide';
                button.removeAttribute('popovertarget');
                button.addEventListener('click', function () {
                    (closes ? closeDialog : openDialog)(dialog);
                });
            });
            // A click beside the dialog still closes it.
            dialog.addEventListener('mousedown', function (event) {
                if (event.target === dialog) {
                    closeDialog(dialog);
                }
            });
        });
    }

    /* ----------------------------------------------------------------------
       Toasts: slide up, stay a moment, fade away
       ---------------------------------------------------------------------- */

    function initFlash() {
        document.querySelectorAll('[data-flash]').forEach(function (flash) {
            if (canAnimate(flash)) {
                flash.animate([
                    { opacity: 0, transform: 'translate(-50%, 12px)' },
                    { opacity: 1, transform: 'translate(-50%, 0)' }
                ], { duration: 260, easing: EASE });
            }
            window.setTimeout(function () {
                if (!canAnimate(flash)) {
                    flash.remove();
                    return;
                }
                var out = flash.animate([
                    { opacity: 1, transform: 'translate(-50%, 0)' },
                    { opacity: 0, transform: 'translate(-50%, 12px)' }
                ], { duration: 220, easing: 'ease-in', fill: 'forwards' });
                out.onfinish = function () { flash.remove(); };
            }, 4200);
        });
    }

    /* ----------------------------------------------------------------------
       Skeleton screens while the next page loads
       ---------------------------------------------------------------------- */

    function hideNavSkeleton() {
        var main = document.querySelector('[data-page]');
        if (!main) {
            return;
        }
        main.classList.remove('is-navigating');
        main.removeAttribute('aria-busy');
        main.querySelectorAll(':scope > .nav-skeleton').forEach(function (node) { node.remove(); });
    }

    function showNavSkeleton(type) {
        var main = document.querySelector('[data-page]');
        if (!main || !document.getElementById('sk-' + type)) {
            return;
        }
        hideNavSkeleton();
        closeMenus();
        var wrap = document.createElement('div');
        wrap.className = 'nav-skeleton';
        wrap.setAttribute('aria-hidden', 'true');
        wrap.appendChild(templateContent('sk-' + type));
        main.prepend(wrap);
        main.classList.add('is-navigating');
        main.setAttribute('aria-busy', 'true');
        window.scrollTo(0, 0);
    }

    function initNavSkeletons() {
        document.addEventListener('click', function (event) {
            if (event.defaultPrevented || !isPlainClick(event)) {
                return;
            }
            var link = event.target.closest('a[data-skeleton]');
            if (!link || link.target === '_blank' || link.hasAttribute('download')) {
                return;
            }
            var url = new URL(link.href, window.location.href);
            if (url.origin !== window.location.origin) {
                return;
            }
            if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash) {
                return;
            }
            showNavSkeleton(link.getAttribute('data-skeleton'));
        });

        // Coming back with the browser's Back button restores the page as it was.
        window.addEventListener('pageshow', function (event) {
            if (!event.persisted) {
                return;
            }
            hideNavSkeleton();
            document.querySelectorAll('form[data-busy]').forEach(function (form) { form.removeAttribute('data-busy'); });
            document.querySelectorAll('.is-busy').forEach(function (button) {
                button.classList.remove('is-busy');
                button.removeAttribute('aria-disabled');
            });
        });
    }

    /* ----------------------------------------------------------------------
       Small form helpers. initWithin also runs on content loaded into the details pane.
       ---------------------------------------------------------------------- */

    function initWithin(root) {
        // Reasons: the user's own words are required when the reason is "other", and the box shows only then.
        root.querySelectorAll('[data-reason]').forEach(function (reason) {
            var note = reason.form ? reason.form.querySelector('[data-reason-note]') : null;
            if (!note) {
                return;
            }
            var box = note.closest('[data-reason-other]');
            function syncNote() {
                note.required = reason.value === 'other';
                if (box) {
                    box.hidden = !note.required;
                }
            }
            reason.addEventListener('change', syncNote);
            syncNote();
        });

        root.querySelectorAll('[data-reopen]').forEach(function (dialog) {
            openDialog(dialog);
        });

        // Location in two short lists: the state, then its districts. Without JavaScript it is one long list.
        root.querySelectorAll('[data-place]').forEach(function (group) {
            var district = group.querySelector('select');
            var hint = district.options[0].cloneNode(true);
            var states = Array.from(district.querySelectorAll('optgroup')).map(function (each) {
                return { name: each.label, options: Array.from(each.children) };
            });
            var box = document.createElement('div');
            var label = document.createElement('label');
            var state = document.createElement('select');
            box.className = 'form-group';
            label.className = 'form-label';
            label.htmlFor = state.id = 'state';
            label.textContent = 'State';
            state.className = 'form-select';
            state.required = true;
            var none = new Option('Select a state', '', true, true);
            none.disabled = true;
            state.add(none);
            var current = states.find(function (each) { return each.options.some(function (option) { return option.defaultSelected; }); });
            states.forEach(function (each) {
                each.options.forEach(function (option) { option.textContent = option.textContent.trim().replace(', ' + each.name, ''); });
                state.add(new Option(each.name, each.name, each === current, each === current));
            });
            if (current) { none.defaultSelected = false; }

            function fill(keep) {
                var found = states.find(function (each) { return each.name === state.value; });
                var options = found ? found.options : [];
                hint.textContent = found ? 'Select a district' : 'Select a state first';
                district.replaceChildren.apply(district, [hint].concat(options));
                district.disabled = !found;
                if (!keep) {
                    district.selectedIndex = options.length === 1 ? 1 : 0;
                }
            }
            state.addEventListener('change', function () { fill(false); });
            group.querySelector('label').textContent = 'District';
            box.append(label, state);
            group.before(box);
            group.parentElement.classList.add('has-state');
            fill(true);
        });

        // The number of characters used, beside the help under the field.
        root.querySelectorAll('[data-count]').forEach(function (field) {
            var line = field.parentElement.querySelector('.form-under');
            if (!line || line.querySelector('.form-count')) {
                return;
            }
            var count = document.createElement('span');
            var show = function () {
                count.textContent = field.value.length.toLocaleString('en') + ' / ' + field.maxLength.toLocaleString('en');
            };
            count.className = 'form-count';
            count.setAttribute('aria-hidden', 'true');
            line.append(count);
            field.addEventListener('input', show);
            show();
        });

        // Submit Work: warn before uploading more files than allowed.
        root.querySelectorAll('input[type="file"][data-max-files]').forEach(function (input) {
            var max = parseInt(input.getAttribute('data-max-files'), 10);
            input.addEventListener('change', function () {
                if (input.files && input.files.length > max) {
                    window.alert('You may upload a maximum of ' + max + ' files per submission.');
                    input.value = '';
                }
            });
        });

        // Star ratings: say the chosen rating in words.
        root.querySelectorAll('[data-rate-input]').forEach(function (group) {
            var label = group.nextElementSibling;
            group.addEventListener('change', function () {
                var checked = group.querySelector('input:checked');
                if (checked && label && label.hasAttribute('data-rate-label')) {
                    label.textContent = checked.getAttribute('data-word') + ' · ' + checked.value + ' out of 5';
                }
            });
        });
    }

    /* ----------------------------------------------------------------------
       History: star rating dialog
       ---------------------------------------------------------------------- */

    function initRatingDialog() {
        var dialog = document.querySelector('[data-rate-dialog]');
        if (!dialog || typeof dialog.showModal !== 'function') {
            return;
        }
        var form = dialog.querySelector('[data-rate-form]');
        var submit = dialog.querySelector('[data-rate-submit]');
        var title = dialog.querySelector('[data-rate-title]');
        var label = dialog.querySelector('[data-rate-label]');

        document.addEventListener('click', function (event) {
            var trigger = event.target.closest('[data-rate]');
            if (!trigger || !isPlainClick(event)) {
                return;
            }
            event.preventDefault();
            form.reset();
            form.action = trigger.getAttribute('data-rate');
            title.textContent = 'Rate ' + trigger.getAttribute('data-rate-name');
            label.textContent = 'Choose a rating';
            submit.disabled = true;
            openDialog(dialog);
        });

        form.addEventListener('change', function () {
            submit.disabled = !form.querySelector('input[name="rating"]:checked');
        });

        dialog.querySelector('[data-rate-cancel]').addEventListener('click', function () {
            closeDialog(dialog);
        });
    }

    /* ----------------------------------------------------------------------
       Start
       ---------------------------------------------------------------------- */

    /* ----------------------------------------------------------------------
       Passwords: the eye and the checklist, for Log in / Sign up (gate.js) and Profile
       ---------------------------------------------------------------------- */

    // The same three rules the server uses (AppServiceProvider).
    var PASSWORD_RULES = [
        function (v) { return Array.from(v).length >= 8; },
        function (v) { return /\p{L}/u.test(v); },
        function (v) { return /\p{N}/u.test(v); }
    ];

    function goodPassword(value) {
        return PASSWORD_RULES.every(function (test) { return test(value); });
    }

    function tickRules(form, value) {
        var list = form.querySelector('[data-rules]');
        if (list) {
            PASSWORD_RULES.forEach(function (test, i) { list.children[i].classList.toggle('is-ok', test(value)); });
        }
    }

    function initEye(eye, input) {
        eye.addEventListener('click', function () {
            var open = input.type === 'password';
            input.type = open ? 'text' : 'password';
            eye.setAttribute('aria-pressed', String(open));
            eye.setAttribute('aria-label', open ? 'Hide password' : 'Show password');
        });
    }

    // Profile: the same help as Sign up. The server checks everything again.
    function initPasswordForm(form) {
        var fresh = form.querySelector('[data-check="new-password"]');
        var again = form.querySelector('[data-check="again"]');

        function mark(input, state, text) {
            var note = input.closest('.form-group').querySelector('[data-note]');
            input.closest('[data-field]').setAttribute('data-state', state);
            input.classList.toggle('is-invalid', state === 'bad');
            input.setAttribute('aria-invalid', String(state === 'bad'));
            note.firstElementChild.textContent = text || '';
            note.hidden = !text;
        }

        function check(input, strict) {
            var good = input === fresh ? goodPassword(input.value) : input === again && input.value !== '' && input.value === fresh.value;
            if (good) {
                mark(input, 'ok');
            } else if (strict && input.value && input === fresh) {
                mark(input, 'bad', 'Use at least 8 characters, with a letter and a number.');
            } else if (strict && input.value && input === again) {
                mark(input, 'bad', 'The passwords do not match.');
            } else {
                mark(input, '');
            }
        }

        form.classList.add('is-live');
        form.querySelectorAll('[data-field] input').forEach(function (input) {
            var caps = input.closest('.form-group').querySelector('[data-caps]');
            initEye(input.parentElement.querySelector('[data-eye]'), input);
            input.addEventListener('input', function () {
                check(input, false);
                if (input === fresh) {
                    tickRules(form, input.value);
                    if (again.value) { check(again, true); }
                }
            });
            ['keydown', 'keyup'].forEach(function (type) {
                input.addEventListener(type, function (event) {
                    if (event.getModifierState) { caps.hidden = !event.getModifierState('CapsLock'); }
                });
            });
            input.addEventListener('blur', function () {
                caps.hidden = true;
                if (input.value && (input === fresh || input === again)) { check(input, true); }
            });
        });
    }

    // Shared with the other script files.
    window.GigApp = {
        delay: delay,
        fetchPage: fetchPage,
        goodPassword: goodPassword,
        initEye: initEye,
        initWithin: initWithin,
        isPlainClick: isPlainClick,
        showNavSkeleton: showNavSkeleton,
        templateContent: templateContent,
        tickRules: tickRules
    };

    /* ----------------------------------------------------------------------
       A form came back with a mistake: mark the fields, and go to the first one
       ---------------------------------------------------------------------- */

    function initFormErrors() {
        if (!document.querySelector('[data-page]')) {
            return; // Log in and Sign up do this themselves (gate.js)
        }

        var first = null;
        document.querySelectorAll('.form-error, .note-bad:not([hidden])').forEach(function (message, index) {
            var group = message.closest('.form-group');
            var field = group && (group.querySelector('.is-invalid') || group.querySelector('input:not([type="hidden"]), select, textarea'));
            if (!field) {
                return;
            }
            message.id = message.id || 'form-error-' + index;
            field.setAttribute('aria-invalid', 'true');
            var described = (field.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
            if (described.indexOf(message.id) === -1) {
                field.setAttribute('aria-describedby', described.concat(message.id).join(' '));
            }
            if (!first && message.getClientRects().length) {
                first = { field: field, group: group };
            }
        });

        if (first) {
            first.field.focus({ preventScroll: true });
            first.group.scrollIntoView({ block: 'center', behavior: 'instant' });
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        initModals();
        initTopnav();
        initConfirm();
        initGuard();
        initReasonDialogs();
        initFlash();
        initNavSkeletons();
        initWithin(document);
        document.querySelectorAll('[data-password-form]').forEach(initPasswordForm);
        initFormErrors();
        initRatingDialog();
    });
})();
