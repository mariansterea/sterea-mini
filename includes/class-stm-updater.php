<?php
/**
 * Update-uri din GitHub Releases (repo public), fără server propriu.
 *
 * WordPress citește antetul "Update URI: https://github.com/<owner>/<repo>" și
 * cheamă filtrul update_plugins_github.com; noi răspundem cu ultimul release.
 *
 * @package Sterea_Mini
 */

defined( 'ABSPATH' ) || exit;

class STM_Updater {

	const REPO      = 'mariansterea/sterea-mini';
	const TRANSIENT = 'stm_github_release';
	const LAST      = 'stm_github_last'; // ultimul răspuns bun

	/** @var string De ce nu a mers ultima verificare. */
	private static $error = '';

	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 3 );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 10, 3 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'fix_folder' ), 10, 4 );
		add_filter( 'plugin_action_links_' . plugin_basename( STM_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'admin_init', array( __CLASS__, 'force_check' ) );
	}

	/**
	 * Ultimul release din GitHub (cache 6 ore). Dacă GitHub nu răspunde, rămâne ultimul rezultat bun
	 * și se încearcă din nou după 15 minute, nu după 6 ore.
	 */
	public static function release( $force = false ) {
		$cached = get_site_transient( self::TRANSIENT );
		if ( ! $force && is_array( $cached ) ) {
			return $cached;
		}
		self::$error = '';
		$data        = self::from_api();
		if ( ! $data ) {
			// API-ul are o limită de 60 de cereri pe oră pentru o adresă IP, împărțită de toate site-urile
			// de pe același hosting. Pagina de release-uri nu o are.
			$data = self::from_web();
		}
		if ( $data ) {
			self::$error = '';
			update_site_option( self::LAST, $data );
			set_site_transient( self::TRANSIENT, $data, 6 * HOUR_IN_SECONDS );
			return $data;
		}
		$last = get_site_option( self::LAST, array() );
		$last = is_array( $last ) ? $last : array();
		set_site_transient( self::TRANSIENT, $last, 15 * MINUTE_IN_SECONDS );
		return $last;
	}

	private static function request( $url, $args = array() ) {
		return wp_remote_request(
			$url,
			$args + array(
				'method'     => 'GET',
				'timeout'    => 10,
				'user-agent' => 'sterea-mini/' . STM_VERSION,
			)
		);
	}

	private static function from_api() {
		$res = self::request( 'https://api.github.com/repos/' . self::REPO . '/releases/latest', array( 'headers' => array( 'Accept' => 'application/vnd.github+json' ) ) );
		if ( is_wp_error( $res ) ) {
			self::$error = $res->get_error_message();
			return array();
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $json ) || empty( $json['tag_name'] ) ) {
			self::$error = 'GitHub a răspuns cu codul ' . $code . ( in_array( $code, array( 403, 429 ), true ) ? ' (prea multe cereri de pe serverul de hosting)' : '' );
			return array();
		}
		$package = $json['zipball_url'];
		foreach ( (array) ( isset( $json['assets'] ) ? $json['assets'] : array() ) as $a ) {
			if ( ! empty( $a['browser_download_url'] ) && preg_match( '/\.zip$/i', $a['name'] ) ) {
				$package = $a['browser_download_url'];
				break;
			}
		}
		return array(
			'version' => ltrim( (string) $json['tag_name'], 'vV' ),
			'package' => $package,
			'url'     => $json['html_url'],
			'notes'   => isset( $json['body'] ) ? (string) $json['body'] : '',
			'date'    => isset( $json['published_at'] ) ? substr( $json['published_at'], 0, 10 ) : '',
		);
	}

	/**
	 * Fără API: github.com/…/releases/latest redirecționează spre …/releases/tag/vX.Y.Z.
	 */
	private static function from_web() {
		$base = 'https://github.com/' . self::REPO . '/releases/';
		$res  = self::request( $base . 'latest', array( 'method' => 'HEAD', 'redirection' => 0 ) );
		$to   = is_wp_error( $res ) ? '' : (string) wp_remote_retrieve_header( $res, 'location' );
		if ( ! preg_match( '#^https://github\.com/' . preg_quote( self::REPO, '#' ) . '/releases/tag/([vV]?(\d+(?:\.\d+){1,3}))$#', $to, $m ) ) {
			return array();
		}
		$package = 'https://github.com/' . self::REPO . '/archive/refs/tags/' . $m[1] . '.zip';
		foreach ( array( 'sterea-mini-' . $m[2] . '.zip', 'sterea-mini.zip' ) as $file ) {
			$head = self::request( $base . 'download/' . $m[1] . '/' . $file, array( 'method' => 'HEAD', 'redirection' => 0 ) );
			if ( ! is_wp_error( $head ) && in_array( (int) wp_remote_retrieve_response_code( $head ), array( 200, 302 ), true ) ) {
				$package = $base . 'download/' . $m[1] . '/' . $file;
				break;
			}
		}
		return array(
			'version' => $m[2],
			'package' => $package,
			'url'     => $to,
			'notes'   => 'Noutățile sunt pe pagina versiunii: ' . $to,
			'date'    => '',
		);
	}

	/**
	 * Răspuns pentru verificarea de update-uri a WordPress.
	 */
	public static function check( $update, $plugin_data, $plugin_file ) {
		if ( plugin_basename( STM_FILE ) !== $plugin_file ) {
			return $update;
		}
		$r = self::release();
		if ( empty( $r['version'] ) || ! version_compare( $r['version'], STM_VERSION, '>' ) ) {
			return $update;
		}
		return array(
			'id'           => 'github.com/' . self::REPO,
			'slug'         => 'sterea-mini',
			'plugin'       => $plugin_file,
			'version'      => $r['version'],
			'url'          => $r['url'],
			'package'      => $r['package'],
			'icons'        => array(),
			'banners'      => array(),
			'banners_rtl'  => array(),
			'tested'       => '',
			'requires_php' => '7.4',
			'compatibility' => new stdClass(),
		);
	}

	/**
	 * Fereastra „View version details” din lista de plugin-uri.
	 */
	public static function info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || 'sterea-mini' !== $args->slug ) {
			return $result;
		}
		$r = self::release();
		if ( empty( $r['version'] ) ) {
			return $result;
		}
		$info                = new stdClass();
		$info->name          = 'Sterea Mini-Ședințe';
		$info->slug          = 'sterea-mini';
		$info->version       = $r['version'];
		$info->author        = 'Daniela & Marian Sterea';
		$info->homepage      = 'https://github.com/' . self::REPO;
		$info->download_link = $r['package'];
		$info->last_updated  = $r['date'];
		$info->requires      = '6.0';
		$info->requires_php  = '7.4';
		$info->sections      = array(
			'description' => 'Rezervări pentru mini-ședințe foto, pe evenimente cu date fixe.',
			'changelog'   => '<pre style="white-space:pre-wrap">' . esc_html( $r['notes'] ) . '</pre>',
		);
		return $info;
	}

	/**
	 * Arhiva de pe GitHub poate avea folderul "mariansterea-sterea-mini-abc123"; îl redenumim în "sterea-mini".
	 */
	public static function fix_folder( $source, $remote_source, $upgrader, $hook_extra ) {
		if ( empty( $hook_extra['plugin'] ) || plugin_basename( STM_FILE ) !== $hook_extra['plugin'] ) {
			return $source;
		}
		$want = trailingslashit( $remote_source ) . 'sterea-mini/';
		if ( untrailingslashit( $source ) === untrailingslashit( $want ) ) {
			return $source;
		}
		global $wp_filesystem;
		if ( $wp_filesystem && $wp_filesystem->move( $source, $want, true ) ) {
			return $want;
		}
		return $source;
	}

	public static function action_links( $links ) {
		$url     = wp_nonce_url( add_query_arg( 'stm_check_update', '1', admin_url( 'plugins.php' ) ), 'stm_check_update' );
		$links[] = '<a href="' . esc_url( $url ) . '">Verifică update</a>';
		return $links;
	}

	public static function force_check() {
		if ( empty( $_GET['stm_check_update'] ) || ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		check_admin_referer( 'stm_check_update' );
		delete_site_transient( self::TRANSIENT );
		$r = self::release( true );
		delete_site_transient( 'update_plugins' );
		if ( self::$error ) {
			$msg = 'Sterea Mini-Ședințe: nu am putut verifica versiunea nouă. ' . self::$error . '. Încearcă din nou mai târziu sau încarcă arhiva .zip din Module → Adaugă modul.';
		} elseif ( ! empty( $r['version'] ) && version_compare( $r['version'], STM_VERSION, '>' ) ) {
			$msg = 'Sterea Mini-Ședințe: versiunea ' . $r['version'] . ' este disponibilă.';
		} else {
			$msg = 'Sterea Mini-Ședințe: ai deja ultima versiune publicată (' . STM_VERSION . ').';
		}
		set_transient( 'stm_notice_' . get_current_user_id(), $msg, 60 );
		wp_safe_redirect( admin_url( 'plugins.php' ) );
		exit;
	}
}
