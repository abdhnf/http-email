import './overlays.js';
import { attachments } from './attachments.js';
import { dateTime, number, select, suggest } from './pickers.js';

// The rich text editor behind <x-ui.editor>. Tiptap itself is loaded only on pages that have one.
// The Livewire property stays the single source: typing writes to it, and a change from the server
// (a chosen template, an inserted variable) is read back.
const mailEditor = ({ model, live, placeholder, labelledby, variables, target, autofocus }) => {
    // Outside the returned object on purpose: Alpine's reactive proxies break ProseMirror.
    let editor = null;
    let lib = null;
    let timer = null;
    let checker = null;
    let watcher = null;

    return {
        ready: false,
        source: false,
        simplify: false, // the current HTML has parts the visual editor cannot keep
        panel: null, // 'link' or 'image' while its address is being typed
        url: '',
        alt: '',
        html: '',
        state: {},

        async init() {
            this.html = this.$wire.get(model) ?? '';
            lib = await import('./editor.js');
            if (!this.$root.isConnected) return;

            editor = lib.createEditor({
                element: this.$refs.mount,
                html: this.html,
                placeholder,
                variables,
                attributes: { 'aria-labelledby': labelledby },
                onUpdate: () => this.write(lib.toHtml(editor)),
                onFocus: () => this.focused(),
                onState: () => { if (editor) this.state = lib.toolbarState(editor); },
            });
            this.simplify = this.html.trim() !== '' && lib.losesMarkup(this.html, lib.toHtml(editor));
            this.source = this.simplify;
            this.state = lib.toolbarState(editor);
            this.ready = true;
            this.mirrorErrors();
            this.$watch('$wire.' + model, (value) => this.read(value ?? ''));
            if (autofocus) this.focus();
        },

        destroy() {
            clearTimeout(timer);
            clearTimeout(checker);
            watcher?.disconnect();
            editor?.destroy();
            editor = null;
        },

        /** Livewire marks the wrapper when validation fails; the text box itself has to say so too. */
        mirrorErrors() {
            const copy = () => ['aria-invalid', 'aria-describedby'].forEach((name) => {
                const value = this.$root.getAttribute(name.replace('aria-', 'data-'));
                [editor?.view.dom, this.$refs.source].forEach((el) => el && (value ? el.setAttribute(name, value) : el.removeAttribute(name)));
            });
            watcher = new MutationObserver(copy);
            watcher.observe(this.$root, { attributes: true, attributeFilter: ['data-invalid', 'data-describedby'] });
            copy();
        },

        write(html) {
            this.html = html;
            this.$wire.set(model, html, false);
            if (live) {
                clearTimeout(timer);
                timer = setTimeout(() => this.$wire.$commit(), 500);
            }
        },

        read(html) {
            if (html === this.html) return;
            this.html = html;
            lib.load(editor, html);
            this.simplify = html.trim() !== '' && lib.losesMarkup(html, lib.toHtml(editor));
            if (this.simplify) this.source = true;
        },

        /** x-show reveals an element a moment later, and a hidden element takes no focus. */
        shown(callback) { setTimeout(callback, 50); },

        /** Back to the visual editor. If that costs layout, the button says so first. */
        showVisual() {
            clearTimeout(checker);
            lib.load(editor, this.html);
            this.source = false;
            if (this.simplify) this.write(lib.toHtml(editor));
            this.simplify = false;
            this.shown(() => editor.commands.focus());
        },

        showSource() {
            this.panel = null;
            this.source = true;
            this.shown(() => this.$refs.source.focus());
        },

        typedSource() {
            this.write(this.$refs.source.value);
            clearTimeout(checker);
            checker = setTimeout(() => {
                lib.load(editor, this.html);
                this.simplify = this.html.trim() !== '' && lib.losesMarkup(this.html, lib.toHtml(editor));
            }, 300);
        },

        /** Variables go into the field that was used last. */
        focused() {
            if (target && this.$wire.get('target') !== target) this.$wire.setTarget(target);
        },

        focus() { this.source ? this.$refs.source.focus() : editor?.commands.focus(); },

        run(name) { lib.run(editor, name); },

        /** The Text style menu reads and sets this like a field. */
        get block() { return this.state.block ?? 'p'; },
        set block(name) { if (editor && name !== this.block) this.run(name); },

        ask(panel) {
            if (this.panel === panel) { this.panel = null; return; }
            this.url = panel === 'link' ? (editor.getAttributes('link').href ?? '') : '';
            this.alt = '';
            this.panel = panel;
            this.shown(() => this.$refs.url.focus());
        },

        apply() {
            let url = this.url.trim();
            const chain = editor.chain().focus();
            if (this.panel === 'image') {
                if (/^https?:\/\//i.test(url)) chain.setImage({ src: url, alt: this.alt.trim() }).run();
            } else if (url === '') {
                chain.extendMarkRange('link').unsetLink().run();
            } else {
                if (/^[^\s@:/]+@[^\s@:/]+$/.test(url)) url = 'mailto:' + url;
                else if (!/^([a-z][a-z0-9+.-]*:|[/#]|\{\{)/i.test(url)) url = 'https://' + url;
                if (editor.state.selection.empty && !editor.isActive('link')) {
                    chain.insertContent({ type: 'text', text: this.url.trim(), marks: [{ type: 'link', attrs: { href: url } }] }).run();
                } else {
                    chain.extendMarkRange('link').setLink({ href: url }).run();
                }
            }
            this.panel = null;
        },

        /** Puts a template variable where the cursor is. */
        insert(key) {
            const text = `{{ ${key} }}`;
            if (this.source) {
                const box = this.$refs.source;
                box.setRangeText(text, box.selectionStart, box.selectionEnd, 'end');
                box.focus();
                this.typedSource();
            } else if (key === 'unsubscribe_url' && !editor.state.selection.empty) {
                editor.chain().focus().setLink({ href: text }).run();
            } else {
                editor.chain().focus().insertContent({ type: 'text', text }).run();
            }
        },
    };
};

// x-sliding-pill, on a .ui-segmented list that holds a .ui-segmented-pill: keeps the pill on the chosen
// item. It is put in place without motion the first time and slides only when the choice changes.
const CHOSEN = ':scope > :is([aria-pressed="true"], [aria-current], [aria-selected="true"])';

const slidingPill = (list, _, { cleanup }) => {
    const pill = list.querySelector(':scope > .ui-segmented-pill');
    let last = null;

    const place = () => {
        const item = list.querySelector(CHOSEN);
        if (!item || !item.offsetWidth) {
            pill.classList.remove('is-placed', 'is-moving');
            last = null;
            return;
        }
        pill.classList.toggle('is-moving', last !== null && last !== item);
        pill.style.width = `${item.offsetWidth}px`;
        pill.style.height = `${item.offsetHeight}px`;
        pill.style.translate = `${item.offsetLeft}px ${item.offsetTop}px`;
        pill.classList.add('is-placed');
        if (last !== item) {
            const over = item.offsetLeft + item.offsetWidth - list.clientWidth - list.scrollLeft;
            if (over > 0 || item.offsetLeft < list.scrollLeft) {
                list.scrollTo({ left: item.offsetLeft - (list.clientWidth - item.offsetWidth) / 2, behavior: last ? 'smooth' : 'instant' });
            }
        }
        last = item;
    };

    const mutations = new MutationObserver(place);
    mutations.observe(list, { subtree: true, childList: true, attributes: true, attributeFilter: ['aria-pressed', 'aria-current', 'aria-selected'] });
    const sizes = new ResizeObserver(place);
    [list, ...list.querySelectorAll(':scope > :is(a, button)')].forEach((el) => sizes.observe(el));
    place();
    cleanup(() => { mutations.disconnect(); sizes.disconnect(); });
};

// Tabs with their panels, see x-ui.tab-list. The chosen one is kept in the address, so a link such as
// /dashboard/docs#contacts opens it.
const tabs = (names) => ({
    tab: names[0],

    init() {
        this.read = () => { const name = location.hash.slice(1); if (names.includes(name)) this.tab = name; };
        this.read();
        window.addEventListener('hashchange', this.read);
    },

    destroy() { window.removeEventListener('hashchange', this.read); },

    show(name) {
        this.tab = name;
        history.replaceState(history.state, '', `#${name}`);
    },

    key(event) {
        const at = names.indexOf(this.tab);
        const to = { ArrowRight: at + 1, ArrowLeft: at - 1, Home: 0, End: names.length - 1 }[event.key];
        if (to === undefined) return;
        event.preventDefault();
        this.show(names.at(to % names.length));
        document.getElementById(`tab-${this.tab}`).focus();
    },
});

document.addEventListener('alpine:init', () => {
    window.Alpine.data('uiTabs', tabs);
    window.Alpine.data('mailEditor', mailEditor);
    window.Alpine.data('attachments', attachments);
    window.Alpine.data('uiSelect', select);
    window.Alpine.data('uiSuggest', suggest);
    window.Alpine.data('uiDateTime', dateTime);
    window.Alpine.data('uiNumber', number);
    window.Alpine.directive('sliding-pill', slidingPill);
});

// Livewire takes a closed dialog out of the page at once. A lifeless copy stays for the exit motion.
const leave = (el) => {
    const copy = el.cloneNode(true);
    const values = el.querySelectorAll('input, select, textarea');
    copy.querySelectorAll('input, select, textarea').forEach((field, i) => {
        if (field.type !== 'file') field.value = values[i].value;
        field.checked = values[i].checked;
    });
    [copy, ...copy.querySelectorAll('*')].forEach((node) => {
        [...node.attributes].forEach(({ name }) => {
            if (/^(id|name|for|role|x-|:|@|wire:)/.test(name)) node.removeAttribute(name);
        });
    });
    copy.setAttribute('x-ignore', '');
    copy.setAttribute('aria-hidden', 'true');
    copy.inert = true;
    document.body.append(copy);
    copy.getBoundingClientRect(); // settle the open state first, so there is something to move from
    copy.classList.add('is-leaving');
    setTimeout(() => copy.remove(), 220);
};

document.addEventListener('livewire:init', () => {
    window.Livewire.hook('morph.removing', ({ el }) => {
        if (el.classList?.contains('ui-overlay')) leave(el);
    });
});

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

// Signing in and out loads a full page, so this runs once per session.
document.addEventListener('livewire:initialized', () => {
    const realtime = document.querySelector('meta[name="realtime"]');
    if (realtime) import('./realtime.js').then(({ listen }) => listen(JSON.parse(realtime.content)));
});

// Sections rise only when a page opens, not when Livewire adds one later.
document.addEventListener('livewire:navigated', () => {
    setTimeout(() => document.querySelector('.ui-enter')?.classList.remove('ui-enter'), 700);
});
