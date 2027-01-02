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
const wide = window.matchMedia('(width >= 64rem)'); // two columns, see .mini-split
let mainOwner = null;
const pressMain = () => mainOwner?.click();
if (tg?.MainButton) tg.MainButton.onClick(pressMain);

const main = () => ({
    watcher: null,

    init() {
        // Beside a conversation the list is there for reading on; the conversation has the main button.
        if (!tg?.MainButton || this.$el.closest('.mini-aside')) return;
        const button = this.$el;
        const show = this.show = () => {
            if (mainOwner !== button) return;
            if (wide.matches) return tg.MainButton.hideProgress().hide();
            tg.MainButton.setParams({ text: button.textContent.trim(), is_visible: true, is_active: !button.disabled });
            button.disabled ? tg.MainButton.showProgress(false) : tg.MainButton.hideProgress();
        };
        mainOwner = button;
        show();
        this.watcher = new MutationObserver(show);
        this.watcher.observe(button, { attributes: true, attributeFilter: ['disabled'] });
        wide.addEventListener('change', show);
    },

    destroy() {
        this.watcher?.disconnect();
        if (this.show) wide.removeEventListener('change', this.show);
        if (mainOwner !== this.$el) return; // the next button took over already
        mainOwner = null;
        tg?.MainButton?.hideProgress().hide();
    },
});

/** Ask before something typed is lost, in Telegram's own dialog where it has one. */
const ask = (question, yes) => {
    const answer = (sure) => { if (sure) yes(); };
    if (has('6.2')) tg.showConfirm(question, answer);
    else answer(window.confirm(question));
};

/** Telegram's close button asks, and so does a link that leaves the page, such as one in the list on the left. */
const guard = (changed, question) => {
    let sure = false;
    const check = (event) => {
        if (sure || goingBack || !changed()) return;
        event.preventDefault();
        ask(question, () => { sure = true; window.Livewire.navigate(event.detail.url.href); });
    };
    document.addEventListener('livewire:navigate', check);
    if (has('6.2')) tg.enableClosingConfirmation();

    return () => {
        document.removeEventListener('livewire:navigate', check);
        if (has('6.2')) tg.disableClosingConfirmation();
    };
};

/** Who can open a mailbox, until it is saved or given up. */
const access = () => {
    let changed;
    let release;

    return {
        init() {
            const wire = this.$wire;
            const state = () => JSON.stringify(wire.access);
            const before = state();
            changed = () => state() !== before;
            release = guard(changed, 'Discard your changes?');
        },

        destroy() { release(); },

        discard() { changed() ? ask('Discard your changes?', leave) : leave(); },
    };
};

/** The form that takes the place of the conversation while somebody writes, or a page of its own for a new email. */
const composer = (page = false) => {
    const question = 'Discard this message?';
    let wire; // kept, because $wire finds nothing once the form has left the page
    let before;
    let release;

    const changed = () => {
        const { body, files, to, cc, subject } = wire;
        return body !== '' || files.length > 0 || to !== before.to || cc !== before.cc || subject !== before.subject;
    };

    return {
        init() {
            wire = this.$wire;
            before = { scroll: window.scrollY, messages: wire.open?.length, to: wire.to, cc: wire.cc, subject: wire.subject };
            window.scrollTo(0, 0);
            release = guard(changed, question);
        },

        destroy() {
            release();
            if (page) return;
            // After the page is complete: to the message just sent, or to where the reader was.
            requestAnimationFrame(() => {
                if (wire.open.length > before.messages) document.querySelector('main ol > li:last-child')?.scrollIntoView({ block: 'start' });
                else window.scrollTo(0, before.scroll);
            });
        },

        discard() {
            const stop = () => page ? leave() : wire.discard();
            changed() ? ask(question, stop) : stop();
        },
    };
};

document.addEventListener('alpine:init', () => {
    window.Alpine.data('miniStart', start);
    window.Alpine.data('miniThread', thread);
    window.Alpine.data('miniMain', main);
    window.Alpine.data('miniComposer', composer);
    window.Alpine.data('miniAccess', access);
});

// Telegram's own back button. Going back in the history keeps the folder, the search and the scroll position.
let opened = 0;
let goingBack = false;
let parting = null; // what the list has to say about the conversation that was left

const leave = () => {
    const target = document.querySelector('[data-mini-back]')?.dataset.miniBack;
    if (!target) return;
    goingBack = true;
    // With two columns the page before this one is often another conversation. The address holds the folder of the list.
    if (wide.matches && document.querySelector('.mini-aside')) window.Livewire.navigate(target + window.location.search);
    else if (opened > 1) window.history.back();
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

/** The conversation that is open, in the list beside it. */
const markCurrent = () => document.querySelectorAll('.mini-aside .mini-list a').forEach((link) => {
    link.pathname === window.location.pathname ? link.setAttribute('aria-current', 'page') : link.removeAttribute('aria-current');
});
document.addEventListener('livewire:init', () => window.Livewire.hook('morphed', markCurrent));

document.addEventListener('livewire:navigated', () => {
    const deeper = document.querySelector('[data-mini-back]') !== null;
    opened += goingBack ? -1 : 1;
    if (has('6.1')) deeper ? tg.BackButton.show() : tg.BackButton.hide();
    // Scrolling inside an email must not pull the Mini App down.
    if (has('7.7')) deeper ? tg.disableVerticalSwipes() : tg.enableVerticalSwipes();
    // The list comes back as it was left, before the conversation was read, archived or answered.
    if (goingBack) window.Livewire.dispatch(deeper ? 'mini-back' : 'inbox-mail');
    // Nor does the list beside a conversation know which one was opened. Only ask when it was loaded: see layouts/mini.
    if (document.querySelector('.mini-aside .mini-list') && wide.matches) window.Livewire.dispatchTo('mini.inbox', 'inbox-mail');
    markCurrent();
    if (parting) window.dispatchEvent(new CustomEvent('toast', { detail: { message: parting } }));
    parting = null;
    goingBack = false;
});
