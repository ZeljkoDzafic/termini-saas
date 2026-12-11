/*!
 * Widget za online zakazivanje (spec 002 PX-19).
 *
 * Ugradnja na sajt biznisa:
 *   <script src="https://<platforma>/widget.js" data-nadjitermin="<javni-slug>" data-lang="sr" async></script>
 *   (legacy: data-termini i data-dentalhub su i dalje podrzani)
 *
 * Prikazuje javne usluge, cijene i prva slobodna vremena. Klik otvara stranicu za zakazivanje na
 * platformi u novom tabu: forma i podaci klijenta nikad ne prolaze kroz sajt biznisa, nema
 * iframe-a ni kolacica trece strane. Stilovi su u Shadow DOM-u, pa se ne mijesaju sa sajtom.
 * Podatke cita samo sajt ciji je origin registrovan u postavkama lokacije (CORS).
 */
(function () {
    'use strict';

    var script = document.currentScript;
    if (!script) return;

    var slug = script.getAttribute('data-nadjitermin') || script.getAttribute('data-termini') || script.getAttribute('data-dentalhub');
    if (!slug) return;

    var base = new URL(script.src).origin;
    var lang = script.getAttribute('data-lang') || document.documentElement.lang || 'sr';
    var host = document.createElement('div');
    host.className = 'nadjitermin-widget';
    script.parentNode.insertBefore(host, script.nextSibling);

    var root = host.attachShadow ? host.attachShadow({ mode: 'open' }) : host;

    var css = [
        ':host{all:initial}',
        '.w{font-family:"DM Sans",-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#1d1d4a;background:#fff;border-radius:28px;box-shadow:0 0 0 1px rgba(0,0,0,.06),0 20px 50px -25px rgba(29,29,74,.35);padding:22px;max-width:560px;box-sizing:border-box}',
        '.h{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0 0 14px}',
        '.t{font-size:19px;font-weight:800;letter-spacing:-.02em;margin:0}',
        '.p{font-size:13px;color:#78716c;margin:2px 0 0}',
        '.b{display:inline-block;background:#b9482a;color:#fff;text-decoration:none;font-weight:700;font-size:14px;padding:11px 20px;border-radius:999px;white-space:nowrap}',
        '.s{border-top:1px solid #f0efed;padding:12px 0}',
        '.r{display:flex;justify-content:space-between;gap:12px;align-items:baseline}',
        '.n{font-weight:600;font-size:15px}',
        '.c{font-size:13px;color:#57534e;white-space:nowrap}',
        '.x{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}',
        '.x a{font-size:14px;font-weight:700;font-variant-numeric:tabular-nums;color:#2f2f78;background:#fff;box-shadow:inset 0 0 0 1.5px #d4d4f8;border-radius:999px;padding:7px 14px;text-decoration:none}',
        '.x a:hover{background:#5b5bd6;color:#fff;box-shadow:none}',
        '.e{font-size:13px;color:#a8a29e;margin-top:6px}',
        '.f{font-size:11px;color:#a8a29e;margin-top:10px;text-align:right}'
    ].join('');

    function el(tag, cls, text) {
        var node = document.createElement(tag);
        if (cls) node.className = cls;
        if (text !== undefined && text !== null) node.textContent = String(text);
        return node;
    }

    function link(href, cls, text) {
        var a = el('a', cls, text);
        // Samo linkovi na platformu: podaci dolaze sa servera, ali widget ne vjeruje ni njima.
        if (String(href).indexOf(base + '/') === 0) a.href = href;
        a.target = '_blank';
        a.rel = 'noopener';
        return a;
    }

    function appendTimes(row, item, labels) {
        var times = el('div', 'x');
        (item.times || []).forEach(function (t) { times.appendChild(link(t.url, '', t.label)); });
        if (item.times && item.times.length) {
            times.appendChild(link(item.url, '', labels.more + ' →'));
            row.appendChild(times);
        } else {
            row.appendChild(el('p', 'e', labels.none));
        }
    }

    fetch(base + '/public/widget/' + encodeURIComponent(slug) + '?lang=' + encodeURIComponent(lang), { credentials: 'omit' })
        .then(function (r) { if (!r.ok) throw new Error(String(r.status)); return r.json(); })
        .then(function (data) {
            var style = el('style'); style.textContent = css; root.appendChild(style);
            var box = el('div', 'w');
            var head = el('div', 'h');
            var titles = el('div');
            titles.appendChild(el('p', 't', data.labels.title));
            titles.appendChild(el('p', 'p', data.practice));
            head.appendChild(titles);
            head.appendChild(link(data.book_url, 'b', data.labels.book));
            box.appendChild(head);

            (data.services || []).forEach(function (s) {
                var row = el('div', 's');
                var line = el('div', 'r');
                line.appendChild(el('span', 'n', s.name));
                if (s.price) line.appendChild(el('span', 'c', s.price));
                row.appendChild(line);
                // Usluga sa varijantama: svaka varijanta ima svoje trajanje, cijenu i prva vremena.
                var variants = s.variants || [];
                if (variants.length) {
                    variants.forEach(function (v) {
                        var vl = el('div', 'r');
                        vl.appendChild(el('span', 'c', v.name + ' · ' + v.duration_min + ' min'));
                        if (v.price) vl.appendChild(el('span', 'c', v.price));
                        row.appendChild(vl);
                        appendTimes(row, v, data.labels);
                    });
                } else {
                    appendTimes(row, s, data.labels);
                }
                box.appendChild(row);
            });

            box.appendChild(el('p', 'f', data.labels.powered));
            root.appendChild(box);
        })
        .catch(function () { /* Tiho: sajt biznisa ne smije izgledati pokvareno zbog widgeta. */ });
})();
