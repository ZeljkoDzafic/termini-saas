<x-filament-panels::page>
    @if (count($this->locations()) > 1)
        <select wire:model.live="locationId" class="w-fit rounded-lg border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-gray-950/10 dark:bg-white/5">
            @foreach ($this->locations() as $id => $name)
                <option value="{{ $id }}">{{ $name }}</option>
            @endforeach
        </select>
    @endif

    @php($layout = $this->layoutTables())
    @if ($layout !== [])
        <section class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-white/5" aria-labelledby="tf-layout-h">
            <h2 id="tf-layout-h" class="text-base font-semibold">{{ __('tables.layout.title') }}</h2>
            <p class="mb-3 text-xs text-gray-600">{{ __('tables.layout.help') }}</p>
            <style>
                .tl-canvas { position: relative; width: 100%; aspect-ratio: 2 / 1; min-height: 16rem; border-radius: .75rem; background-image: linear-gradient(to right, rgb(0 0 0 / .05) 1px, transparent 1px), linear-gradient(to bottom, rgb(0 0 0 / .05) 1px, transparent 1px); background-size: 5% 10%; box-shadow: inset 0 0 0 1px rgb(0 0 0 / .1); touch-action: none; }
                .tl-table { position: absolute; transform: translate(-50%, -50%); min-width: 3.5rem; padding: .25rem .5rem; border-radius: .5rem; background: #fff; box-shadow: 0 0 0 2px #6366f1; font-size: .75rem; font-weight: 650; text-align: center; cursor: grab; user-select: none; }
                .tl-table:active { cursor: grabbing; }
                .tl-tray { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: .75rem; }
                .tl-chip { padding: .25rem .5rem; border-radius: .5rem; font-size: .75rem; box-shadow: 0 0 0 1px rgb(0 0 0 / .2); cursor: grab; }
            </style>
            <div
                x-data="{
                    tables: @js($layout),
                    drag: null,
                    start(e, t) { this.drag = t; e.target.setPointerCapture?.(e.pointerId); },
                    move(e) {
                        if (!this.drag) return;
                        const r = this.$refs.canvas.getBoundingClientRect();
                        this.drag.x = Math.max(0, Math.min(100, Math.round((e.clientX - r.left) / r.width * 100)));
                        this.drag.y = Math.max(0, Math.min(100, Math.round((e.clientY - r.top) / r.height * 100)));
                    },
                    end() { if (!this.drag) return; const t = this.drag; this.drag = null; $wire.placeTable(t.id, t.x, t.y); },
                    unplaced() { return this.tables.filter(t => t.x === null || t.y === null); },
                    place(t) { t.x = 50; t.y = 50; $wire.placeTable(t.id, 50, 50); },
                }"
                x-on:pointermove.window="move($event)"
                x-on:pointerup.window="end()"
            >
                <div class="tl-canvas" x-ref="canvas" role="group" aria-label="{{ __('tables.layout.title') }}">
                    <template x-for="t in tables.filter(t => t.x !== null && t.y !== null)" :key="t.id">
                        <div class="tl-table" :style="`left:${t.x}%;top:${t.y}%`" x-on:pointerdown.prevent="start($event, t)" tabindex="0"
                             x-on:keydown.arrow-left.prevent="t.x = Math.max(0, t.x - 1); $wire.placeTable(t.id, t.x, t.y)"
                             x-on:keydown.arrow-right.prevent="t.x = Math.min(100, t.x + 1); $wire.placeTable(t.id, t.x, t.y)"
                             x-on:keydown.arrow-up.prevent="t.y = Math.max(0, t.y - 1); $wire.placeTable(t.id, t.x, t.y)"
                             x-on:keydown.arrow-down.prevent="t.y = Math.min(100, t.y + 1); $wire.placeTable(t.id, t.x, t.y)">
                            <span x-text="t.label"></span> <span class="opacity-60" x-text="'· ' + t.capacity"></span>
                        </div>
                    </template>
                </div>
                <div class="tl-tray" x-show="unplaced().length">
                    <span class="text-xs text-gray-600">{{ __('tables.layout.unplaced') }}</span>
                    <template x-for="t in unplaced()" :key="t.id">
                        <button type="button" class="tl-chip" x-on:click="place(t)" x-text="t.label"></button>
                    </template>
                </div>
            </div>
        </section>
    @endif

    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        <x-filament::button type="submit">{{ __('tables.admin.save') }}</x-filament::button>
    </form>
</x-filament-panels::page>
