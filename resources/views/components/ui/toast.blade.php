<div x-data="{
        items: [],
        add(detail) {
            if (this.items.some((i) => i.message === detail.message && !i.leaving)) return;
            const id = Date.now() + Math.random();
            this.items.push({ id, leaving: false, ...detail });
            setTimeout(() => this.remove(id), ['error', 'mail'].includes(detail.type) ? 10000 : 6000);
        },
        remove(id) {
            const item = this.items.find((i) => i.id === id);
            if (!item || item.leaving) return;
            item.leaving = true;
            setTimeout(() => this.items = this.items.filter((i) => i.id !== id), 220);
        },
     }"
     @if (session('toast')) x-init="$nextTick(() => $dispatch('toast', { message: @js(session('toast')) }))" @endif
     x-on:toast.window="add($event.detail)"
     class="pointer-events-none fixed inset-x-4 bottom-[var(--toast-bottom,6rem)] z-[1090] flex flex-col items-center gap-2 lg:bottom-[var(--toast-bottom,1.5rem)]"
     aria-live="polite">
    <template x-for="item in items" :key="item.id">
        <div class="ui-toast" :class="item.leaving && 'is-leaving'" :role="item.type === 'error' ? 'alert' : null">
            <x-ui.icon name="check-circle" class="mt-0.5 text-ok" x-show="!item.type || item.type === 'success'" />
            <x-ui.icon name="inbox" class="mt-0.5 text-muted-foreground" x-show="item.type === 'mail'" />
            <x-ui.icon name="alert" class="mt-0.5 text-bad" x-show="item.type === 'error'" />
            <span class="min-w-0 flex-1 break-words" x-text="item.message"></span>
            <a x-show="item.href" :href="item.href" x-on:click.prevent="remove(item.id); Livewire.navigate(item.href)" class="link-underline pointer-coarse:-my-3 pointer-coarse:py-3">Open</a>
            <button type="button" x-show="item.type === 'error'" x-on:click="remove(item.id)" class="ui-icon-btn -my-1.5 -mr-1.5" aria-label="Dismiss"><x-ui.icon name="x" /></button>
        </div>
    </template>
</div>
