/* Matomo-Widget für info_center ab 3.0: Zahlen und Sparklines nachladen (Server-Cache der Stats-API) */
(function () {
    'use strict';

    function spark(values) {
        var W = 84, H = 24, n = values.length;
        if (n < 2) { return '<svg viewBox="0 0 84 24" aria-hidden="true"></svg>'; }
        var max = Math.max.apply(null, values) || 1;
        var pts = values.map(function (v, i) { return [(i / (n - 1)) * (W - 4) + 2, H - 3 - (v / max) * (H - 8)]; });
        var line = pts.map(function (p) { return p[0].toFixed(1) + ',' + p[1].toFixed(1); }).join(' ');
        var last = pts[n - 1];
        return '<svg viewBox="0 0 84 24" aria-hidden="true"><polygon class="mic-area" points="' + pts[0][0].toFixed(1) + ',' + (H - 3) + ' ' + line + ' ' + last[0].toFixed(1) + ',' + (H - 3) + '"/>' +
            '<polyline class="mic-line" points="' + line + '"/><circle class="mic-dot" cx="' + last[0].toFixed(1) + '" cy="' + last[1].toFixed(1) + '" r="2"/></svg>';
    }

    function init(widget, ctx) {
        var root = widget.querySelector('[data-mic]');
        if (!root) { return; }
        var cfg = JSON.parse(root.getAttribute('data-mic') || '{}');
        var fmt = function (n, dec) { return new Intl.NumberFormat(cfg.locale || undefined, dec ? { maximumFractionDigits: 1 } : {}).format(dec ? (n || 0) : Math.round(n || 0)); };
        var get = function (part) {
            var url = cfg.endpoint + (cfg.endpoint.indexOf('?') === -1 ? '?' : '&') + 'part=' + part + '&site=0&range=last7';
            return ctx.fetchJson(url);
        };

        get('summary').then(function (json) {
            if (!json || !json.success) { throw new Error((json && json.message) || 'error'); }
            (json.data.sites || []).forEach(function (site) {
                var row = root.querySelector('[data-site="' + site.idsite + '"]');
                if (!row) { return; }
                row.querySelector('[data-visits]').textContent = fmt(site.metrics.visits);
                var cur = site.metrics.visits, prev = site.previous.visits, d = row.querySelector('[data-delta]');
                if (prev > 0) {
                    var pct = ((cur - prev) / prev) * 100;
                    d.textContent = (pct > 0 ? '+' : '') + fmt(pct, true) + ' % ' + cfg.i18n.vs;
                    d.className = 'mic-site__delta' + (pct > 0 ? ' is-up' : (pct < 0 ? ' is-down' : ''));
                }
            });
            var upd = root.querySelector('[data-updated]');
            if (upd) {
                upd.textContent = cfg.i18n.updated + ' ' + new Date(Date.now() - (json.age || 0) * 1000).toLocaleTimeString(cfg.locale || undefined, { hour: '2-digit', minute: '2-digit' });
            }
            return get('series');
        }).then(function (json) {
            if (!json || !json.success) { return; }
            var series = json.data.series || {};
            root.querySelectorAll('[data-site]').forEach(function (row) {
                row.querySelector('.mic-site__spark').innerHTML = spark(series[row.getAttribute('data-site')] || []);
            });
        }).catch(function (e) {
            root.querySelectorAll('.mic-skeleton').forEach(function (s) { s.remove(); });
            var err = document.createElement('p');
            err.className = 'mic-error';
            err.textContent = cfg.i18n.error + ': ' + e.message;
            root.appendChild(err);
        });
    }

    if (window.InfoCenter && typeof window.InfoCenter.widget === 'function') {
        window.InfoCenter.widget('matomoinfocenter', init);
    } else {
        (window.InfoCenterWidgets = window.InfoCenterWidgets || {}).matomoinfocenter = init;
    }
})();
