// The confirm dialog and the tooltip, after the alert dialog and tooltip of shadcn-vega-faiz.

const button = (label, variant, action) => {
    const el = document.createElement('button');
    el.type = 'button';
    el.className = `ui-btn ui-btn--${variant}`;
    el.textContent = label;
    el.addEventListener('click', action);
    return el;
};

/** Asks before an action. The first sentence is the question, the rest explains it. */
const ask = (message, { confirm, cancel = 'Cancel', plain = false }, action) => {
    const [, question, detail] = message.match(/^(.*?[?.])\s+(.+)$/s) ?? [null, message, ''];
    const dialog = document.createElement('dialog');
    dialog.className = 'ui-dialog ui-confirm';
    dialog.setAttribute('role', 'alertdialog');
    dialog.setAttribute('aria-labelledby', 'confirm-title');

    const title = document.createElement('h2');
    title.id = 'confirm-title';
    title.className = 'text-base';
    title.textContent = question;
    dialog.append(title);

    if (detail) {
        const text = document.createElement('p');
        text.id = 'confirm-text';
        text.className = 'mt-1.5 text-muted-foreground';
        text.textContent = detail;
        dialog.setAttribute('aria-describedby', text.id);
        dialog.append(text);
    }

    const close = (then) => {
        window.removeEventListener('keydown', keys, true);
        dialog.close();
        setTimeout(() => dialog.remove(), 220);
        then?.();
    };

    const stay = button(cancel, 'secondary', () => close());
    const go = button(confirm, plain ? 'primary' : 'destructive', () => close(action));
    const actions = document.createElement('div');
    actions.className = 'mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end';
    actions.append(stay, go);
    dialog.append(actions);

    // Ahead of every other listener: a panel underneath may hold the Tab and Escape keys for itself.
    const keys = (event) => {
        if (event.key !== 'Tab' && event.key !== 'Escape') return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if (event.key === 'Escape') close();
        else (document.activeElement === stay ? go : stay).focus();
    };
    window.addEventListener('keydown', keys, true);
    dialog.addEventListener('click', (event) => { if (event.target === dialog) close(); });

    document.body.append(dialog);
    dialog.showModal();
    stay.focus();
};

document.addEventListener('livewire:init', () => {
    // Livewire's own wire:confirm sets this too, with the browser's dialog; this runs after it.
    window.Livewire.hook('directive.init', ({ el, directive }) => {
        if (directive.value !== 'confirm') return;
        const message = directive.expression;
        const { confirm = message.split(' ')[0], confirmCancel, confirmPlain } = el.dataset;
        el.__livewire_confirm = (action) => ask(message, { confirm, cancel: confirmCancel, plain: confirmPlain !== undefined }, action);
    });
});

// Tooltips: data-tip on any element. One bubble, shown on hover after a moment and at once on keyboard focus.
let tip = null;
let owner = null;
let wait = null;

const hideTip = () => {
    clearTimeout(wait);
    if (!owner) return;
    if (owner.getAttribute('aria-describedby') === 'ui-tip') owner.removeAttribute('aria-describedby');
    owner = null;
    if (tip?.isConnected) tip.hidePopover();
};

const showTip = (el) => {
    const text = el.dataset.tip;
    if (!text || !el.isConnected) return;
    hideTip();
    // wire:navigate swaps the body, and the bubble with it.
    if (!tip?.isConnected) {
        tip = document.createElement('div');
        tip.id = 'ui-tip';
        tip.className = 'ui-tip';
        tip.setAttribute('role', 'tooltip');
        tip.popover = 'manual';
        document.body.append(tip);
    }
    owner = el;
    tip.textContent = text;
    if (!el.hasAttribute('aria-describedby') && text !== el.getAttribute('aria-label')) el.setAttribute('aria-describedby', 'ui-tip');
    tip.showPopover();
    const box = el.getBoundingClientRect();
    const below = box.top < tip.offsetHeight + 12;
    const left = box.left + box.width / 2 - tip.offsetWidth / 2;
    tip.classList.toggle('is-below', below);
    tip.style.left = `${Math.max(8, Math.min(left, document.documentElement.clientWidth - tip.offsetWidth - 8))}px`;
    tip.style.top = `${below ? box.bottom + 6 : box.top - tip.offsetHeight - 6}px`;
};

document.addEventListener('pointerover', (event) => {
    if (event.pointerType === 'touch') return;
    const el = event.target.closest?.('[data-tip]');
    if (el === owner) return;
    hideTip();
    if (el) wait = setTimeout(() => showTip(el), 400);
});
document.addEventListener('focusin', (event) => {
    const el = event.target.closest?.('[data-tip]');
    if (el && event.target === el && el.matches(':focus-visible')) showTip(el);
});
document.addEventListener('focusout', hideTip);
document.addEventListener('pointerdown', hideTip, true);
document.addEventListener('scroll', hideTip, true);
document.addEventListener('keydown', (event) => { if (event.key === 'Escape') hideTip(); }, true);
document.addEventListener('livewire:navigating', hideTip);
