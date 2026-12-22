(function () {
    'use strict';

    function start(root) {
        const form = root.querySelector('[data-score-form] form');
        if (!form || root.awardsScoresEditor) return;
        root.awardsScoresEditor = true;
        const marks = Array.from(form.querySelectorAll('[data-score-mark]'));
        const adjustment = root.querySelector('[data-score-adjustment]');
        const total = root.querySelector('[data-score-total]');

        function refreshMarks() {
            if (!total) return;
            let current = Number(total.dataset.awardedWow);
            for (const control of marks) {
                const points = Number(control.value);
                const marked = !control.validity.badInput && /^[0-9]+$/.test(control.value) && points <= Number(control.max);
                const criterion = control.closest('[data-score-criterion]');
                if (criterion) {
                    criterion.classList.toggle('purpleTintBack', marked);
                    const indicator = criterion.querySelector('[data-score-marked]');
                    if (indicator) indicator.hidden = !marked;
                }
                if (marked) current += points;
            }
            total.textContent = String(current);
        }

        function normalizeMark(control) {
            if (!control.matches('[data-score-mark]') || !control.max || !/^[0-9]+$/.test(control.value)) return;
            const value = control.value.replace(/^0+(?=[0-9])/, '');
            const maximum = Number(control.max);
            if (Number(value) <= maximum) {
                if (control.value !== value) control.value = value;
                return;
            }
            control.value = String(maximum);
            if (adjustment) {
                adjustment.textContent = root.dataset.adjusted.replace('{max}', control.value);
                adjustment.hidden = false;
            }
        }

        function finishMark(event) {
            if (!marks.includes(event.target)) return;
            normalizeMark(event.target);
            refreshMarks();
        }

        // Normalise before the queue reads the field or a native form submits.
        root.addEventListener('change', finishMark, true);
        root.addEventListener('focusout', finishMark, true);
        root.addEventListener('input', event => {
            if (marks.includes(event.target)) refreshMarks();
        });
        form.addEventListener('submit', event => {
            if (!event.submitter || event.submitter.value !== 'cancel') {
                marks.forEach(normalizeMark);
                refreshMarks();
            }
        }, true);
        const wowPoints = form.elements.namedItem(root.dataset.prefix + 'wow_points');
        const wowButton = form.querySelector('button[value="wow"]');
        if (wowPoints) {
            wowPoints.addEventListener('keydown', event => {
                if (event.key !== 'Enter' || event.isComposing) return;
                event.preventDefault();
                if (wowButton && !wowButton.disabled) wowButton.click();
            });
        }

        const token = root.querySelector('[data-score-token]');
        const status = root.querySelector('[data-score-status]');
        const recovery = root.querySelector('[data-score-recovery]');
        const feedback = root.querySelector('[data-score-feedback]');
        const feedbackBlock = root.querySelector('[data-score-feedback-block]');
        const feedbackHeading = root.querySelector('[data-score-feedback-heading]');
        if (!token || !status || !feedback || !feedbackBlock || !window.fetch || !window.FormData ||
            !window.AbortController || !window.HTMLFormElement.prototype.requestSubmit) return;

        const prefix = root.dataset.prefix;
        const field = name => form.elements.namedItem(prefix + name);
        const controls = [...marks, feedback];
        const saved = new Map(controls.map(control => [control, control.value]));
        const queued = new Map();
        const composing = new Set();
        const entryId = Number(field('entry_id').value);
        let active = null;
        let failure = '';
        let leaving = false;
        let navigating = false;
        let resuming = false;

        function dirty() {
            return controls.filter(control => !control.disabled && (control.validity.badInput || control.value !== saved.get(control)));
        }

        function enqueue(control) {
            if (control.disabled || composing.has(control)) return;
            if (control.validity.badInput || control.value !== saved.get(control) || active) {
                queued.set(control,[control.value,control.validity.badInput]);
            } else {
                queued.delete(control);
            }
        }

        function show(message) {
            status.textContent = root.dataset[message];
            if (recovery) recovery.hidden = !['failed', 'reload', 'denied'].includes(message);
        }

        function payload(edits) {
            const patch = {};
            for (const [control, [value,badInput]] of edits) {
                if (control === feedback) {
                    patch.feedback = [{entry_id: entryId, text: value}];
                    continue;
                }
                if (value !== '' && (!/^(0|[1-9][0-9]*)$/.test(value) || Number(value) > Number(control.max))) {
                    throw new Error('invalid');
                }
                if (badInput) throw new Error('invalid');
                if (!patch.marks) patch.marks = [];
                patch.marks.push({
                    entry_id: entryId,
                    question_reference_id: Number(control.dataset.scoreMark),
                    content_revision: field('content_revision').value,
                    mark: value === '' ? null : Number(value)
                });
            }
            return JSON.stringify(patch);
        }

        function renew(fields) {
            if (typeof fields !== 'string' || fields.length > 512) throw new Error('failed');
            const document = new DOMParser().parseFromString(fields, 'text/html');
            for (const name of ['xt_csrf_name', 'xt_csrf_token']) {
                const fresh = document.querySelector('input[name="' + name + '"]');
                if (!fresh || !/^[a-f0-9-]{32,36}$/i.test(fresh.value)) throw new Error('failed');
                token.querySelector('input[name="' + name + '"]').value = fresh.value;
            }
        }

        async function send(patch, version, generation, discardToken) {
            const body = new FormData();
            for (const [name, value] of Object.entries({
                card_id: field('card_id').value, entry_id: field('entry_id').value, edit_version: version, generation, score_patch: patch
            })) body.append(prefix + name, value);
            if (discardToken) body.append(prefix + 'discard_token', discardToken);
            for (const input of token.querySelectorAll('input')) body.append(input.name, input.value);
            const abort = new AbortController();
            const timer = window.setTimeout(() => abort.abort(), 15000);
            try {
                const response = await window.fetch(root.dataset.saveUrl, {
                    method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error', body, signal: abort.signal
                });
                if (!(response.headers.get('Content-Type') || '').toLowerCase().includes('application/json')) throw new Error('failed');
                const result = await response.json();
                if (!result || result.contract_version !== 1 || typeof result.ok !== 'boolean') throw new Error('failed');
                if (result.csrf_fields !== undefined) renew(result.csrf_fields);
                if (response.status === 409 && result.ok === false && result.code === 'feedback_confirmation_required' &&
                    result.edit_version === version && result.generation === generation &&
                    /^[a-f0-9]{64}$/.test(result.discard_token) && Number.isInteger(result.discard_count) && result.discard_count > 0) return result;
                if (!response.ok || !result.ok) {
                    const messages = {invalid_request: 'invalid', stale_version: 'reload', denied: 'denied'};
                    throw new Error(messages[result.code] || 'failed');
                }
                if (result.csrf_fields === undefined || result.generation !== generation ||
                    !/^[1-9][0-9]{0,18}$/.test(result.edit_version) || BigInt(result.edit_version) !== BigInt(version) + 1n ||
                    !Number.isInteger(result.scored_entry_count) || !Number.isInteger(result.entry_count) ||
                    typeof result.wow_allocated !== 'boolean' || !Array.isArray(result.feedback_required_entry_ids)) throw new Error('failed');
                return result;
            } finally { window.clearTimeout(timer); }
        }

        function updateFeedback(result) {
            const eligible = result.wow_allocated && result.entry_count > 0 && result.scored_entry_count === result.entry_count;
            if (eligible && feedbackHeading && typeof result.feedback_heading === 'string') {
                feedbackHeading.textContent = result.feedback_heading;
            }
            feedback.disabled = !eligible;
            feedbackBlock.hidden = !eligible;
        }

        async function drain() {
            while (queued.size) {
                const edits = Array.from(queued).filter(([control,[value,badInput]]) =>
                    !control.disabled && (badInput || value !== saved.get(control)));
                queued.clear();
                if (!edits.length) break;
                const patch = payload(edits);
                const version = field('edit_version').value;
                const generation = field('generation').value;
                show('saving');
                let result = await send(patch, version, generation);
                if (!result.ok) {
                    const warning = root.dataset.discard.replace('{count}', String(result.discard_count));
                    if (!window.confirm(warning)) {
                        queued.clear();
                        failure = 'cancelled';
                        show('cancelled');
                        return false;
                    }
                    result = await send(patch, version, generation, result.discard_token);
                    if (!result.ok) throw new Error('reload');
                }
                field('edit_version').value = result.edit_version;
                for (const [control, [value]] of edits) saved.set(control, value);
                updateFeedback(result);
                show(dirty().length ? 'unsaved' : 'saved');
            }
            return true;
        }

        function runQueue() {
            if (active) return active;
            if (failure) return Promise.resolve(false);
            active = Promise.resolve().then(drain).catch(error => {
                failure = ['invalid', 'reload', 'denied'].includes(error.message) ? error.message : 'failed';
                show(failure);
                return false;
            }).finally(() => { active = null; });
            return active;
        }

        function flush() {
            marks.forEach(normalizeMark);
            refreshMarks();
            dirty().forEach(enqueue);
            return runQueue().then(success => success && !dirty().length);
        }

        function changed(event) {
            if (controls.includes(event.target) && !composing.has(event.target) && !navigating) {
                enqueue(event.target);
                if (!active && !failure && !dirty().length && status.textContent === root.dataset.unsaved) show('saved');
                runQueue();
            }
        }
        root.addEventListener('change', changed);
        root.addEventListener('focusout', changed);
        root.addEventListener('compositionstart', event => composing.add(event.target));
        root.addEventListener('compositionend', event => {
            composing.delete(event.target);
            if (document.activeElement !== event.target) changed(event);
        });
        root.addEventListener('input', event => {
            if (!controls.includes(event.target)) return;
            if (failure === 'invalid' || failure === 'cancelled') failure = '';
            if (!active && !failure && dirty().length) show('unsaved');
        });

        form.addEventListener('submit', async event => {
            if (resuming) { leaving = true; return; }
            event.preventDefault();
            if (navigating) return;
            const submitter = event.submitter;
            const wow = submitter && submitter.value === 'wow';
            const points = field('wow_points');
            if (wow && !points.checkValidity()) {
                show('invalid');
                points.focus();
                return;
            }
            navigating = true;
            try {
                if (wow && !await flush()) return;
                if (!wow && active && !await active && failure === 'cancelled') return;
                // The original native submit event must unwind before requestSubmit.
                await new Promise(resolve => window.setTimeout(resolve, 0));
                resuming = true;
                try { form.requestSubmit(submitter || undefined); }
                finally { resuming = false; }
            } finally { navigating = false; }
        });

        root.addEventListener('click', async event => {
            const link = event.target.closest('a[href]');
            if (!link || link.target === '_blank' || event.button > 0 || event.ctrlKey || event.shiftKey ||
                event.metaKey || event.altKey || link.getAttribute('href').startsWith('#') || (!active && !dirty().length)) return;
            event.preventDefault();
            if (navigating) return;
            navigating = true;
            try {
                if (await flush()) {
                    leaving = true;
                    window.location.assign(link.href);
                }
            } finally { navigating = false; }
        });
        window.addEventListener('beforeunload', event => {
            if (!leaving && (active || dirty().length)) { event.preventDefault(); event.returnValue = ''; }
        });
        window.addEventListener('pageshow', event => {
            if (event.persisted) { leaving = false; failure = 'reload'; show(failure); }
        });

        root.awardsScoresDraft = {flush};
    }

    document.querySelectorAll('[data-awards-score-editor]').forEach(start);
}());
