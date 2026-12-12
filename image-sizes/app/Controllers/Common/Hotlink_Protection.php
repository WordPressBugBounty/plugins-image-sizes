<?php
namespace Codexpert\ThumbPress\Controllers\Common;

defined( 'ABSPATH' ) || exit;

use Codexpert\ThumbPress\Traits\Hook;

class Hotlink_Protection {

	use Hook;

	/**
	 * Image extensions the page rewrite sends to the proxy.
	 */
	const TYPES = array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp' );

	private $types = self::TYPES;

	public function __construct() {
		// Register rewrite rule for /thumbpress-image/ (Apache .htaccess + WordPress internal routing).
		$this->action( 'init', array( $this, 'register_rewrite' ) );

		// The proxy must only serve files while hotlink protection is enabled.
		// Registering handle_image_request unconditionally let any unauthenticated
		// visitor stream uploads through readfile() even with the feature off (#366).
		if ( ! get_option( 'thumbpress_hotlink_protection', 0 ) ) {
			return;
		}

		// Handle proxy URL at init priority 1 — before any WordPress routing decision.
		// Works on both Apache and Nginx by reading REQUEST_URI directly.
		$this->action( 'init', array( $this, 'handle_image_request' ), 1 );

		// URL rewriting via output buffer only works correctly on Apache.
		// Nginx handles image delivery differently — rewriting URLs breaks CDN and media converters.
		if ( $this->is_apache() ) {
			$this->action( 'template_redirect', array( $this, 'start_buffer' ), 0 );
		}
	}

	private function is_apache() {
		$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( $_SERVER['SERVER_SOFTWARE'] ) : '';
		return strpos( $software, 'apache' ) !== false || strpos( $software, 'litespeed' ) !== false;
	}

	/**
	 * Register WordPress rewrite rule for /thumbpress-image/ proxy URL.
	 * On Apache: written to .htaccess by flush_rewrite_rules().
	 * On Nginx: /thumbpress-image/ path doesn't exist as a file, so try_files falls through to index.php.
	 */
	public function register_rewrite() {
		add_rewrite_tag( '%thumbpress_image%', '(.+)' );
		add_rewrite_rule( '^thumbpress-image/(.+)$', 'index.php?thumbpress_image=$1', 'top' );
	}

	/**
	 * Handle proxied image requests — check referer and serve or block.
	 * Hooked at init priority 1: fires before any WordPress routing decision.
	 * Works on Apache and Nginx — reads REQUEST_URI directly, no stored rewrite rule needed.
	 */
	public function handle_image_request() {
		// Defense in depth: never serve through the proxy unless the feature is on.
		if ( ! get_option( 'thumbpress_hotlink_protection', 0 ) ) {
			return;
		}

		$image_path = '';

		// Check /thumbpress-image/path URL format (works on both Apache + Nginx).
		if ( ! empty( $_SERVER['REQUEST_URI'] ) ) {
			$uri    = strtok( wp_unslash( $_SERVER['REQUEST_URI'] ), '?' );
			$prefix = wp_parse_url( home_url( '/thumbpress-image/' ), PHP_URL_PATH );
			if ( 0 === strpos( $uri, $prefix ) ) {
				// Decode here — only REQUEST_URI is percent-encoded ($_GET is pre-decoded by PHP).
				// Lets non-ASCII filenames survive the removal of sanitize_text_field() below (#474).
				$image_path = rawurldecode( substr( $uri, strlen( $prefix ) ) );
			}
		}

		// Older ?thumbpress_image=path query-string form, still linked from some sites. Strings only:
		// ?thumbpress_image[]= is an array, and turning it into a path printed a warning with the file's location.
		if ( empty( $image_path ) && ! empty( $_GET['thumbpress_image'] ) && is_string( $_GET['thumbpress_image'] ) ) {
			$image_path = $_GET['thumbpress_image'];
		}

		if ( empty( $image_path ) ) {
			return;
		}

		// Strip null bytes only; no sanitize_text_field() — it deletes %XX and mangles non-ASCII
		// names. The realpath() boundary check below enforces containment (#366, #474).
		$image_path = str_replace( "\0", '', wp_unslash( $image_path ) );
		$upload_dir = wp_get_upload_dir();
		$file_path  = trailingslashit( $upload_dir['basedir'] ) . $image_path;

		// Security: ensure the resolved path is within uploads.
		$real_path = realpath( $file_path );
		$real_base = realpath( $upload_dir['basedir'] );
		// Anchor to a real directory boundary — a bare prefix match also accepts sibling
		// dirs whose name starts with the uploads dir name (e.g. uploads-backup) (#366).
		if ( ! $real_path || ! $real_base || strpos( $real_path, $real_base . DIRECTORY_SEPARATOR ) !== 0 ) {
			status_header( 404 );
			exit;
		}

		if ( ! file_exists( $real_path ) ) {
			status_header( 404 );
			exit;
		}

		// A folder the web server closes itself (WooCommerce downloads, form uploads, ThumbPress's
		// own check copies) stays closed: the Referer below is sent by the client, so it must never
		// be what opens such a folder through readfile().
		if ( $this->in_protected_folder( $real_path, $real_base ) ) {
			status_header( 404 );
			exit;
		}

		// Hotlink policy: only a same-site Referer may stream a file through the proxy.
		// A missing, empty, or unparseable Referer is treated as a hotlink attempt and
		// blocked — gating the check behind a non-empty Referer let any client defeat the
		// protection just by omitting the header (rel=noreferrer, a no-referrer policy, or
		// a direct request), so the feature gave little real protection (#367).
		$referer      = ! empty( $_SERVER['HTTP_REFERER'] ) ? wp_unslash( $_SERVER['HTTP_REFERER'] ) : '';
		$referer_host = '' !== $referer ? wp_parse_url( $referer, PHP_URL_HOST ) : '';
		$site_host    = wp_parse_url( home_url(), PHP_URL_HOST );

		$referer_host = $referer_host ? preg_replace( '/^www\./i', '', $referer_host ) : '';
		$site_host    = $site_host ? preg_replace( '/^www\./i', '', $site_host ) : '';

		if ( '' === $referer_host || '' === $site_host || strcasecmp( $referer_host, $site_host ) !== 0 ) {
			status_header( 403 );
			header( 'Content-Type: text/plain' );
			echo esc_html__( 'Hotlinking not allowed.', 'image-sizes' );
			exit;
		}

		// Serve the image. Restrict to known image types so the proxy can't be used to
		// exfiltrate .php/.sql/.log/backups that web-server rules would otherwise block
		// on the uploads directory — readfile() bypasses those rules (#366).
		$mime         = wp_check_filetype( $real_path );
		$content_type = ! empty( $mime['type'] ) ? $mime['type'] : '';

		if ( '' === $content_type || ! in_array( $content_type, thumbpress_supported_image_mimes(), true ) ) {
			status_header( 404 );
			exit;
		}

		header( 'Content-Type: ' . $content_type );
		header( 'Content-Length: ' . filesize( $real_path ) );
		header( 'Cache-Control: public, max-age=31536000' );
		readfile( $real_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams the image; WP_Filesystem would buffer the whole file in memory.
		exit;
	}

	/**
	 * Whether a folder between the uploads root and the file carries its own deny rule.
	 *
	 * Reads `.htaccess` / `web.config` in every folder below the root, never the root itself:
	 * ThumbPress writes the hotlink rules there.
	 *
	 * @param string $real_path Resolved path of the file.
	 * @param string $real_base Resolved uploads root.
	 * @return bool
	 */
	private function in_protected_folder( $real_path, $real_base ) {
		$dir = dirname( $real_path );

		while ( $dir !== $real_base && dirname( $dir ) !== $dir ) {
			foreach ( array( '.htaccess', 'web.config' ) as $rules ) {
				$file = $dir . DIRECTORY_SEPARATOR . $rules;

				if ( ! is_readable( $file ) ) {
					continue;
				}

				// Rules limited to some files (`<Files *.php>`) close only those files, not the folder.
				$content = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file; WP_Filesystem can need credentials on the front end.
				$content = (string) preg_replace( '~<Files(?:Match)?\b.*?</Files(?:Match)?>~is', '', $content );

				if ( preg_match( '/deny\s+from\s+all|require\s+all\s+denied|<deny\b/i', $content ) ) {
					return true;
				}
			}

			$dir = dirname( $dir );
		}

		return false;
	}

	/**
	 * Start output buffering to rewrite image URLs.
	 * Only runs on the frontend — admin pages never need URL rewriting.
	 */
	public function start_buffer() {
		if ( is_admin() ) {
			return;
		}

		$this->types = $this->unblocked_types();
		if ( ! $this->types ) {
			return;
		}

		ob_start( array( $this, 'rewrite_image_urls' ) );
	}

	/**
	 * Image types this site's uploads .htaccess rules do not block, so they still need the proxy.
	 */
	private function unblocked_types() {
		$upload_dir = wp_get_upload_dir();
		$htaccess   = trailingslashit( $upload_dir['basedir'] ) . '.htaccess';
		$content    = is_readable( $htaccess ) ? (string) file_get_contents( $htaccess ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file; WP_Filesystem can need credentials on the front end.

		if ( ! preg_match( '/# BEGIN ThumbPress Hotlink Protection(.*?)# END ThumbPress Hotlink Protection/s', $content, $block )
			|| ! preg_match( '/RewriteRule \\\\\.\(([a-z|]+)\)\$/i', $block[1], $rule ) ) {
			return self::TYPES;
		}

		return array_values( array_diff( self::TYPES, explode( '|', strtolower( $rule[1] ) ) ) );
	}

	/**
	 * Rewrite upload image URLs to go through the proxy endpoint.
	 * Apache only — never runs on Nginx.
	 */
	public function rewrite_image_urls( $html ) {
		if ( empty( $html ) ) {
			return $html;
		}

		$upload_dir = wp_get_upload_dir();
		$upload_url = $upload_dir['baseurl'];
		$proxy_base = home_url( '/thumbpress-image/' );

		// Also handle alternate http/https scheme variant to catch mixed-scheme HTML.
		$upload_url_alt = preg_replace( '/^https?/', 'http' === wp_parse_url( $upload_url, PHP_URL_SCHEME ) ? 'https' : 'http', $upload_url );

		$bases   = array_unique( array( $upload_url, $upload_url_alt ) );
		$pattern = '~(?:' . implode( '|', array_map( 'preg_quote', $bases, array_fill( 0, count( $bases ), '~' ) ) ) . ')/([^\s"\'<>()]*?\.(?:' . implode( '|', $this->types ) . '))(?![\w.%-])~i';

		return preg_replace_callback(
			$pattern,
			function ( $matches ) use ( $proxy_base ) {
				return $proxy_base . $matches[1];
			},
			$html
		);
	}
}
