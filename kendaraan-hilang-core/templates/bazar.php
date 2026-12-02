<?php
/**
 * Template halaman bazar BB ranmor: daftar 458 kendaraan + pencarian instan.
 *
 * @package kendaraan-hilang-core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$kh_bz      = kh_bazar_info();
$kh_rows    = kh_bazar_rows();
$kh_blocks  = kh_bazar_per_blok();
$kh_plat_q  = isset( $_GET['plat'] ) ? sanitize_text_field( wp_unslash( $_GET['plat'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="theme-color" content="#04080d">
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'kh-page-body' ); ?>>

<header class="kh-top">
	<a class="kh-home" href="<?php echo esc_url( home_url( '/' ) ); ?>">&larr; Peta</a>
	<span class="kh-top-title">Bazar BB Ranmor</span>
</header>

<main class="kh-wrap wide">

	<nav class="kh-crumbs" aria-label="Breadcrumb">
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>">Peta</a>
		<span aria-hidden="true">&rsaquo;</span>
		<span class="kh-crumbs-now">Bazar BB Ranmor</span>
	</nav>

	<span class="kh-badge is-rep">Bazar Barang Bukti</span>
	<h1>Bazar BB Ranmor Polrestabes Surabaya</h1>

	<p class="kh-legal-lead">
		Polrestabes Surabaya menyerahkan barang bukti kendaraan bermotor (BB ranmor) hasil pengungkapan
		kasus curanmor dan penipuan jual-beli motor secara gratis pada
		<strong><?php echo esc_html( kh_bazar_tanggal_id( $kh_bz['mulai'] ) ); ?>–<?php echo esc_html( kh_bazar_tanggal_id( $kh_bz['selesai'] ) ); ?></strong>
		di <strong><?php echo esc_html( $kh_bz['tempat'] ); ?></strong>. Di bawah ini <?php echo (int) $kh_bz['total']; ?> unit
		yang terdaftar dalam <?php echo count( $kh_blocks ); ?> blok. Cari nomor polisimu untuk memastikan kendaraanmu ada di lokasi.
	</p>

	<div class="kh-bz-meta">
		<div class="kh-bz-meta-item">
			<span class="kh-bz-k">Jadwal</span>
			<span class="kh-bz-v"><?php echo esc_html( kh_bazar_tanggal_id( $kh_bz['mulai'] ) ); ?> – <?php echo esc_html( kh_bazar_tanggal_id( $kh_bz['selesai'] ) ); ?></span>
		</div>
		<div class="kh-bz-meta-item">
			<span class="kh-bz-k">Lokasi</span>
			<span class="kh-bz-v"><?php echo esc_html( $kh_bz['tempat'] ); ?></span>
		</div>
		<div class="kh-bz-meta-item">
			<span class="kh-bz-k">Jumlah unit</span>
			<span class="kh-bz-v"><?php echo (int) $kh_bz['total']; ?> kendaraan · <?php echo count( $kh_blocks ); ?> blok</span>
		</div>
		<div class="kh-bz-meta-item">
			<span class="kh-bz-k">Biaya</span>
			<span class="kh-bz-v">Gratis, tanpa biaya perantara</span>
		</div>
	</div>

	<section class="kh-bz-cari" aria-labelledby="kh-bz-cari-judul">
		<h2 id="kh-bz-cari-judul" class="kh-bz-h2">Cek nomor polisi kendaraan</h2>
		<div class="kh-bz-search">
			<label class="kh-sr" for="kh-bz-q">Nomor polisi, nama, atau kota</label>
			<input id="kh-bz-q" type="search" inputmode="search" autocomplete="off" spellcheck="false"
				placeholder="Contoh: L2308, SIDOARJO, blok C" value="<?php echo esc_attr( $kh_plat_q ); ?>">
			<button type="button" id="kh-bz-reset" class="kh-bz-reset" hidden>Bersihkan</button>
		</div>

		<div class="kh-bz-chips" role="group" aria-label="Saring per blok">
			<button type="button" class="kh-bz-chip is-on" data-blok="">Semua <span><?php echo (int) $kh_bz['total']; ?></span></button>
			<?php foreach ( $kh_blocks as $kh_b => $kh_n ) : ?>
				<button type="button" class="kh-bz-chip" data-blok="<?php echo esc_attr( $kh_b ); ?>">Blok <?php echo esc_html( $kh_b ); ?> <span><?php echo (int) $kh_n; ?></span></button>
			<?php endforeach; ?>
		</div>

		<p class="kh-bz-count" aria-live="polite" id="kh-bz-count">
			Menampilkan <?php echo (int) $kh_bz['total']; ?> dari <?php echo (int) $kh_bz['total']; ?> kendaraan.
		</p>
	</section>

	<div class="kh-bz-tablewrap">
		<table class="kh-bz-table">
			<thead>
				<tr>
					<th scope="col" class="kh-bz-c-blok">Blok</th>
					<th scope="col" class="kh-bz-c-no">No</th>
					<th scope="col">Nomor polisi</th>
					<th scope="col">Kota</th>
					<th scope="col">Pemilik</th>
				</tr>
			</thead>
			<tbody id="kh-bz-body">
				<?php foreach ( $kh_rows as $kh_r ) : ?>
					<?php
					$kh_blob = kh_bazar_blob( $kh_r );
					?>
					<tr class="kh-bz-row" data-s="<?php echo esc_attr( $kh_blob ); ?>" data-blok="<?php echo esc_attr( $kh_r[0] ); ?>">
						<td class="kh-bz-c-blok" data-l="Blok"><?php echo esc_html( $kh_r[0] ); ?></td>
						<td class="kh-bz-c-no" data-l="No"><?php echo (int) $kh_r[1]; ?></td>
						<td class="kh-bz-c-nopol" data-l="Nopol">
							<span class="kh-bz-plat"><?php echo esc_html( kh_bazar_plat_tampil( $kh_r[2] ) ); ?></span>
							<span class="kh-bz-rangka">NOKA <?php echo esc_html( $kh_r[5] ); ?> · NOSIN <?php echo esc_html( $kh_r[6] ); ?></span>
						</td>
						<td data-l="Kota"><?php echo esc_html( $kh_r[4] ); ?></td>
						<td class="kh-bz-c-nama" data-l="Pemilik"><?php echo esc_html( $kh_r[3] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="kh-bz-empty" id="kh-bz-empty" hidden>
			Tidak ada kendaraan yang cocok. Coba potongan nomor polisi saja (mis. <b>L 4136</b>),
			atau <a href="<?php echo esc_url( home_url( '/lapor/' ) ); ?>">laporkan kendaraanmu hilang</a>
			supaya bisa dicocokkan dengan data bazar berikutnya.
		</p>
	</div>

	<h2 class="kh-bz-h2">Syarat pengambilan kendaraan</h2>
	<ul class="kh-bz-syarat">
		<li><strong>Identitas diri:</strong> KTP asli pemilik kendaraan.</li>
		<li><strong>Dokumen kepemilikan:</strong> BPKB asli dan/atau STNK asli.</li>
		<li><strong>Dokumen pendukung:</strong> Surat Tanda Penerimaan Laporan (STPL) kehilangan untuk kasus curanmor, atau surat keterangan dari pihak <em>leasing</em> bila kendaraan masih dalam masa kredit.</li>
		<li><strong>Tanpa biaya:</strong> penyerahan gratis. Untuk kasus pelanggaran lalu lintas/tilang, penyelesaian denda mengikuti ketentuan yang berlaku.</li>
	</ul>

	<div class="kh-bz-note">
		<p>
			<b>Sumber &amp; keterbatasan data.</b> Daftar diambil dari berkas
			&ldquo;<?php echo esc_html( $kh_bz['sumber'] ); ?>&rdquo; (24 halaman) yang beredar di kanal resmi
			Satlantas Polrestabes Surabaya, diperbarui <?php echo esc_html( kh_bazar_tanggal_id( $kh_bz['diperbarui'] ) ); ?>.
			Kolom NOKA/NOSIN disamarkan sebagian (<code>XXXX</code>) sesuai sumber. Nama pemilik ditampilkan
			sebagai <b>inisial</b> untuk menjaga privasi &mdash; verifikasi kepemilikan dilakukan petugas di lokasi.
			Kalau ada perbedaan, data resmi Polrestabes yang berlaku.
		</p>
	</div>

	<div class="kh-legal-cta" style="margin:26px 0 0">
		<a class="kh-legal-btn" href="<?php echo esc_url( home_url( '/' ) ); ?>">Cari di peta kendaraan hilang</a>
		<a class="kh-legal-btn ghost" href="<?php echo esc_url( home_url( '/lapor/' ) ); ?>">Laporkan kendaraan hilang</a>
	</div>

</main>

<footer class="kh-foot">
	Peta Kendaraan Hilang &middot; data bazar dikutip dari berkas resmi Polrestabes Surabaya.
	<?php kh_legal_nav(); ?>
</footer>

<?php wp_footer(); ?>
</body>
</html>
