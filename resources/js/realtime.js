import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

// New mail over WebSocket (Laravel Reverb). Loaded only when the server has it turned on; without it the
// inbox still looks for new mail every 30 seconds. One connection is kept while wire:navigate changes pages.
export const listen = ({ key, user, url }) => {
    const server = new URL(url || location.origin);
    const secure = server.protocol === 'https:';
    const port = Number(server.port) || (secure ? 443 : 80);

    const echo = new Echo({
        broadcaster: 'reverb',
        client: new Pusher(key, {
            cluster: '',
            wsHost: server.hostname,
            wsPort: port,
            wssPort: port,
            forceTLS: secure,
            enabledTransports: ['ws', 'wss'],
            enableStats: false,
            channelAuthorization: {
                endpoint: '/broadcasting/auth',
                headersProvider: () => ({ 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }),
            },
        }),
        key,
    });

    const refresh = (mail = {}) => window.Livewire.dispatch('inbox-mail', mail.thread ? { thread: mail.thread } : {});

    echo.private(`inbox.${user}`).listen('.mail', (mail) => {
        refresh(mail);
        const reading = location.pathname === mail.url;
        if (!document.hidden) {
            if (!reading) window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'mail', message: `${mail.from}: ${mail.subject}`, href: mail.url } }));
        } else if (window.Notification?.permission === 'granted') {
            // The tag keeps several open tabs from showing the same mail more than once.
            const note = new Notification(mail.from, { body: `${mail.subject}\n${mail.mailbox}`, tag: `mail-${mail.id}` });
            note.onclick = () => {
                window.focus();
                window.Livewire.navigate(mail.url);
                note.close();
            };
        }
    });

    // Mail that came in while the connection was down was never announced here.
    let dropped = false;
    echo.connector.pusher.connection.bind('state_change', ({ current }) => {
        if (current === 'connected' && dropped) refresh();
        dropped = current !== 'connected' && (dropped || current === 'unavailable' || current === 'disconnected' || current === 'connecting');
    });
};
