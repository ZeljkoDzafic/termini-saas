/*!
 * Widget za online zakazivanje (spec 002 PX-19).
 *
 * Ugradnja na sajt biznisa:
 *   <script src="https://<platforma>/widget.js" data-termini="<javni-slug>" data-lang="sr" async></script>
 *   (legacy: data-dentalhub je i dalje podrzan)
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

    var slug = script.getAttribute('data-termini') || script.getAttribute('data-dentalhub');
    if (!slug) return;

    var base = new URL(script.src).origin;
    var lang = script.getAttribute('data-lang') || document.documentElement.lang || 'sr';
    var host = document.createElement('div');
    host.className = 'termini-widget';
    script.parentNode.insertBefore(host, script.nextSibling);

    var root = host.attachShadow ? host.attachShadow({ mode: 'open' }) : host;

    var css = [
        ':host{all:initial}',
        '.w{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#1d1d4a;background:#fff;border-radius:20px;box-shadow:0 0 0 1px rgba(0,0,0,.06),0 20px 50px -25px rgba(29,29,74,.35);padding:22px;max-width:560px;box-sizing:border-box}',
        '.h{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0 0 14px}',
        '.t{font-size:18px;font-weight:700;letter-spacing:-.01em;margin:0}',
        '.p{font-size:13px;color:#78716c;margin:2px 0 0}',
        '.b{display:inline-block;background:#5b5bd6;color:#fff;text-decoration:none;font-weight:600;font-size:14px;padding:10px 16px;border-radius:12px;white-space:nowrap}',
        '.s{border-top:1px solid #f0efed;padding:12px 0}',
        '.r{display:flex;justify-content:space-between;gap:12px;align-items:baseline}',
        '.n{font-weight:600;font-size:15px}',
        '.c{font-size:13px;color:#57534e;white-space:nowrap}',
        '.x{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}',
        '.x a{font-size:13px;font-weight:600;color:#1e3a8a;background:#eff6ff;border-radius:999px;padding:6px 11px;text-decoration:none}',
        '.x a:hover{background:#dbeafe}',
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
                var times = el('div', 'x');
                (s.times || []).forEach(function (t) { times.appendChild(link(t.url, '', t.label)); });
                if (s.times && s.times.length) {
                    times.appendChild(link(s.url, '', data.labels.more + ' →'));
                    row.appendChild(times);
                } else {
                    row.appendChild(el('p', 'e', data.labels.none));
                }
                box.appendChild(row);
            });

            box.appendChild(el('p', 'f', data.labels.powered));
            root.appendChild(box);
        })
        .catch(function () { /* Tiho: sajt biznisa ne smije izgledati pokvareno zbog widgeta. */ });
})();
