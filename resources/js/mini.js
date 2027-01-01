// The bridge between the pages under /miniapp and the Telegram app around them.
// https://core.telegram.org/bots/webapps
const tg = window.Telegram?.WebApp?.initData ? window.Telegram.WebApp : null;
const has = (version) => tg?.isVersionAtLeast(version) ?? false;

const DEVICE = 'device';

/** Telegram's encrypted storage; null where it does not exist, and then a code is asked each time. */
const readDevice = () => new Promise((resolve) => {
    if (!has('9.0')) return resolve(null);
    setTimeout(() => resolve(null), 2000); // the start must not wait for an answer that never comes
    tg.SecureStorage.getItem(DEVICE, (error, value) => resolve(error ? null : (value || null)));
});

const writeDevice = (token) => new Promise((resolve) => {
    if (!token || !has('9.0')) return resolve();
    setTimeout(resolve, 2000);
    tg.SecureStorage.setItem(DEVICE, token, () => resolve());
});

const start = () => ({
    async init() {
        if (this.$wire.screen === 'starting') this.follow(await this.$wire.arrive(tg?.initData ?? '', await readDevice()));
    },

    async connect() { this.follow(await this.$wire.connect()); },

    async verify() { this.follow(await this.$wire.verifyCode()); },

    /** A full page load: the session got a new id. */
    async follow(answer) {
        if (!answer?.go) return;
        await writeDevice(answer.device);
        window.location.replace(answer.go);
    },

    close() { tg?.close(); },
});

const thread = () => ({
    async download(email, attachment, name) {
        const url = await this.$wire.fileUrl(email, attachment);
        if (!url) return;
        if (has('8.0')) tg.downloadFile({ url, file_name: name });
        else if (tg) tg.openLink(url);
        else window.location.assign(url);
    },
});

/**
 * Gives a button of the page to Telegram's main button, which presses it. The page keeps its own button for
 * labels, states and clients without a main button.
 */
let mainOwner = null;
const pressMain = () => mainOwner?.click();
if (tg?.MainButton) tg.MainButton.onClick(pressMain);

const main = () => ({
    watcher: null,

    init() {
        if (!tg?.MainButton) return;
        const button = this.$el;
        const show = () => {
            if (mainOwner !== button) return;
            tg.MainButton.setParams({ text: button.textContent.trim(), is_visible: true, is_active: !button.disabled });
            button.disabled ? tg.MainButton.showProgress(false) : tg.MainButton.hideProgress();
        };
        mainOwner = button;
        show();
        this.watcher = new MutationObserver(show);
        this.watcher.observe(button, { attributes: true, attributeFilter: ['disabled'] });
    },

    destroy() {
        this.watcher?.disconnect();
        if (mainOwner !== this.$el) return; // the next button took over already
        mainOwner = null;
        tg?.MainButton?.hideProgress().hide();
    },
});

/** The form that takes the place of the conversation while somebody writes, or a page of its own for a new email. */
const composer = (page = false) => {
    let wire; // kept, because $wire finds nothing once the form has left the page
    let before;

    return {
        init() {
            wire = this.$wire;
            before = { scroll: window.scrollY, messages: wire.open?.length, to: wire.to, cc: wire.cc, subject: wire.subject };
            window.scrollTo(0, 0);
            if (has('6.2')) tg.enableClosingConfirmation();
        },

        destroy() {
            if (has('6.2')) tg.disableClosingConfirmation();
            if (page) return;
            // After the page is complete: to the message just sent, or to where the reader was.
            requestAnimationFrame(() => {
                if (wire.open.length > before.messages) document.querySelector('main ol > li:last-child')?.scrollIntoView({ block: 'start' });
                else window.scrollTo(0, before.scroll);
            });
        },

        discard() {
            const { body, files, to, cc, subject } = wire;
            const changed = body !== '' || files.length > 0 || to !== before.to || cc !== before.cc || subject !== before.subject;
            const question = 'Discard this message?';
            const answer = (yes) => { if (yes) page ? leave() : wire.discard(); };
            if (!changed) answer(true);
            else if (has('6.2')) tg.showConfirm(question, answer);
            else answer(window.confirm(question));
        },
    };
};

document.addEventListener('alpine:init', () => {
    window.Alpine.data('miniStart', start);
    window.Alpine.data('miniThread', thread);
    window.Alpine.data('miniMain', main);
    window.Alpine.data('miniComposer', composer);
});

// Telegram's own back button. Going back in the history keeps the folder, the search and the scroll position.
let opened = 0;
let goingBack = false;
let parting = null; // what the list has to say about the conversation that was left

const leave = () => {
    const target = document.querySelector('[data-mini-back]')?.dataset.miniBack;
    if (!target) return;
    goingBack = true;
    if (opened > 1) window.history.back();
    else window.Livewire.navigate(target);
};

const back = () => {
    const writing = document.querySelector('[data-mini-discard]');
    writing ? writing.click() : leave();
};

if (has('6.1')) tg.BackButton.onClick(back);

window.addEventListener('mini-leave', (e) => {
    parting = e.detail.message;
    leave();
});

/** Telegram picks a readable colour for the clock and its own buttons from these. */
const colours = () => {
    const ground = getComputedStyle(document.documentElement).getPropertyValue('--background').trim();
    if (!/^#[0-9a-f]{6}$/i.test(ground)) return;
    if (has('6.9')) tg.setHeaderColor(ground);
    if (has('6.1')) tg.setBackgroundColor(ground);
    if (has('7.10')) tg.setBottomBarColor(ground);
};
colours();
tg?.onEvent('themeChanged', colours);

document.addEventListener('livewire:navigated', () => {
    const deeper = document.querySelector('[data-mini-back]') !== null;
    opened += goingBack ? -1 : 1;
    if (has('6.1')) deeper ? tg.BackButton.show() : tg.BackButton.hide();
    // Scrolling inside an email must not pull the Mini App down.
    if (has('7.7')) deeper ? tg.disableVerticalSwipes() : tg.enableVerticalSwipes();
    // The list comes back as it was left, before the conversation was read, archived or answered.
    if (goingBack && !deeper) window.Livewire.dispatch('inbox-mail');
    if (parting) window.dispatchEvent(new CustomEvent('toast', { detail: { message: parting } }));
    parting = null;
    goingBack = false;
});
