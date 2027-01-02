@props(['id', 'placeholder' => 'Pick a date'])

{{-- A date and a time as one value, "2026-12-27T09:00" or empty, in the time zone people see (App\Support\Clock). Days gone by cannot be chosen. --}}
@php($field = $attributes->wire('model')->value())

<div x-data="uiDateTime({ now: '{{ \App\Support\Clock::now()->format('Y-m-d\TH:i') }}' })" x-modelable="value" {{ $attributes->class('ui-date-time') }}>
    <button type="button" id="{{ $id }}" x-ref="date" class="ui-field ui-date-trigger" x-on:click="openCalendar()"
            aria-haspopup="dialog" aria-expanded="false" x-bind:aria-expanded="calendar.open" @invalid($field, $id.'-value')>
        <x-ui.icon name="calendar" class="text-muted-foreground" />
        <span id="{{ $id }}-value" class="min-w-0 flex-1 truncate text-left" x-bind:class="! date && 'text-muted-foreground'" x-text="dateLabel() || @js($placeholder)">{{ $placeholder }}</span>
        <x-ui.icon name="chevron-down" class="ui-chevron text-muted-foreground" />
    </button>

    <div class="relative">
        <input type="text" id="{{ $id }}-time" x-ref="time" x-model="typed" class="ui-field pr-8 tabular-nums" placeholder="09:00" autocomplete="off" maxlength="8"
               role="combobox" aria-label="Time, 24-hour clock" aria-haspopup="listbox" aria-expanded="false" x-bind:aria-expanded="times.open" aria-controls="{{ $id }}-times" x-bind:aria-activedescendant="times.open ? active : null"
               x-on:click="openTimes()" x-on:input="openTimes(); nearest()" x-on:keydown="timeKey($event)" x-on:change="typedTime()" @invalid($field)>
        <x-ui.icon name="clock" class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-muted-foreground" />
    </div>

    <div wire:ignore>
        <div popover="manual" class="ui-pop ui-calendar" x-ref="calendar" role="dialog" aria-label="Choose a date" x-on:keydown="calendarKey($event)">
            <div class="flex items-center gap-1">
                <button type="button" class="ui-icon-btn size-7!" aria-label="Previous month" x-on:click="goMonth(-1)" x-bind:disabled="month() <= today().slice(0, 7)"><x-ui.icon name="chevron-left" /></button>
                <p class="flex-1 text-center" aria-live="polite" x-text="title()"></p>
                <button type="button" class="ui-icon-btn size-7!" aria-label="Next month" x-on:click="goMonth(1)"><x-ui.icon name="chevron-right" /></button>
            </div>
            <div role="grid" x-bind:aria-label="title()">
                <div role="row" class="ui-calendar-week mt-1">
                    @foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $day)
                        <span role="columnheader" aria-label="{{ $day }}">{{ substr($day, 0, 2) }}</span>
                    @endforeach
                </div>
                {{-- Keyed by month, so a new month slides in from the side it lies on. --}}
                <template x-for="shown in [month()]" :key="shown">
                    <div role="rowgroup" class="ui-calendar-days" x-bind:class="direction < 0 && 'is-back'">
                        <template x-for="(week, row) in weeks()" :key="row">
                            <div role="row" class="ui-calendar-week">
                                <template x-for="day in week" :key="day">
                                    <div role="gridcell" x-bind:aria-selected="day === date">
                                        <button type="button" class="ui-day" x-bind:data-day="day" x-text="dayNumber(day)" x-on:click="pickDay(day)"
                                                x-bind:aria-label="dayName(day)" x-bind:tabindex="day === cursor ? 0 : -1" x-bind:aria-disabled="past(day)" x-bind:aria-current="day === today() ? 'date' : null"
                                                x-bind:class="{ 'is-chosen': day === date, 'is-outside': day.slice(0, 7) !== shown }"></button>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
            <div class="mt-1 flex justify-between border-t border-border pt-1">
                <x-ui.button variant="ghost" size="sm" x-on:click="pickDay(today())">Today</x-ui.button>
                <x-ui.button variant="ghost" size="sm" x-show="date" x-on:click="clear()">Clear</x-ui.button>
            </div>
        </div>

        <div popover="manual" class="ui-pop" x-ref="times">
            <div class="ui-options tabular-nums" role="listbox" id="{{ $id }}-times" x-ref="list" aria-label="Times">
                <template x-for="slot in slots()" :key="slot">
                    <div role="option" x-bind:id="'{{ $id }}-' + slot.replace(':', '')" x-bind:data-time="slot" x-bind:aria-selected="slot === time" x-text="slot" x-on:click="pickTime($el)" x-on:pointermove="$el.dataset.active === undefined && highlight($el, false)"></div>
                </template>
            </div>
        </div>
    </div>
</div>
