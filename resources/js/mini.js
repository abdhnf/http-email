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

document.addEventListener('alpine:init', () => {
    window.Alpine.data('miniStart', start);
    window.Alpine.data('miniThread', thread);
});

// Telegram's own back button. Going back in the history keeps the folder, the search and the scroll position.
let opened = 0;
let goingBack = false;

const back = () => {
    const target = document.querySelector('[data-mini-back]')?.dataset.miniBack;
    if (!target) return;
    goingBack = true;
    if (opened > 1) window.history.back();
    else window.Livewire.navigate(target);
};

if (has('6.1')) {
    document.documentElement.classList.add('has-tg-back');
    tg.BackButton.onClick(back);
}

document.addEventListener('livewire:navigated', () => {
    const deeper = document.querySelector('[data-mini-back]') !== null;
    opened += goingBack ? -1 : 1;
    if (has('6.1')) {
        // wire:navigate may bring the class list of the new page.
        document.documentElement.classList.add('has-tg-back');
        deeper ? tg.BackButton.show() : tg.BackButton.hide();
    }
    // Scrolling inside an email must not pull the Mini App down.
    if (has('7.7')) deeper ? tg.disableVerticalSwipes() : tg.enableVerticalSwipes();
    // The list comes back as it was left, with the email just read still marked as unread.
    if (goingBack && !deeper) window.Livewire.dispatch('inbox-mail');
    goingBack = false;
});
