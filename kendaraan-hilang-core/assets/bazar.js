/* Pencarian instan daftar kendaraan bazar BB ranmor.
   Tanpa dependensi: filter 458 baris di DOM (cukup cepat, tidak perlu server). */
(function () {
	'use strict';

	var q = document.getElementById('kh-bz-q');
	var body = document.getElementById('kh-bz-body');
	if (!q || !body) {
		return;
	}

	var rows = Array.prototype.slice.call(body.querySelectorAll('.kh-bz-row'));
	var data = rows.map(function (tr) {
		return { el: tr, s: tr.getAttribute('data-s') || '', blok: tr.getAttribute('data-blok') || '' };
	});
	var count = document.getElementById('kh-bz-count');
	var empty = document.getElementById('kh-bz-empty');
	var reset = document.getElementById('kh-bz-reset');
	var chips = Array.prototype.slice.call(document.querySelectorAll('.kh-bz-chip'));
	var blok = '';
	var total = data.length;

	function norm(s) {
		return s.toUpperCase().replace(/[^A-Z0-9]+/g, ' ').trim();
	}

	/* "L 4136" → ["L","4136"]: semua potongan harus ada di baris (AND). */
	function tokens(s) {
		return norm(s).split(' ').filter(Boolean);
	}

	function render() {
		var tok = tokens(q.value);
		var tampil = 0;
		data.forEach(function (r) {
			var cocokBlok = !blok || r.blok === blok;
			var cocok = cocokBlok;
			if (cocok) {
				for (var i = 0; i < tok.length; i++) {
					if (r.s.indexOf(tok[i]) === -1) {
						cocok = false;
						break;
					}
				}
			}
			if (cocok) {
				r.el.hidden = false;
				tampil++;
			} else {
				r.el.hidden = true;
			}
		});

		if (count) {
			count.innerHTML = tok.length || blok
				? 'Menampilkan <b>' + tampil + '</b> dari ' + total + ' kendaraan.'
				: 'Menampilkan ' + total + ' dari ' + total + ' kendaraan.';
		}
		if (empty) {
			empty.hidden = tampil !== 0;
		}
		if (reset) {
			reset.hidden = !q.value;
		}
	}

	q.addEventListener('input', render);

	chips.forEach(function (c) {
		c.addEventListener('click', function () {
			chips.forEach(function (x) { x.classList.remove('is-on'); });
			c.classList.add('is-on');
			blok = c.getAttribute('data-blok') || '';
			render();
		});
	});

	if (reset) {
		reset.addEventListener('click', function () {
			q.value = '';
			q.focus();
			render();
		});
	}

	render();
})();
