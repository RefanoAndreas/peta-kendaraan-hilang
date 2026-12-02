<?php
/**
 * Halaman publik `/bazar-bb-ranmor/` — daftar kendaraan barang bukti (BB) yang
 * diserahkan pada bazar Polrestabes Surabaya 2–15 Desember 2026.
 *
 * Data ada di inc/bazar-data.php (dari PDF resmi 24 halaman, 458 unit).
 * Halaman dibuat otomatis sekali per versi plugin, tanpa perlu aktivasi ulang.
 *
 * @package kendaraan-hilang-core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once KH_CORE_DIR . 'inc/bazar-data.php';

/**
 * Slug halaman bazar.
 *
 * @return string
 */
function kh_bazar_slug() {
	return 'bazar-bb-ranmor';
}

/**
 * Apakah request ini halaman bazar?
 *
 * @return bool
 */
function kh_bazar_is_page() {
	return is_page( kh_bazar_slug() );
}

/**
 * Buat halaman bazar sekali saja (pola sama seperti /panduan/ & /wilayah/).
 */
add_action( 'init', function () {
	if ( get_option( 'kh_bazar_page' ) === KH_CORE_VERSION ) {
		return;
	}

	if ( ! get_page_by_path( kh_bazar_slug() ) ) {
		$info = kh_bazar_info();
		kses_remove_filters();
		$id = wp_insert_post(
			array(
				'post_title'   => 'Bazar BB Ranmor Polrestabes Surabaya — Daftar Kendaraan',
				'post_name'    => kh_bazar_slug(),
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '',
				'post_excerpt' => sprintf(
					'Daftar %d kendaraan barang bukti (BB) ranmor yang diserahkan di bazar Polrestabes Surabaya 2–15 Desember 2026 di Satpas Colombo. Cari nomor polisimu.',
					$info['total']
				),
			)
		);
		kses_init_filters();
		if ( is_wp_error( $id ) ) {
			return;
		}
	}

	update_option( 'kh_bazar_page', KH_CORE_VERSION, false );
} );

/**
 * Template halaman bazar.
 */
add_filter( 'template_include', function ( $template ) {
	if ( is_admin() || ! kh_bazar_is_page() ) {
		return $template;
	}
	$file = KH_CORE_DIR . 'templates/bazar.php';
	return file_exists( $file ) ? $file : $template;
}, 23 );

/**
 * Aset khusus bazar (site.css sudah dimuat lewat kh_is_info_page()).
 */
add_action( 'wp_enqueue_scripts', function () {
	if ( ! kh_bazar_is_page() ) {
		return;
	}
	wp_enqueue_style( 'kh-bazar', KH_CORE_URL . 'assets/bazar.css', array( 'kh-site' ), KH_CORE_VERSION );
	wp_enqueue_script( 'kh-bazar', KH_CORE_URL . 'assets/bazar.js', array(), KH_CORE_VERSION, true );
} );

/**
 * Blob pencarian per baris: semua yang boleh dicocokkan pengguna, huruf besar,
 * tanpa spasi/tanda baca supaya "L 4136 bak" tetap kena "L4136BAK".
 *
 * @param array $row array( blok, no, nopol, nama, kota, noka, nosin ).
 * @return string
 */
function kh_bazar_blob( $row ) {
	list( $blok, $no, $nopol, $nama, $kota, $noka, $nosin ) = $row;
	$teks = 'BLOK ' . $blok . ' ' . $blok . '-' . $no . ' ' . $nopol . ' ' . $nama . ' ' . $kota . ' ' . $noka . ' ' . $nosin;
	return strtoupper( preg_replace( '/[^A-Za-z0-9]+/', ' ', $teks ) );
}

/**
 * Tanggal bazar dalam bahasa Indonesia, mis. "2 Desember 2026".
 *
 * @param string $ymd Tanggal Y-m-d.
 * @return string
 */
function kh_bazar_tanggal_id( $ymd ) {
	$bulan = array( 1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember' );
	$ts    = strtotime( $ymd );
	if ( ! $ts ) {
		return $ymd;
	}
	return (int) gmdate( 'j', $ts ) . ' ' . $bulan[ (int) gmdate( 'n', $ts ) ] . ' ' . gmdate( 'Y', $ts );
}

/**
 * Tampilkan nomor polisi dengan format situs ("L 2308 ZX"), bukan gandeng
 * seperti di berkas bazar ("L2308ZX") — supaya sama dengan kolom `kh_plat`
 * di arsip laporan. Plat ganda ("S5095LT/W2984HA") diformat per sisi.
 *
 * @param string $plat Nomor polisi mentah dari sumber.
 * @return string
 */
function kh_bazar_plat_tampil( $plat ) {
	$plat = strtoupper( trim( (string) $plat ) );
	if ( '' === $plat || 'NIHIL' === $plat ) {
		return $plat;
	}
	$hasil = array();
	foreach ( preg_split( '#[/,]#', $plat ) as $sisi ) {
		$sisi = trim( $sisi );
		if ( '' === $sisi ) {
			continue;
		}
		$rapat = preg_replace( '/[^A-Z0-9]/', '', $sisi );
		if ( preg_match( '/^([A-Z]{1,2})(\d{1,4})([A-Z]{1,3})$/', $rapat, $m ) && ! preg_match( '/\s/', $sisi ) ) {
			$hasil[] = $m[1] . ' ' . $m[2] . ' ' . $m[3];
		} else {
			$hasil[] = $sisi;
		}
	}
	return implode( ' / ', $hasil );
}
