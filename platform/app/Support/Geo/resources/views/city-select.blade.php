@php($uid = 'geo-'.\Illuminate\Support\Str::random(8))
<div class="geo-city-select" id="{{ $uid }}" data-endpoint="{{ $endpoint }}" data-locale="{{ $locale ?? app()->getLocale() }}" {{ $attributes->only('class') }}>
    @if ($showCountry)
        <label class="geo-label" for="{{ $uid }}-country">{{ $countryLabel }}</label>
        <select class="geo-country" id="{{ $uid }}-country" name="{{ $countryName }}" @if($wireCountry) wire:model.live="{{ $wireCountry }}" @endif>
            @foreach ($countries as $c)
                <option value="{{ $c->code }}" @selected($c->code === $country)>{{ $c->localizedName($locale) }}</option>
            @endforeach
        </select>
    @endif
    <label class="geo-label" for="{{ $uid }}-city">{{ $label }}</label>
    <div class="geo-combobox" style="position:relative">
        <input type="text" class="geo-city" id="{{ $uid }}-city" name="{{ $name }}" value="{{ old($name, $value) }}" autocomplete="off"
               role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="{{ $uid }}-list" maxlength="100"
               placeholder="{{ $placeholder ?? 'Počnite kucati naziv grada' }}" @required($required)
               @if($wireCity) wire:model.live.debounce.300ms="{{ $wireCity }}" @endif>
        <input type="hidden" class="geo-city-id" name="{{ $cityIdName }}" value="{{ old($cityIdName, $cityId) }}" @if($wireCityId) wire:model="{{ $wireCityId }}" @endif>
        <ul class="geo-list" id="{{ $uid }}-list" role="listbox" hidden
            style="position:absolute;z-index:50;left:0;right:0;margin:0;padding:0;list-style:none;background:#fff;border:1px solid #cbd5e1;max-height:16rem;overflow:auto"></ul>
    </div>
    <p class="geo-hint" style="font-size:.8em;opacity:.7">Nema vašeg grada? Upišite ga ručno.</p>
</div>
@once
<script>
(function () {
    function setup(root) {
        if (root.dataset.geoReady) return; root.dataset.geoReady = '1';
        var input = root.querySelector('.geo-city'), hid = root.querySelector('.geo-city-id'), list = root.querySelector('.geo-list'),
            country = root.querySelector('.geo-country'), timer = null, seq = 0;
        function fire(el) { el.dispatchEvent(new Event('input', {bubbles: true})); el.dispatchEvent(new Event('change', {bubbles: true})); }
        function close() { list.hidden = true; input.setAttribute('aria-expanded', 'false'); }
        function render(items) {
            list.innerHTML = '';
            items.forEach(function (c) {
                var li = document.createElement('li'); li.setAttribute('role', 'option'); li.textContent = c.label; li.style.cssText = 'padding:.4rem .6rem;cursor:pointer';
                li.addEventListener('mousedown', function (e) {
                    e.preventDefault(); input.value = c.name; hid.value = c.id; fire(hid); fire(input);
                    if (country && c.country && country.value !== c.country) { country.value = c.country; fire(country); }
                    close();
                });
                list.appendChild(li);
            });
            list.hidden = items.length === 0; input.setAttribute('aria-expanded', items.length ? 'true' : 'false');
        }
        function search() {
            var mine = ++seq, params = new URLSearchParams({q: input.value});
            if (country && country.value) params.set('country', country.value);
            fetch(root.dataset.endpoint + '?' + params, {headers: {Accept: 'application/json'}})
                .then(function (r) { return r.ok ? r.json() : {data: []}; })
                .then(function (j) { if (mine === seq) render(j.data || []); }).catch(close);
        }
        input.addEventListener('input', function () { hid.value = ''; fire(hid); clearTimeout(timer); timer = setTimeout(search, 200); });
        input.addEventListener('focus', function () { if (input.value.length) search(); });
        input.addEventListener('blur', function () { setTimeout(close, 150); });
        input.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
        if (country) country.addEventListener('change', function () { hid.value = ''; fire(hid); });
    }
    function init() { document.querySelectorAll('.geo-city-select').forEach(setup); }
    document.addEventListener('DOMContentLoaded', init); document.addEventListener('livewire:navigated', init);
    new MutationObserver(init).observe(document.documentElement, {childList: true, subtree: true}); init();
})();
</script>
@endonce
