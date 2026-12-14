<?php
/**
 * AGENT-READINESS — membuat situs bisa dipakai agent/AI crawler.
 *
 * Mengisi temuan audit "agent-ready":
 *   1. WebMCP          — assets/agent-tools.js (tool di browser) + manifest JSON di <head>
 *   2. MCP server card — /.well-known/mcp/server-card.json (SEP-1649 / SEP-2127)
 *   3. MCP endpoint    — POST /wp-json/kh/v1/mcp (streamable HTTP, stateless, read-only)
 *   4. Markdown        — Accept: text/markdown / ?md=1 (negosiasi ketat: q_markdown > q_html)
 *   5. robots.txt      — baris Content-Signal lewat filter `robots_txt`
 *   6. Sitemap         — lastmod di index sitemap WordPress
 *
 * Tidak ada email/telepon yang ditambahkan di sini: kontak memakai opsi `kh_contact_email`
 * yang sudah dipakai halaman /contact/.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KH_AGENT_VERSION', '1.0.0' );

/**
 * Profil eksternal yang sah untuk `sameAs` (bukti entitas yang sama).
 * Hanya yang faktual: repo kode situs ini + situs penulis. Jangan tambah akun
 * media/instansi mana pun — situs ini menyatakan tidak berafiliasi.
 */
function kh_agent_same_as() {
	return array(
		'https://github.com/RefanoAndreas/peta-kendaraan-hilang',
		'https://refanoandreas.com/',
	);
}

/** Ringkasan situs — satu sumber untuk MCP, WebMCP, REST, dan schema. */
function kh_agent_summary() {
	static $cache = null;
	if ( null !== $cache ) {
		return $cache;
	}

	$counts   = wp_count_posts( 'kendaraan' );
	$publish  = isset( $counts->publish ) ? (int) $counts->publish : 0;
	$wilayah  = get_terms( array( 'taxonomy' => 'kendaraan_wilayah', 'hide_empty' => true, 'fields' => 'names' ) );
	$kecamatan = get_terms( array( 'taxonomy' => 'kendaraan_kecamatan', 'hide_empty' => true, 'fields' => 'names' ) );
	$email    = function_exists( 'kh_contact_email' ) ? kh_contact_email() : '';

	$cache = array(
		'site'              => get_bloginfo( 'name' ),
		'url'               => home_url( '/' ),
		'description'       => 'Peta interaktif laporan kehilangan kendaraan bermotor (motor & mobil) di Jawa Timur. Nomor polisi ditampilkan lengkap agar warga bisa mengenali kendaraannya; setiap laporan punya level verifikasi.',
		'language'          => 'id-ID',
		'reports_published' => $publish,
		'regions'           => is_wp_error( $wilayah ) ? array() : $wilayah,
		'subdistricts'      => is_wp_error( $kecamatan ) ? array() : $kecamatan,
		'verification_levels' => array( 'warga (belum diverifikasi)', 'media (terverifikasi media)', 'polisi (sudah lapor polisi)' ),
		'archive_after_days'  => defined( 'KH_ARSIP_HARI' ) ? (int) KH_ARSIP_HARI : null,
		'contact'           => array(
			'email'       => $email,
			'channels'    => 'Email untuk koreksi/permintaan hapus, formulir laporan untuk warga, dan halaman cek-status untuk pelapor.',
			'report_form' => home_url( '/lapor/' ),
			'status_page' => home_url( '/cek-status/' ),
		),
		'pages'             => array(
			'tentang'    => home_url( '/about/' ),
			'kontak'     => home_url( '/contact/' ),
			'ketentuan'  => home_url( '/terms/' ),
			'privasi'    => home_url( '/privacy/' ),
			'panduan'    => home_url( '/panduan/' ),
			'wilayah'    => home_url( '/wilayah/' ),
		),
		'provenance'        => 'Data dikutip dari pemberitaan media dan laporan warga. Situs ini tidak berafiliasi dengan media, kepolisian, atau instansi mana pun.',
		'endpoints'         => array(
			'map'      => rest_url( 'kh/v1/peta' ),
			'summary'  => rest_url( 'kh/v1/ringkasan' ),
			'mcp'      => rest_url( 'kh/v1/mcp' ),
			'card'     => home_url( '/.well-known/mcp/server-card.json' ),
			'llms'     => home_url( '/llms.txt' ),
		),
	);
	return $cache;
}

/* =========================================================================
 * 1. MCP ENDPOINT — streamable HTTP, stateless, read-only.
 * ====================================================================== */

/** Ambil item peta lewat REST internal (memakai logika kh_rest_peta). */
function kh_agent_map_items( $args = array() ) {
	$req = new WP_REST_Request( 'GET', '/kh/v1/peta' );
	foreach ( $args as $k => $v ) {
		if ( null !== $v && '' !== $v ) {
			$req->set_param( $k, $v );
		}
	}
	$res  = rest_do_request( $req );
	$data = $res->get_data();
	return isset( $data['items'] ) ? $data['items'] : array();
}

/** Saring item berdasarkan kata kunci (plat/lokasi/model/wilayah). */
function kh_agent_filter_items( $items, $q ) {
	$q = strtolower( trim( (string) $q ) );
	if ( '' === $q ) {
		return $items;
	}
	return array_values(
		array_filter(
			$items,
			function ( $it ) use ( $q ) {
				$blob = strtolower( implode( ' ', array(
					isset( $it['plat'] ) ? $it['plat'] : '',
					isset( $it['judul'] ) ? $it['judul'] : '',
					isset( $it['merk'] ) ? $it['merk'] : '',
					isset( $it['model'] ) ? $it['model'] : '',
					isset( $it['lokasi'] ) ? $it['lokasi'] : '',
					isset( $it['wilayah'] ) ? $it['wilayah'] : '',
					isset( $it['polsek'] ) ? $it['polsek'] : '',
				) ) );
				return false !== strpos( $blob, $q );
			}
		)
	);
}

function kh_agent_tools() {
	return array(
		array(
			'name'        => 'get_site_summary',
			'title'       => 'Ringkasan situs',
			'description' => 'Apa situs ini: tujuan, jumlah laporan tayang, daftar wilayah, level verifikasi, kanal kontak dan halaman penting.',
			'inputSchema' => array( 'type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false ),
			'annotations' => array( 'readOnlyHint' => true ),
		),
		array(
			'name'        => 'cari_laporan',
			'title'       => 'Cari laporan kendaraan hilang',
			'description' => 'Cari laporan kehilangan kendaraan berdasarkan nomor polisi, model, atau lokasi. Bisa disaring per wilayah, status (hilang/ditemukan) dan level verifikasi. Kembalikan daftar ringkas + URL halaman detail.',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'q'          => array( 'type' => 'string', 'description' => 'Kata kunci: nomor polisi (mis. "W 4859 NBF"), model, atau nama lokasi.' ),
					'wilayah'    => array( 'type' => 'string', 'description' => 'Slug wilayah, mis. "surabaya" atau "sidoarjo".' ),
					'status'     => array( 'type' => 'string', 'enum' => array( 'hilang', 'ditemukan' ), 'description' => 'Status laporan.' ),
					'verifikasi' => array( 'type' => 'string', 'enum' => array( 'warga', 'media', 'polisi' ), 'description' => 'Level verifikasi laporan.' ),
					'limit'      => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'Jumlah maksimum hasil (default 10).' ),
				),
				'additionalProperties' => false,
			),
			'annotations' => array( 'readOnlyHint' => true ),
		),
		array(
			'name'        => 'get_laporan',
			'title'       => 'Detail satu laporan',
			'description' => 'Detail lengkap satu laporan: nomor polisi, merek/model/tahun/warna, lokasi + koordinat, tanggal & jam, status, level verifikasi, unit polisi, dan URL sumber.',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'url'  => array( 'type' => 'string', 'description' => 'URL halaman detail laporan.' ),
					'plat' => array( 'type' => 'string', 'description' => 'Alternatif URL: nomor polisi, mis. "W 4859 NBF".' ),
				),
				'additionalProperties' => false,
			),
			'annotations' => array( 'readOnlyHint' => true ),
		),
		array(
			'name'        => 'get_kontak',
			'title'       => 'Kontak & cara melapor',
			'description' => 'Email kontak publik, formulir laporan warga, halaman cek status, dan batas waktu permintaan hapus/koreksi.',
			'inputSchema' => array( 'type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false ),
			'annotations' => array( 'readOnlyHint' => true ),
		),
	);
}

function kh_agent_call_tool( $name, $input ) {
	$input = is_array( $input ) ? $input : array();

	switch ( $name ) {
		case 'get_site_summary':
			return wp_json_encode( kh_agent_summary(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );

		case 'cari_laporan':
			$limit = isset( $input['limit'] ) ? max( 1, min( 50, (int) $input['limit'] ) ) : 10;
			$items = kh_agent_map_items( array(
				'wilayah'    => isset( $input['wilayah'] ) ? $input['wilayah'] : '',
				'status'     => isset( $input['status'] ) ? $input['status'] : '',
				'verifikasi' => isset( $input['verifikasi'] ) ? $input['verifikasi'] : '',
				'limit'      => 1000,
			) );
			$items = kh_agent_filter_items( $items, isset( $input['q'] ) ? $input['q'] : '' );
			$total = count( $items );
			return wp_json_encode(
				array( 'total' => $total, 'returned' => min( $limit, $total ), 'laporan' => array_slice( $items, 0, $limit ) ),
				JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
			);

		case 'get_laporan':
			$items = kh_agent_map_items( array( 'limit' => 1000 ) );
			$url   = isset( $input['url'] ) ? trim( (string) $input['url'] ) : '';
			$plat  = isset( $input['plat'] ) ? strtoupper( trim( (string) $input['plat'] ) ) : '';
			foreach ( $items as $it ) {
				$match_url  = ( '' !== $url && isset( $it['url'] ) && rtrim( $it['url'], '/' ) === rtrim( $url, '/' ) );
				$match_plat = ( '' !== $plat && isset( $it['plat'] ) && strtoupper( $it['plat'] ) === $plat );
				if ( $match_url || $match_plat ) {
					return wp_json_encode( $it, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
				}
			}
			if ( '' !== $url ) {
				/* Bisa jadi laporan arsip (>KH_ARSIP_HARI) — coba sertakan arsip. */
				$items = kh_agent_map_items( array( 'limit' => 1000, 'arsip' => true ) );
				foreach ( $items as $it ) {
					if ( isset( $it['url'] ) && rtrim( $it['url'], '/' ) === rtrim( $url, '/' ) ) {
						return wp_json_encode( $it, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
					}
				}
			}
			throw new InvalidArgumentException( 'Laporan tidak ditemukan. Coba parameter "q" di tool cari_laporan.' );

		case 'get_kontak':
			$s = kh_agent_summary();
			return wp_json_encode( array( 'contact' => $s['contact'], 'provenance' => $s['provenance'], 'pages' => $s['pages'] ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
	}

	throw new InvalidArgumentException( 'Tool tidak dikenal: ' . $name );
}

function kh_agent_mcp_message( $msg ) {
	if ( ! is_array( $msg ) || ( isset( $msg['jsonrpc'] ) ? $msg['jsonrpc'] : '' ) !== '2.0' ) {
		return array( 'jsonrpc' => '2.0', 'id' => null, 'error' => array( 'code' => -32600, 'message' => 'Invalid Request' ) );
	}
	$id     = isset( $msg['id'] ) ? $msg['id'] : null;
	$method = isset( $msg['method'] ) ? (string) $msg['method'] : '';
	$params = ( isset( $msg['params'] ) && is_array( $msg['params'] ) ) ? $msg['params'] : array();

	if ( 0 === strpos( $method, 'notifications/' ) ) {
		return null;
	}
	if ( 'initialize' === $method ) {
		$wanted    = isset( $params['protocolVersion'] ) ? (string) $params['protocolVersion'] : '2025-06-18';
		$supported = array( '2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05' );
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => array(
				'protocolVersion' => in_array( $wanted, $supported, true ) ? $wanted : '2025-06-18',
				'capabilities'    => array( 'tools' => array( 'listChanged' => false ) ),
				'serverInfo'      => array( 'name' => 'peta-kendaraan-hilang', 'title' => 'Peta Kendaraan Hilang — Jawa Timur', 'version' => KH_AGENT_VERSION ),
				'instructions'    => 'Katalog baca-saja laporan kehilangan kendaraan di Jawa Timur (data dari pemberitaan media + laporan warga; situs tidak berafiliasi dengan pihak mana pun). Nomor polisi ditampilkan lengkap. Gunakan cari_laporan untuk mencari, get_laporan untuk detail.',
			),
		);
	}
	if ( 'ping' === $method ) {
		return array( 'jsonrpc' => '2.0', 'id' => $id, 'result' => new stdClass() );
	}
	if ( 'tools/list' === $method ) {
		return array( 'jsonrpc' => '2.0', 'id' => $id, 'result' => array( 'tools' => kh_agent_tools() ) );
	}
	if ( 'tools/call' === $method ) {
		$name = isset( $params['name'] ) ? (string) $params['name'] : '';
		try {
			$text = kh_agent_call_tool( $name, isset( $params['arguments'] ) ? $params['arguments'] : array() );
			return array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'result'  => array(
					'content'           => array( array( 'type' => 'text', 'text' => $text ) ),
					'structuredContent' => json_decode( $text, true ),
					'isError'           => false,
				),
			);
		} catch ( Throwable $e ) {
			return array( 'jsonrpc' => '2.0', 'id' => $id, 'error' => array( 'code' => -32602, 'message' => $e->getMessage() ) );
		}
	}
	return array( 'jsonrpc' => '2.0', 'id' => $id, 'error' => array( 'code' => -32601, 'message' => 'Method not found: ' . $method ) );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'kh/v1', '/mcp', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function ( WP_REST_Request $req ) {
			$body = $req->get_json_params();
			if ( null === $body || '' === $body ) {
				$body = json_decode( $req->get_body(), true );
			}
			header( 'Access-Control-Allow-Origin: *' );
			header( 'Access-Control-Allow-Headers: Content-Type, Mcp-Protocol-Version, Mcp-Session-Id' );
			if ( ! is_array( $body ) ) {
				return new WP_REST_Response( array( 'jsonrpc' => '2.0', 'id' => null, 'error' => array( 'code' => -32700, 'message' => 'Parse error' ) ), 400 );
			}
			$is_batch = array_keys( $body ) === range( 0, count( $body ) - 1 );
			if ( $is_batch ) {
				$out = array();
				foreach ( $body as $m ) {
					$r = kh_agent_mcp_message( $m );
					if ( null !== $r ) {
						$out[] = $r;
					}
				}
				return new WP_REST_Response( $out, 200 );
			}
			$res = kh_agent_mcp_message( $body );
			if ( null === $res ) {
				return new WP_REST_Response( null, 202 );
			}
			return new WP_REST_Response( $res, 200 );
		},
	) );

	register_rest_route( 'kh/v1', '/mcp', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => function () {
			return new WP_REST_Response( array( 'jsonrpc' => '2.0', 'id' => null, 'error' => array( 'code' => -32601, 'message' => 'Server ini stateless; pakai POST JSON-RPC.' ) ), 405 );
		},
	) );
} );

/* =========================================================================
 * 2. MCP SERVER CARD — /.well-known/mcp/server-card.json
 * ====================================================================== */
function kh_agent_server_card() {
	$s = kh_agent_summary();
	return array(
		'$schema'     => 'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json',
		'name'        => 'com.refanoandreas/peta-kendaraan-hilang',
		'title'       => 'Peta Kendaraan Hilang — Jawa Timur',
		'version'     => KH_AGENT_VERSION,
		'description' => 'Katalog baca-saja laporan kehilangan kendaraan di Jawa Timur dengan nomor polisi dan level verifikasi.',
		'websiteUrl'  => home_url( '/' ),
		'remotes'     => array(
			array(
				'type'                      => 'streamable-http',
				'url'                       => rest_url( 'kh/v1/mcp' ),
				'supportedProtocolVersions' => array( '2025-06-18', '2025-03-26', '2024-11-05' ),
			),
		),
		'capabilities'   => array( 'tools' => array( 'listChanged' => false ) ),
		'tools'          => array_map( function ( $t ) {
			return array( 'name' => $t['name'], 'title' => $t['title'], 'description' => $t['description'], 'readOnly' => true );
		}, kh_agent_tools() ),
		'authentication' => array( 'type' => 'none', 'note' => 'Data publik. Melapor lewat formulir situs; koreksi/permintaan hapus lewat email kontak.' ),
		'contact'        => $s['contact'],
	);
}

add_action( 'init', function () {
	if ( is_admin() ) {
		return;
	}
	$path = trim( (string) parse_url( isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH ), '/' );
	if ( '.well-known/mcp/server-card.json' !== $path ) {
		return;
	}
	$json = wp_json_encode( kh_agent_server_card(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
	if ( ! headers_sent() ) {
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Access-Control-Allow-Origin: *' );
		header( 'Cache-Control: public, max-age=3600' );
		header( 'ETag: "' . md5( $json ) . '"' );
	}
	echo $json;
	exit;
}, 1 );

/* =========================================================================
 * 3. WebMCP + manifest di <head>
 * ====================================================================== */
add_action( 'wp_enqueue_scripts', function () {
	if ( is_admin() ) {
		return;
	}
	$file = KH_CORE_DIR . 'assets/agent-tools.js';
	if ( ! file_exists( $file ) ) {
		return;
	}
	wp_enqueue_script( 'kh-agent-tools', KH_CORE_URL . 'assets/agent-tools.js', array(), (string) filemtime( $file ), true );
	wp_add_inline_script( 'kh-agent-tools', 'window.KH_AGENT=' . wp_json_encode( array(
		'rest'    => rest_url( 'kh/v1' ),
		'mcp'     => rest_url( 'kh/v1/mcp' ),
		'summary' => rest_url( 'kh/v1/ringkasan' ),
		'peta'    => rest_url( 'kh/v1/peta' ),
		'card'    => home_url( '/.well-known/mcp/server-card.json' ),
		'email'   => function_exists( 'kh_contact_email' ) ? kh_contact_email() : '',
		'version' => KH_AGENT_VERSION,
	), JSON_UNESCAPED_SLASHES ) . ';', 'before' );
}, 100 );

add_action( 'wp_head', function () {
	if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	$manifest = array(
		'name'        => 'peta-kendaraan-hilang',
		'version'     => KH_AGENT_VERSION,
		'description' => 'Laporan kehilangan kendaraan di Jawa Timur; data publik, tanpa login.',
		'webmcp'      => 'imperative modelContext.registerTool on load (4 tool) + form cari deklaratif (toolname/tooldescription)',
		'endpoints'   => array(
			'mcp'     => rest_url( 'kh/v1/mcp' ),
			'map'     => rest_url( 'kh/v1/peta' ),
			'summary' => rest_url( 'kh/v1/ringkasan' ),
			'card'    => home_url( '/.well-known/mcp/server-card.json' ),
			'llms'    => home_url( '/llms.txt' ),
		),
		'tools'       => array_map( function ( $t ) {
			return array( 'name' => $t['name'], 'description' => $t['description'], 'inputSchema' => $t['inputSchema'] );
		}, kh_agent_tools() ),
		'contact'     => function_exists( 'kh_contact_email' ) ? kh_contact_email() : '',
	);
	echo '<script type="application/json" id="kh-agent-manifest">'
		. wp_json_encode( $manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
		. '</script>' . "\n";
}, 21 );

/* =========================================================================
 * 4. MARKDOWN NEGOTIATION
 * ====================================================================== */
function kh_wants_markdown() {
	if ( isset( $_GET['md'] ) && '0' !== $_GET['md'] ) {
		return true;
	}
	$accept = strtolower( (string) ( isset( $_SERVER['HTTP_ACCEPT'] ) ? $_SERVER['HTTP_ACCEPT'] : '' ) );
	if ( '' === $accept || false === strpos( $accept, 'text/markdown' ) ) {
		return false;
	}

	$q_md   = 1.0;
	$q_html = null;
	if ( preg_match( '/text\/markdown\s*;\s*q=([0-9.]+)/', $accept, $m ) ) {
		$q_md = (float) $m[1];
	}
	if ( false !== strpos( $accept, 'text/html' ) ) {
		$q_html = 1.0;
		if ( preg_match( '/text\/html\s*;\s*q=([0-9.]+)/', $accept, $m ) ) {
			$q_html = (float) $m[1];
		}
	}

	if ( $q_md <= 0 ) {
		return false;
	}
	if ( null === $q_html ) {
		return true;
	}
	return $q_md > $q_html;
}

add_action( 'template_redirect', function () {
	if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_feed() || is_robots() || wp_doing_ajax() ) {
		return;
	}
	if ( ! kh_wants_markdown() ) {
		return;
	}
	if ( function_exists( 'do_action' ) ) {
		do_action( 'litespeed_control_set_nocache', 'markdown representation' );
	}
	ob_start( 'kh_md_convert_buffer' );
}, 1 );

function kh_md_convert_buffer( $html ) {
	$md = kh_html_to_markdown( (string) $html );
	if ( '' === $md ) {
		return (string) $html;
	}
	if ( ! headers_sent() ) {
		header_remove( 'Content-Type' );
		header_remove( 'Content-Length' );
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'Vary: Accept' );
		header( 'X-Markdown-Representation: 1' );
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
	}
	return $md;
}

function kh_html_to_markdown( $html ) {
	if ( '' === trim( (string) $html ) ) {
		return '';
	}

	$title = '';
	if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $m ) ) {
		$title = trim( html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES, 'UTF-8' ) );
	}
	$desc = '';
	if ( preg_match( '/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)["\']/i', $html, $m ) ) {
		$desc = trim( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) );
	}
	$canon = '';
	if ( preg_match( '/<link[^>]+rel=["\']canonical["\'][^>]+href=["\']([^"\']+)["\']/i', $html, $m ) ) {
		$canon = $m[1];
	}

	$body = $html;
	if ( preg_match( '/<body[^>]*>(.*)<\/body>/is', $body, $m ) ) {
		$body = $m[1];
	}
	$body = preg_replace( array(
		'/<script\b.*?<\/script>/is',
		'/<style\b.*?<\/style>/is',
		'/<noscript\b.*?<\/noscript>/is',
		'/<svg\b.*?<\/svg>/is',
		'/<template\b.*?<\/template>/is',
		'/<button\b.*?<\/button>/is',
		'/<!--.*?-->/s',
	), ' ', $body );

	$md = kh_md_block( $body );
	$md = preg_replace( '/\n{3,}/u', "\n\n", (string) $md );
	$md = trim( $md );

	$head = '# ' . ( '' !== $title ? $title : get_bloginfo( 'name' ) ) . "\n\n";
	if ( '' !== $desc ) {
		$head .= '> ' . $desc . "\n\n";
	}
	if ( '' !== $canon ) {
		$head .= 'Sumber: ' . $canon . "\n\n";
	}
	return $head . $md . "\n";
}

function kh_md_block( $html ) {
	$s = $html;

	$s = preg_replace_callback( '/<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', function ( $m ) {
		$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $m[2] ) ) );
		return '' === $text ? '' : '[' . $text . '](' . $m[1] . ')';
	}, $s );
	$s = preg_replace_callback( '/<img\b[^>]*>/is', function ( $m ) {
		$src = preg_match( '/src=["\']([^"\']+)["\']/i', $m[0], $x ) ? $x[1] : '';
		$alt = preg_match( '/alt=["\']([^"\']*)["\']/i', $m[0], $y ) ? trim( html_entity_decode( $y[1], ENT_QUOTES, 'UTF-8' ) ) : '';
		return $src ? '![' . $alt . '](' . $src . ')' : '';
	}, $s );
	$s = preg_replace( '/<(strong|b)\b[^>]*>(.*?)<\/\1>/is', '**$2**', $s );
	$s = preg_replace( '/<(em|i)\b[^>]*>(.*?)<\/\1>/is', '_$2_', $s );

	foreach ( array( 1, 2, 3, 4, 5, 6 ) as $lvl ) {
		$s = preg_replace_callback( '/<h' . $lvl . '\b[^>]*>(.*?)<\/h' . $lvl . '>/is', function ( $m ) use ( $lvl ) {
			$t = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $m[1] ) ) );
			$t = html_entity_decode( $t, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			return '' === $t ? '' : "\n\n" . str_repeat( '#', $lvl ) . ' ' . $t . "\n\n";
		}, $s );
	}

	$s = preg_replace_callback( '/<ol\b[^>]*>(.*?)<\/ol>/is', function ( $m ) {
		return "\n\n" . kh_md_list_items( $m[1], true ) . "\n\n";
	}, $s );
	$s = preg_replace_callback( '/<ul\b[^>]*>(.*?)<\/ul>/is', function ( $m ) {
		return "\n\n" . kh_md_list_items( $m[1], false ) . "\n\n";
	}, $s );

	$s = preg_replace( '/<hr\b[^>]*>/is', "\n\n---\n\n", $s );
	$s = preg_replace( '/<br\b[^>]*>/is', "\n", $s );
	$s = preg_replace( '/<\/?(p|div|section|article|main|header|footer|aside|figure|figcaption|form|fieldset|dl|dt|dd|address|nav|tr|td|th|tbody|thead|table|ul|ol|li|h[1-6])\b[^>]*>/is', "\n\n", $s );
	$s = wp_strip_all_tags( $s );
	$s = html_entity_decode( (string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

	$s = str_replace( "\xc2\xa0", ' ', (string) $s );
	$s = preg_replace( '/[ \t]+/u', ' ', (string) $s );
	$s = preg_replace( '/ *\n */u', "\n", (string) $s );
	$s = preg_replace( '/\n{3,}/u', "\n\n", (string) $s );

	$lines = array();
	foreach ( explode( "\n", (string) $s ) as $line ) {
		$line = trim( $line );
		if ( '' === $line || preg_match( '/^(-|\*|\d+\.)$/', $line ) ) {
			$line = '';
		}
		$lines[] = $line;
	}
	return trim( preg_replace( '/\n{3,}/u', "\n\n", implode( "\n", $lines ) ) );
}

function kh_md_list_items( $html, $ordered = false ) {
	preg_match_all( '/<li\b[^>]*>(.*?)<\/li>/is', $html, $m );
	if ( empty( $m[1] ) ) {
		return '';
	}
	$lines = array();
	$i     = 0;
	foreach ( $m[1] as $li ) {
		$i++;
		$t = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $li ) ) );
		$t = trim( (string) html_entity_decode( $t, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$t = trim( preg_replace( '/#{1,6}\s+/', '', $t ) );
		if ( '' === $t ) {
			continue;
		}
		$lines[] = ( $ordered ? $i . '. ' : '- ' ) . $t;
	}
	return implode( "\n", $lines );
}

/* =========================================================================
 * 4b. REDIRECT slug lama halaman legal → slug Inggris (/tentang/ → /about/).
 *     `_wp_old_slug` tidak selalu terbentuk setelah wp_update_post, dan tautan di
 *     konten halaman lama masih memakai slug lama. Redirect ini menjaga URL yang
 *     sudah terindeks/terkirim tetap hidup (301).
 * ====================================================================== */
add_action( 'template_redirect', function () {
	if ( is_admin() ) {
		return;
	}
	$map  = array(
		'tentang'    => 'about',
		'kontak'     => 'contact',
		'disclaimer' => 'terms',
		'privasi'    => 'privacy',
	);
	$path = trim( (string) parse_url( isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH ), '/' );
	if ( ! isset( $map[ $path ] ) ) {
		return;
	}
	wp_safe_redirect( home_url( '/' . $map[ $path ] . '/' ), 301 );
	exit;
}, 1 );

/* =========================================================================
 * 5. robots.txt — Content-Signal + petunjuk agent
 * ====================================================================== */
add_filter( 'robots_txt', function ( $output, $public ) {
	if ( ! $public ) {
		return $output;
	}
	$extra = "\n" . "# Content-Signal (contentsignals.org): pencarian & kutipan boleh, pelatihan model AI tidak.\n"
		. "Content-Signal: search=yes, ai-input=yes, ai-train=no\n\n"
		. "# Titik masuk untuk agent:\n"
		. '#   llms.txt                  ' . home_url( '/llms.txt' ) . "\n"
		. '#   MCP server card (SEP-1649) ' . home_url( '/.well-known/mcp/server-card.json' ) . "\n"
		. '#   MCP endpoint (JSON-RPC)    ' . rest_url( 'kh/v1/mcp' ) . "\n";

	return rtrim( $output ) . "\n" . $extra;
}, 10, 2 );

/* =========================================================================
 * 6. Sitemap — lastmod di index (WordPress core hanya mengisi lastmod di file anak)
 * ====================================================================== */
add_filter( 'wp_sitemaps_index_entry', function ( $entry ) {
	if ( empty( $entry['lastmod'] ) ) {
		global $wpdb;
		$ts = $wpdb->get_var(
			"SELECT MAX(post_modified_gmt) FROM {$wpdb->posts}
			  WHERE post_status = 'publish'
			    AND post_type IN ('post','page','kendaraan')"
		);
		$entry['lastmod'] = mysql2date( 'c', $ts ? $ts : current_time( 'mysql', true ) );
	}
	return $entry;
} );
