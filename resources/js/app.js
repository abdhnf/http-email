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
