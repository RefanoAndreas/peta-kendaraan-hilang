/**
 * WebMCP — tool read-only untuk agent yang berjalan di dalam browser.
 * Spesifikasi 2026: document.modelContext (Chromium ≥150); draft lama memakai
 * navigator.modelContext, jadi keduanya dideteksi. Kalau API tidak ada, file ini
 * tidak melakukan apa pun.
 *
 * Nama tool SAMA dengan endpoint MCP (/wp-json/kh/v1/mcp) supaya agent tidak
 * menemukan dua katalog berbeda.
 */
(function () {
  'use strict';

  var cfg = window.KH_AGENT || {};
  if (!cfg.rest) { return; }

  var mc = (typeof document !== 'undefined' && document.modelContext) ||
           (typeof navigator !== 'undefined' && navigator.modelContext);
  if (!mc || typeof mc.registerTool !== 'function') { return; }

  function query(params) {
    var parts = [];
    Object.keys(params || {}).forEach(function (k) {
      var v = params[k];
      if (v === undefined || v === null || v === '') { return; }
      parts.push(encodeURIComponent(k) + '=' + encodeURIComponent(v));
    });
    return parts.length ? '?' + parts.join('&') : '';
  }

  function get(url, params) {
    return fetch(url + query(params), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (res) {
        if (!res.ok) { throw new Error('REST gagal: HTTP ' + res.status); }
        return res.json();
      });
  }

  function laporan(limit) {
    return get(cfg.peta, { limit: limit || 1000 }).then(function (j) {
      return (j && j.items) ? j.items : [];
    });
  }

  function cocok(it, q) {
    if (!q) { return true; }
    var blob = [it.plat, it.judul, it.merk, it.model, it.lokasi, it.wilayah, it.polsek]
      .filter(Boolean).join(' ').toLowerCase();
    return blob.indexOf(String(q).toLowerCase()) !== -1;
  }

  var tools = [
    {
      name: 'get_site_summary',
      title: 'Ringkasan situs',
      description: 'Apa situs ini: jumlah laporan tayang, daftar wilayah di Jawa Timur, level verifikasi, kanal kontak, dan halaman penting.',
      inputSchema: { type: 'object', properties: {}, additionalProperties: false },
      annotations: { readOnlyHint: true },
      execute: function () {
        return get(cfg.summary).then(function (j) {
          return JSON.stringify({
            site: 'Peta Kendaraan Hilang',
            url: cfg.rest.replace(/\/wp-json\/.*$/, '/'),
            description: 'Laporan kehilangan kendaraan bermotor di Jawa Timur; nomor polisi lengkap, tiap laporan punya level verifikasi.',
            reports_published: j.total,
            regions: j.wilayah,
            contact_email: cfg.email,
            report_form: cfg.rest.replace(/\/wp-json\/.*$/, '/lapor/'),
            endpoints: { mcp: cfg.mcp, map: cfg.peta, card: cfg.card }
          }, null, 2);
        });
      }
    },
    {
      name: 'cari_laporan',
      title: 'Cari laporan kendaraan hilang',
      description: 'Cari laporan berdasarkan nomor polisi, model, atau lokasi; bisa disaring per wilayah, status (hilang/ditemukan) dan level verifikasi.',
      inputSchema: {
        type: 'object',
        properties: {
          q: { type: 'string', description: 'Kata kunci: nomor polisi, model, atau nama lokasi.' },
          wilayah: { type: 'string', description: 'Slug wilayah, mis. "surabaya".' },
          status: { type: 'string', enum: ['hilang', 'ditemukan'], description: 'Status laporan.' },
          verifikasi: { type: 'string', enum: ['warga', 'media', 'polisi'], description: 'Level verifikasi.' },
          limit: { type: 'integer', minimum: 1, maximum: 50, description: 'Jumlah hasil (default 10).' }
        },
        additionalProperties: false
      },
      annotations: { readOnlyHint: true },
      execute: function (input) {
        input = input || {};
        var limit = Math.max(1, Math.min(50, input.limit || 10));
        return laporan(1000).then(function (items) {
          var out = items.filter(function (it) {
            if (input.wilayah && String(it.wilayah || '').toLowerCase() !== String(input.wilayah).toLowerCase()) { return false; }
            if (input.status && String(it.status || '').toLowerCase() !== String(input.status).toLowerCase()) { return false; }
            if (input.verifikasi && String(it.verifikasi || '').toLowerCase() !== String(input.verifikasi).toLowerCase()) { return false; }
            return cocok(it, input.q);
          });
          return JSON.stringify({ total: out.length, returned: Math.min(limit, out.length), laporan: out.slice(0, limit) }, null, 2);
        });
      }
    },
    {
      name: 'get_laporan',
      title: 'Detail satu laporan',
      description: 'Detail satu laporan: nomor polisi, merek/model/tahun/warna, lokasi + koordinat, tanggal & jam, status, verifikasi, unit polisi, URL sumber.',
      inputSchema: {
        type: 'object',
        properties: {
          url: { type: 'string', description: 'URL halaman detail laporan.' },
          plat: { type: 'string', description: 'Alternatif URL: nomor polisi, mis. "W 4859 NBF".' }
        },
        additionalProperties: false
      },
      annotations: { readOnlyHint: true },
      execute: function (input) {
        input = input || {};
        var url = input.url ? String(input.url).replace(/\/$/, '') : '';
        var plat = input.plat ? String(input.plat).toUpperCase().trim() : '';
        if (!url && !plat) { return 'Isi "url" atau "plat".'; }
        return laporan(1000).then(function (items) {
          var found = items.filter(function (it) {
            if (url && String(it.url || '').replace(/\/$/, '') === url) { return true; }
            if (plat && String(it.plat || '').toUpperCase() === plat) { return true; }
            return false;
          })[0];
          return found ? JSON.stringify(found, null, 2)
                       : 'Laporan tidak ditemukan. Coba tool cari_laporan dengan kata kunci.';
        });
      }
    },
    {
      name: 'get_kontak',
      title: 'Kontak & cara melapor',
      description: 'Email kontak publik (koreksi/permintaan hapus), formulir laporan warga, dan halaman cek status.',
      inputSchema: { type: 'object', properties: {}, additionalProperties: false },
      annotations: { readOnlyHint: true },
      execute: function () {
        var base = cfg.rest.replace(/\/wp-json\/.*$/, '/');
        return Promise.resolve(JSON.stringify({
          email: cfg.email || null,
          report_form: base + 'lapor/',
          status_page: base + 'cek-status/',
          tentang: base + 'tentang/',
          ketentuan: base + 'disclaimer/',
          privasi: base + 'privasi/',
          note: 'Situs ini tidak berafiliasi dengan media, kepolisian, atau instansi mana pun.'
        }, null, 2));
      }
    }
  ];

  function register() {
    var ok = 0;
    tools.forEach(function (tool) {
      try {
        var p = mc.registerTool({
          name: tool.name,
          title: tool.title,
          description: tool.description,
          inputSchema: tool.inputSchema,
          annotations: tool.annotations,
          execute: tool.execute
        });
        if (p && typeof p.catch === 'function') { p.catch(function () {}); }
        ok++;
      } catch (err) {
        /* satu tool gagal tidak membatalkan sisanya */
      }
    });
    window.__khWebmcp = { registered: ok, version: cfg.version || null };
    document.documentElement.setAttribute('data-webmcp-tools', String(ok));
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', register);
  } else {
    register();
  }
})();
