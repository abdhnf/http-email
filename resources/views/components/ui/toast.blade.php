<div x-data="{
        items: [],
        add(detail) {
            if (this.items.some((i) => i.message === detail.message)) return;
            const id = Date.now() + Math.random();
            this.items.push({ id, ...detail });
            setTimeout(() => this.remove(id), detail.type === 'error' ? 10000 : 4000);
        },
        remove(id) { this.items = this.items.filter((i) => i.id !== id); },
     }"
     @if (session('toast')) x-init="$nextTick(() => $dispatch('toast', { message: @js(session('toast')) }))" @endif
     x-on:toast.window="add($event.detail)"
     class="pointer-events-none fixed inset-x-4 bottom-24 z-[1090] flex flex-col items-center gap-2 sm:inset-x-auto sm:right-6 sm:items-end lg:bottom-6"
     aria-live="polite">
    <template x-for="item in items" :key="item.id">
        <div class="pointer-events-auto flex max-w-sm items-start gap-2.5 rounded-2xl border border-line bg-surface px-4 py-3 text-sm shadow-(--rz-shadow-raised)" :role="item.type === 'error' ? 'alert' : null">
            <span class="mt-1.5 size-2 shrink-0 rounded-full" :class="item.type === 'error' ? 'bg-bad' : 'bg-ok'"></span>
            <span x-text="item.message"></span>
            <button type="button" x-show="item.type === 'error'" x-on:click="remove(item.id)" class="-my-1 -mr-1 grid size-7 shrink-0 place-items-center rounded-control text-muted hover:text-ink pointer-coarse:size-11" aria-label="Dismiss"><x-ui.icon name="x" class="size-4" /></button>
        </div>
    </template>
</div>
