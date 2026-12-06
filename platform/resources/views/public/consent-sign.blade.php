<x-layouts.public :title="$consent->title">
    <div class="bg-[#f5f5f7] min-h-[70vh]">
        <div class="mx-auto max-w-2xl px-4 py-10">
            <div class="rounded-3xl bg-white p-8 shadow-sm ring-1 ring-black/[.04]">
                <p class="text-sm font-semibold text-brand-700">{{ $practice }}</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-brand-950">{{ $consent->title }}</h1>
                <div class="mt-5 max-h-[45vh] overflow-y-auto whitespace-pre-line rounded-2xl bg-stone-50 p-5 text-[15px] leading-relaxed text-stone-800 ring-1 ring-black/[.04]">{{ $consent->body }}</div>

                @if ($consent->status === 'signed')
                    <div class="mt-6 rounded-2xl bg-emerald-50 p-5 text-center ring-1 ring-emerald-200" role="status">
                        <p class="text-lg font-semibold text-emerald-800">✓ {{ __('ui.consent_signed') }}</p>
                        <p class="mt-1 text-sm text-emerald-700">{{ $consent->signed_at?->setTimezone($timezone)->format('d.m.Y. H:i') }}</p>
                    </div>
                @else
                    <form method="POST" action="{{ $action }}" class="mt-6 space-y-4"
                          x-data="{
                              drawing: false, empty: true, ctx: null,
                              init() {
                                  const c = this.$refs.pad; const r = window.devicePixelRatio || 1;
                                  c.width = c.offsetWidth * r; c.height = c.offsetHeight * r;
                                  this.ctx = c.getContext('2d'); this.ctx.scale(r, r);
                                  this.ctx.lineWidth = 2.5; this.ctx.lineCap = 'round'; this.ctx.strokeStyle = '#0d1a31';
                              },
                              pos(e) { const b = this.$refs.pad.getBoundingClientRect(); return [e.clientX - b.left, e.clientY - b.top]; },
                              start(e) { this.drawing = true; const [x, y] = this.pos(e); this.ctx.beginPath(); this.ctx.moveTo(x, y); },
                              move(e) { if (! this.drawing) return; const [x, y] = this.pos(e); this.ctx.lineTo(x, y); this.ctx.stroke(); this.empty = false; },
                              end() { this.drawing = false; },
                              clear() { this.ctx.clearRect(0, 0, this.$refs.pad.width, this.$refs.pad.height); this.empty = true; },
                              submit(e) { if (this.empty) { e.preventDefault(); return; } this.$refs.sig.value = this.$refs.pad.toDataURL('image/png'); }
                          }"
                          x-on:submit="submit($event)">
                        @csrf
                        <div>
                            <label for="signer" class="mb-1 block text-sm font-medium text-stone-800">{{ __('ui.consent_signer_name') }}</label>
                            <input id="signer" name="signer_name" type="text" required autocomplete="name" class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 focus:border-brand-600 focus:ring-brand-600">
                        </div>
                        <div>
                            <div class="mb-1 flex items-center justify-between">
                                <span class="text-sm font-medium text-stone-800">{{ __('ui.consent_sign_here') }}</span>
                                <button type="button" x-on:click="clear()" class="text-sm font-medium text-brand-700">{{ __('ui.consent_clear') }}</button>
                            </div>
                            <canvas x-ref="pad" class="h-44 w-full touch-none rounded-2xl bg-white ring-2 ring-dashed ring-stone-300"
                                    x-on:pointerdown.prevent="start($event)" x-on:pointermove.prevent="move($event)" x-on:pointerup="end()" x-on:pointerleave="end()"></canvas>
                            <input type="hidden" name="signature" x-ref="sig">
                            @error('signature') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                        </div>
                        <label class="flex items-start gap-3 text-sm text-stone-700">
                            <input type="checkbox" name="agree" value="1" required class="mt-0.5 rounded border-stone-300 text-brand-600 focus:ring-brand-600">
                            <span>{{ __('ui.consent_agree') }}</span>
                        </label>
                        <button type="submit" :disabled="empty" class="w-full rounded-2xl bg-brand-950 px-6 py-4 font-semibold text-white disabled:opacity-40">{{ __('ui.consent_submit') }}</button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</x-layouts.public>
