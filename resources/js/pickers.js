// The behaviour of <x-ui.select>, <x-ui.suggest>, <x-ui.date-time> and <x-ui.number>, after the select,
// combobox, date picker, time picker and number input of shadcn-vega-faiz.
// Panels open in the top layer, so a dialog or a scrolling table cannot cut them off.

const GAP = 4;
const EDGE = 8;

/** Puts an open panel under its field, or above it where there is more room. */
const place = (panel, field, { match = true, max = 320 } = {}) => {
    const box = field.getBoundingClientRect();
    const width = document.documentElement.clientWidth;
    const height = window.innerHeight;

    panel.style.minWidth = match ? `${Math.min(box.width, width - 2 * EDGE)}px` : '';
    panel.style.maxWidth = `${width - 2 * EDGE}px`;
    panel.style.maxHeight = 'none';

    const wanted = Math.min(panel.offsetHeight, max);
    const below = height - box.bottom - GAP - EDGE;
    const above = box.top - GAP - EDGE;
    const up = below < wanted && above > below;
    const room = Math.max(120, Math.min(max, up ? above : below));

    panel.style.maxHeight = `${room}px`;
    panel.style.left = `${Math.round(Math.max(EDGE, Math.min(box.left, width - EDGE - panel.offsetWidth)))}px`;
    panel.style.top = `${Math.round(up ? box.top - GAP - Math.min(wanted, room) : box.bottom + GAP)}px`;
    panel.classList.toggle('is-up', up);
};

/** A panel that belongs to a field. It closes when the pointer or the focus goes elsewhere. */
const floating = (options = {}) => {
    let stop = null;

    return {
        open: false,

        show(panel, field) {
            if (this.open) return;
            this.open = true;
            panel.showPopover();
            place(panel, field, options);

            const follow = (event) => {
                if (event?.target instanceof Node && panel.contains(event.target)) return;
                place(panel, field, options);
            };
            const outside = (event) => {
                if (!panel.contains(event.target) && !field.contains(event.target)) this.hide(panel);
            };
            // A press on plain text in the panel would hand the focus to the page behind it.
            const keep = (event) => { if (!event.target.closest('input')) event.preventDefault(); };
            panel.addEventListener('mousedown', keep);
            document.addEventListener('pointerdown', outside, true);
            document.addEventListener('focusin', outside, true);
            window.addEventListener('scroll', follow, true);
            window.addEventListener('resize', follow);
            stop = () => {
                panel.removeEventListener('mousedown', keep);
                document.removeEventListener('pointerdown', outside, true);
                document.removeEventListener('focusin', outside, true);
                window.removeEventListener('scroll', follow, true);
                window.removeEventListener('resize', follow);
            };
        },

        hide(panel) {
            if (!this.open) return;
            this.open = false;
            stop?.();
            if (panel.isConnected) panel.hidePopover();
        },

        destroy() { stop?.(); },
    };
};

/** The highlighted row of a list. Focus stays in the field, which names the row to screen readers. */
const listbox = {
    active: null, // id of the highlighted option

    options() { return [...this.$refs.list.querySelectorAll('[role=option]:not([hidden])')]; },

    highlight(option, scroll = true) {
        this.$refs.list.querySelectorAll('[data-active]').forEach((el) => el.removeAttribute('data-active'));
        option?.setAttribute('data-active', '');
        this.active = option?.id ?? null;
        if (scroll) option?.scrollIntoView({ block: 'nearest' });
    },

    current() { return this.options().find((el) => el.hasAttribute('data-active')); },

    move(step) {
        const all = this.options();
        const at = all.indexOf(this.current());
        this.highlight(all[at < 0 ? (step > 0 ? 0 : all.length - 1) : Math.max(0, Math.min(all.length - 1, at + step))]);
    },
};

const STEPS = { ArrowDown: 1, ArrowUp: -1, PageDown: 8, PageUp: -8, Home: -1e6, End: 1e6 };

export const select = () => ({
    ...floating(),
    ...listbox,
    value: null,
    label: '',
    query: '',
    empty: false,

    init() {
        this.label = this.$refs.label.textContent.trim();
        this.$watch('value', () => this.sync());
        this.$watch('query', () => this.filter());
        // Livewire can bring other options for the same value.
        this.watcher = new MutationObserver(() => this.sync());
        this.watcher.observe(this.$refs.list, { childList: true, characterData: true, subtree: true });
    },

    destroy() {
        this.watcher.disconnect();
        this.hide(this.$refs.panel);
    },

    sync() {
        const value = String(this.value ?? '');
        let chosen = null;
        this.$refs.list.querySelectorAll('[role=option]').forEach((el) => {
            const on = el.dataset.value === value;
            el.setAttribute('aria-selected', on);
            if (on) chosen = el;
        });
        if (chosen) this.label = chosen.textContent.trim();
    },

    filter() {
        const words = this.query.trim().toLowerCase();
        this.$refs.list.querySelectorAll('[role=option]').forEach((el) => {
            el.hidden = !el.textContent.toLowerCase().includes(words);
        });
        const left = this.options();
        this.empty = left.length === 0;
        this.highlight(left.find((el) => el.getAttribute('aria-selected') === 'true') ?? left[0]);
        if (this.open) this.$nextTick(() => place(this.$refs.panel, this.$refs.trigger));
    },

    expand() {
        if (this.open) return;
        this.query = '';
        this.sync();
        this.filter();
        this.show(this.$refs.panel, this.$refs.trigger);
        this.highlight(this.current());
        // On a phone the keyboard would cover the list it searches.
        if (this.$refs.search && !matchMedia('(pointer: coarse)').matches) this.$refs.search.focus({ preventScroll: true });
    },

    collapse(refocus = true) {
        if (refocus && this.open) this.$refs.trigger.focus({ preventScroll: true });
        this.hide(this.$refs.panel);
    },

    pick(option) {
        if (!option) return;
        this.value = option.dataset.value;
        this.collapse();
    },

    key(event) {
        const { key } = event;
        if (event.ctrlKey || event.metaKey || (event.altKey && !key.startsWith('Arrow'))) return;

        if (!this.open) {
            if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(key)) {
                event.preventDefault();
                this.expand();
            } else if (key.length === 1) {
                event.preventDefault();
                this.expand();
                this.type(key);
            }
            return;
        }

        const typing = event.target === this.$refs.search;
        if (key === 'Escape') {
            event.preventDefault();
            event.stopPropagation(); // the dialog around this field stays open
            this.collapse();
        } else if (key === 'Tab') {
            this.collapse();
        } else if (key === 'Enter' || (key === ' ' && !typing && !this.typed)) {
            event.preventDefault();
            this.pick(this.current());
        } else if (key in STEPS && !(typing && (key === 'Home' || key === 'End'))) {
            event.preventDefault();
            this.move(STEPS[key]);
        } else if (key.length === 1 && !typing) {
            event.preventDefault();
            this.type(key);
        }
    },

    /** Letters jump to the option that starts with them, or go into the search box. */
    type(letter) {
        if (this.$refs.search) {
            this.query += letter;
            this.$refs.search.focus({ preventScroll: true });
            return;
        }
        clearTimeout(this.typing);
        this.typed = (this.typed ?? '') + letter.toLowerCase();
        this.typing = setTimeout(() => { this.typed = ''; }, 600);
        const match = this.options().find((el) => el.textContent.trim().toLowerCase().startsWith(this.typed));
        if (match) this.highlight(match);
    },
});

/** A text field that offers earlier values; anything else may be typed too. */
export const suggest = () => ({
    ...floating({ max: 240 }),
    ...listbox,

    destroy() { this.hide(this.$refs.panel); },

    expand() {
        const words = this.$refs.input.value.trim().toLowerCase();
        this.$refs.list.querySelectorAll('[role=option]').forEach((el) => {
            const text = el.textContent.trim().toLowerCase();
            el.hidden = text === words || !text.includes(words);
        });
        this.highlight(null);
        if (this.options().length === 0) return this.hide(this.$refs.panel);
        if (this.open) place(this.$refs.panel, this.$refs.input, { max: 240 });
        else this.show(this.$refs.panel, this.$refs.input);
    },

    pick(option) {
        this.$refs.input.value = option.textContent.trim();
        this.$refs.input.dispatchEvent(new Event('input', { bubbles: true }));
        this.$refs.input.focus();
        this.hide(this.$refs.panel);
    },

    key(event) {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (!this.open) this.expand();
            if (this.open) this.move(STEPS[event.key]);
        } else if (!this.open) {
            return;
        } else if (event.key === 'Escape') {
            event.stopPropagation();
            this.hide(this.$refs.panel);
        } else if (event.key === 'Enter' && this.current()) {
            event.preventDefault();
            this.pick(this.current());
        }
    },
});

// Dates are plain "2026-12-27" strings; UTC only does the arithmetic, so no time zone can shift a day.
const DAY = 86400000;
const pad = (n) => String(n).padStart(2, '0');
const at = (date) => new Date(`${date}T00:00:00Z`);
const iso = (day) => day.toISOString().slice(0, 10);
const addDays = (date, n) => iso(new Date(at(date).getTime() + n * DAY));
const addMonths = (date, n) => {
    const [year, month, day] = date.split('-').map(Number);
    const last = new Date(Date.UTC(year, month + n, 0)).getUTCDate();
    return iso(new Date(Date.UTC(year, month - 1 + n, Math.min(day, last))));
};
const written = (options) => {
    const format = new Intl.DateTimeFormat('en-GB', { timeZone: 'UTC', ...options });
    return (date) => format.format(at(date));
};
const short = written({ weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
const full = written({ weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
const monthName = written({ month: 'long', year: 'numeric' });

const minutes = (time) => time.split(':').reduce((sum, part) => sum * 60 + Number(part), 0);
const clock = (total) => `${pad(Math.floor(total / 60))}:${pad(total % 60)}`;

/** Reads "9", "930", "9.30", "09:30" and "9:30 pm"; null when it is not a time. */
export const readTime = (text) => {
    const match = text.trim().toLowerCase().match(/^(\d{1,2})(?:[:.\s]?(\d{2}))?\s*(am|pm)?$/);
    if (!match) return null;
    let hour = Number(match[1]);
    const minute = Number(match[2] ?? 0);
    if (match[3]) {
        if (hour < 1 || hour > 12) return null;
        hour = (hour % 12) + (match[3] === 'pm' ? 12 : 0);
    }
    return hour < 24 && minute < 60 ? clock(hour * 60 + minute) : null;
};

/** `now` is the server's clock in the time zone of the dashboard, which need not be the browser's. */
export const dateTime = ({ now }) => {
    const loaded = performance.now();
    const calendar = floating({ match: false, max: 520 });
    const times = floating({ max: 264 });

    return {
        ...listbox,
        value: '',
        date: '',
        time: '',
        typed: '',
        cursor: '',
        direction: 1,
        calendar,
        times,

        init() {
            this.read(this.value);
            this.$watch('value', (value) => { if ((value ?? '') !== this.joined()) this.read(value); });
        },

        destroy() {
            this.calendar.hide(this.$refs.calendar);
            this.times.hide(this.$refs.times);
        },

        now() {
            const stamp = new Date(`${now}:00Z`).getTime() + (performance.now() - loaded);
            return new Date(stamp).toISOString().slice(0, 16);
        },
        today() { return this.now().slice(0, 10); },

        joined() { return this.date ? `${this.date}T${this.time}` : ''; },

        read(value) {
            const [date = '', time = ''] = (value ?? '').split('T');
            this.date = date;
            this.time = time.slice(0, 5);
            this.typed = this.time;
        },

        write() {
            this.typed = this.time;
            this.value = this.joined();
        },

        clear() {
            this.date = '';
            this.time = '';
            this.write();
            this.closeCalendar();
        },

        dateLabel() { return this.date ? short(this.date) : ''; },

        /* The calendar */
        openCalendar() {
            if (this.calendar.open) return this.closeCalendar();
            this.cursor = this.date && this.date >= this.today() ? this.date : this.today();
            this.$nextTick(() => {
                this.calendar.show(this.$refs.calendar, this.$refs.date);
                this.focusDay();
            });
        },

        closeCalendar() {
            if (this.calendar.open) this.$refs.date.focus({ preventScroll: true });
            this.calendar.hide(this.$refs.calendar);
        },

        month() { return this.cursor.slice(0, 7); },
        title() { return this.cursor ? monthName(this.cursor) : ''; },

        /** Six weeks from the Monday on or before the 1st, so the panel keeps its height. */
        weeks() {
            if (!this.cursor) return [];
            const first = `${this.month()}-01`;
            const start = addDays(first, -((at(first).getUTCDay() + 6) % 7));
            return Array.from({ length: 6 }, (_, week) => Array.from({ length: 7 }, (_, day) => addDays(start, week * 7 + day)));
        },
        dayName: (date) => full(date),
        dayNumber: (date) => Number(date.slice(8)),
        past(date) { return date < this.today(); },

        go(date, focus = true) {
            const target = date < this.today() ? this.today() : date;
            this.direction = target < this.cursor ? -1 : 1;
            this.cursor = target;
            if (focus) this.$nextTick(() => this.focusDay());
        },
        goMonth(step) { this.go(addMonths(`${this.month()}-01`, step), false); },

        focusDay() { this.$refs.calendar.querySelector(`[data-day="${this.cursor}"]`)?.focus({ preventScroll: true }); },

        calendarKey(event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                return this.closeCalendar();
            }
            if (!event.target.dataset.day) return;
            const weekday = (at(this.cursor).getUTCDay() + 6) % 7;
            const next = {
                ArrowLeft: () => addDays(this.cursor, -1),
                ArrowRight: () => addDays(this.cursor, 1),
                ArrowUp: () => addDays(this.cursor, -7),
                ArrowDown: () => addDays(this.cursor, 7),
                Home: () => addDays(this.cursor, -weekday),
                End: () => addDays(this.cursor, 6 - weekday),
                PageUp: () => addMonths(this.cursor, event.shiftKey ? -12 : -1),
                PageDown: () => addMonths(this.cursor, event.shiftKey ? 12 : 1),
            }[event.key];
            if (!next) return;
            event.preventDefault();
            this.go(next());
        },

        pickDay(date) {
            if (this.past(date)) return;
            this.date = date;
            if (!this.time) this.time = date === this.today() ? this.nextSlot() : '09:00';
            this.write();
            this.closeCalendar();
        },

        /** The next half hour from now. */
        nextSlot() {
            const next = Math.floor(minutes(this.now().slice(11)) / 30) * 30 + 30;
            return next < 1440 ? clock(next) : '23:59';
        },

        /* The time */
        slots() {
            const from = this.date === this.today() ? minutes(this.now().slice(11)) : -1;
            return Array.from({ length: 48 }, (_, i) => i * 30).filter((slot) => slot > from).map(clock);
        },

        openTimes() {
            if (this.times.open) return;
            this.times.show(this.$refs.times, this.$refs.time);
            this.$nextTick(() => this.nearest());
        },

        closeTimes() { this.times.hide(this.$refs.times); },

        nearest() {
            const wanted = minutes(readTime(this.typed) ?? '09:00');
            const all = this.options();
            this.highlight(all.find((el) => minutes(el.dataset.time) >= wanted) ?? all.at(-1));
        },

        pickTime(option) {
            if (option) this.setTime(option.dataset.time);
            this.closeTimes();
        },

        /** A time without a day means the next time the clock shows it. */
        setTime(time) {
            this.time = time;
            if (!this.date) this.date = time > this.now().slice(11) ? this.today() : addDays(this.today(), 1);
            this.write();
        },

        typedTime() {
            const time = readTime(this.typed);
            if (time) this.setTime(time);
            else if (this.typed.trim() === '' && this.date === '') this.time = '';
            else this.typed = this.time;
        },

        timeKey(event) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                if (this.times.open) this.move(STEPS[event.key]);
                else this.openTimes();
            } else if (event.key === 'Enter') {
                event.preventDefault();
                if (this.times.open && this.typed === this.time) this.pickTime(this.current());
                else this.typedTime();
                this.closeTimes();
            } else if (event.key === 'Escape' && this.times.open) {
                event.stopPropagation();
                this.typed = this.time;
                this.closeTimes();
            } else if (event.key === 'Tab') {
                this.closeTimes();
            }
        },
    };
};

/** − and + beside a number field. Holding one repeats. */
export const number = () => ({
    step(direction) {
        const input = this.$refs.input;
        const before = input.value;
        if (before === '' && direction > 0 && input.min !== '') input.value = input.min;
        else direction > 0 ? input.stepUp() : input.stepDown();
        if (input.value === before) return false;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        return true;
    },

    hold(direction) {
        this.release();
        if (!this.step(direction)) return;
        this.timer = setTimeout(() => {
            this.timer = setInterval(() => { if (!this.step(direction)) this.release(); }, 60);
        }, 400);
    },

    release() {
        clearTimeout(this.timer);
        clearInterval(this.timer);
    },

    destroy() { this.release(); },
});
