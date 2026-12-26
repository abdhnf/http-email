// Wraps the current selection of a plain <textarea> in markup and lets Livewire
// pick the change up. Gives the HTML editors a formatting toolbar without
// pulling a rich-text library into an email tool.
window.mailrouteWrapSelection = function (textarea, before, after = '') {
    if (!textarea) {
        return;
    }

    const value = textarea.value;
    const start = textarea.selectionStart ?? value.length;
    const end = textarea.selectionEnd ?? value.length;
    const selected = value.slice(start, end);

    textarea.value = value.slice(0, start) + before + selected + after + value.slice(end);
    textarea.dispatchEvent(new Event('input', { bubbles: true }));
    textarea.focus();
    textarea.selectionStart = start + before.length;
    textarea.selectionEnd = start + before.length + selected.length;
};

// Says what a Livewire request is doing: a cue while it runs, a message when it fails.
// Background polls stay quiet, except that a broken connection is reported once.
document.addEventListener('livewire:init', () => {
    const active = new Set();
    let pollFailed = false;

    // Looked up each time, because wire:navigate swaps the whole body.
    const showCue = (on) => {
        const cue = document.getElementById('loading-cue');
        cue?.classList.toggle('is-on', on);
        const text = cue?.firstElementChild;
        if (text) {
            text.textContent = on ? 'Loading…' : '';
        }
    };

    const report = (message) => window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'error', message } }));

    const messageFor = (status) => {
        if (status === 403) return 'You do not have permission to do that.';
        if (status === 404) return 'That item no longer exists. Reload the page to see the current list.';
        if (status === 413) return 'That is too large for the server to accept.';
        if (status === 429) return 'Too many requests. Wait a minute, then try again.';
        return 'Something went wrong on the server, so your last change may not be saved. Try again.';
    };

    window.Livewire.interceptRequest(({ request, onSend, onSuccess, onError, onFailure, onFinish }) => {
        const isPoll = () => [...request.messages].every((m) => m.actions.size > 0 && [...m.actions].every((a) => a.metadata.type === 'poll'));
        let poll = false;
        let timer = null;

        onSend(() => {
            poll = isPoll();
            if (poll) return;
            // Fast answers need no cue; it would only flicker.
            timer = setTimeout(() => {
                active.add(request);
                showCue(true);
            }, 250);
        });

        onSuccess(() => { pollFailed = false; });

        onError(({ response, preventDefault }) => {
            if (response.status === 419) return; // Livewire offers to reload the expired page.
            preventDefault();
            if (poll && pollFailed) return;
            pollFailed = pollFailed || poll;
            report(messageFor(response.status));
        });

        onFailure(() => {
            if (request.isCancelled() || (poll && pollFailed)) return;
            pollFailed = pollFailed || poll;
            report('Could not reach the server. Check your connection, then try again.');
        });

        onFinish(() => {
            clearTimeout(timer);
            active.delete(request);
            showCue(active.size > 0);
        });
    });
});
