<?php
/**
 * NiroHelp cross-promotion: the "NiroHelp NEW" button in the admin header.
 *
 * Decides whether the button shows, picks the message for the site (a docs or helpdesk plugin
 * NiroHelp migrates from, a WooCommerce store, or neither), and installs/activates NiroHelp from
 * WordPress.org in two steps so the button can say "Installing…" and then "Activating…".
 */

namespace Codexpert\ThumbPress\API;

defined( 'ABSPATH' ) || exit;

use WP_Error;

class NiroHelp {

	/**
	 * NiroHelp's WordPress.org slug.
	 */
	const SLUG = 'nirohelp';

	/**
	 * NiroHelp's main plugin file, relative to the plugins directory.
	 */
	const PLUGIN_FILE = 'nirohelp/nirohelp.php';

	/**
	 * User meta set when an admin clicks "Hide this button".
	 */
	const HIDDEN_META = 'thumbpress_nirohelp_button_hidden';

	/**
	 * Where NiroHelp stands on this site.
	 *
	 * @return string 'active', 'installed' (on disk, inactive) or 'not_installed'.
	 */
	public static function status() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( defined( 'NIROHELP_VERSION' ) || is_plugin_active( self::PLUGIN_FILE ) ) {
			$status = 'active';
		} elseif ( file_exists( WP_PLUGIN_DIR . '/' . self::PLUGIN_FILE ) ) {
			$status = 'installed';
		} else {
			$status = 'not_installed';
		}

		/**
		 * NiroHelp's detected status: 'active', 'installed' or 'not_installed'.
		 *
		 * @param string $status
		 */
		return (string) apply_filters( 'thumbpress_nirohelp_status', $status );
	}

	/**
	 * The first active docs or helpdesk plugin NiroHelp can migrate from.
	 *
	 * Mirrors the detection in NiroHelp's own migration screen, so the button names the plugin the
	 * site actually runs.
	 *
	 * @return array|null { name, kind ('docs'|'tickets'), slug }, or null when none is active.
	 */
	public static function migration_source() {
		$sources = array(
			array( 'BetterDocs', 'docs', 'betterdocs', defined( 'BETTERDOCS_PLUGIN_FILE' ) ),
			array( 'weDocs', 'docs', 'wedocs', defined( 'WEDOCS_VERSION' ) ),
			array( 'Echo Knowledge Base', 'docs', 'echo-knowledge-base', defined( 'EPKB_PLUGIN_NAME' ) ),
			array( 'BasePress', 'docs', 'basepress', defined( 'BASEPRESS_VER' ) ),
			array( 'Awesome Support', 'tickets', 'awesome-support', defined( 'WPAS_VERSION' ) ),
			array( 'SupportCandy', 'tickets', 'supportcandy', defined( 'WPSC_VERSION' ) ),
			array( 'JS Help Desk', 'tickets', 'js-help-desk', class_exists( 'jssupportticket' ) ),
		);

		$found = null;
		foreach ( $sources as $source ) {
			if ( $source[3] ) {
				$found = array(
					'name' => $source[0],
					'kind' => $source[1],
					'slug' => $source[2],
				);
				break;
			}
		}

		/**
		 * The docs or helpdesk plugin the NiroHelp message names, or null for none.
		 *
		 * @param array|null $found { name, kind, slug }
		 */
		$found = apply_filters( 'thumbpress_nirohelp_migration_source', $found );

		return is_array( $found ) && ! empty( $found['name'] ) && ! empty( $found['slug'] ) ? $found : null;
	}

	/**
	 * Whether NiroHelp is worth offering to the current user at all: not while it is active, and
	 * not to a user who could not install (or, when it is on disk, activate) it.
	 *
	 * @return bool
	 */
	public static function can_offer() {
		$status = self::status();

		return 'active' !== $status
			&& current_user_can( 'installed' === $status ? 'activate_plugins' : 'install_plugins' );
	}

	/**
	 * Whether the current user should see the header button.
	 *
	 * @return bool
	 */
	public static function show_button() {
		$show = ! apply_filters( 'thumbpress_is_pro_active', defined( 'THUMBPRESS_PRO_VERSION' ) )
			&& self::can_offer()
			&& ! get_user_meta( get_current_user_id(), self::HIDDEN_META, true );

		/**
		 * Whether the NiroHelp button shows in the ThumbPress admin header.
		 *
		 * @param bool   $show
		 * @param string $status NiroHelp status: 'active', 'installed' or 'not_installed'.
		 */
		return (bool) apply_filters( 'thumbpress_show_nirohelp_button', $show, self::status() );
	}

	/**
	 * A nirohelp.com link tagged so the visit is attributed to this placement.
	 *
	 * @param string $path Path on nirohelp.com, with leading and trailing slash.
	 * @return string
	 */
	public static function url( $path = '/' ) {
		return add_query_arg(
			array(
				'utm_source'   => 'thumbpress',
				'utm_medium'   => 'dashboard-header',
				'utm_campaign' => 'cross-promo',
			),
			'https://nirohelp.com' . $path
		);
	}

	/**
	 * What the SPA needs to draw the button, as THUMBPRESS.nirohelp.
	 *
	 * @return array { show } alone when hidden; otherwise also status, heading, message,
	 *               learn_more_url, wporg_url, logo_url.
	 */
	public static function promo_data() {
		if ( ! self::show_button() ) {
			return array( 'show' => false );
		}

		$source = self::migration_source();

		if ( $source ) {
			$heading = sprintf(
				/* translators: %s: name of the docs or helpdesk plugin in use, e.g. BetterDocs. */
				__( 'Using %s?', 'image-sizes' ),
				$source['name']
			);
			$message    = 'tickets' === $source['kind']
				? __( 'Move your tickets to NiroHelp in one click. Free, from the ThumbPress team.', 'image-sizes' )
				: __( 'Move your docs to NiroHelp in one click. Free, from the ThumbPress team.', 'image-sizes' );
			$learn_more = self::url( '/migrate/' . $source['slug'] . '/' );
		} elseif ( 'store' === Setup::detect_site_type() ) {
			$heading    = __( 'Busy answering store questions?', 'image-sizes' );
			$message    = __( 'Let NiroHelp answer common questions from your docs, so you can focus on running your store.', 'image-sizes' );
			$learn_more = self::url();
		} else {
			$heading    = __( 'Customer questions piling up? Let your docs answer them first', 'image-sizes' );
			$message    = __( 'Free help desk for WordPress: knowledge base, tickets, and AI that answers from your own docs.', 'image-sizes' );
			$learn_more = self::url();
		}

		return array(
			'show'           => true,
			'status'         => self::status(),
			'heading'        => $heading,
			'message'        => $message,
			'learn_more_url' => $learn_more,
			'wporg_url'      => 'https://wordpress.org/plugins/' . self::SLUG . '/',
			'logo_url'       => THUMBPRESS_ASSETS_URL . 'admin/img/nirohelp-logo.webp',
		);
	}

	/**
	 * Download NiroHelp from WordPress.org without activating it.
	 *
	 * @return string|WP_Error 'installed', or the status it already had; WP_Error on failure.
	 */
	public static function download_plugin() {
		$status = self::status();

		if ( 'not_installed' !== $status ) {
			return $status;
		}

		if ( ! function_exists( 'plugins_api' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		}
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		if ( ! function_exists( 'request_filesystem_credentials' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$api = plugins_api(
			'plugin_information',
			array(
				'slug'   => self::SLUG,
				'fields' => array( 'sections' => false ),
			)
		);

		if ( is_wp_error( $api ) ) {
			return $api;
		}

		$upgrader = new \Plugin_Upgrader( new \WP_Ajax_Upgrader_Skin() );
		$result   = $upgrader->install( $api->download_link );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// The upgrader can fail without a WP_Error, e.g. when it cannot write to disk.
		if ( ! file_exists( WP_PLUGIN_DIR . '/' . self::PLUGIN_FILE ) ) {
			return new WP_Error( 'thumbpress_nirohelp_install_failed', __( 'NiroHelp could not be installed. Please install it from Plugins → Add New.', 'image-sizes' ) );
		}

		wp_clean_plugins_cache();

		return 'installed';
	}

	/**
	 * Activate an installed NiroHelp.
	 *
	 * @return string|WP_Error 'activated' or 'already_active'; WP_Error when it is not on disk or fails.
	 */
	public static function activate_plugin() {
		$status = self::status();

		if ( 'active' === $status ) {
			return 'already_active';
		}

		if ( 'not_installed' === $status ) {
			return new WP_Error( 'thumbpress_nirohelp_not_installed', __( 'NiroHelp is not installed yet.', 'image-sizes' ) );
		}

		if ( ! function_exists( 'activate_plugin' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		// A plugin that redirects on activation would replace this REST response; most skip their
		// redirect during AJAX requests.
		add_filter( 'wp_doing_ajax', '__return_true' );
		$activated = activate_plugin( self::PLUGIN_FILE );
		remove_filter( 'wp_doing_ajax', '__return_true' );

		if ( is_wp_error( $activated ) ) {
			return $activated;
		}

		return 'activated';
	}

	/**
	 * POST /nirohelp/download
	 *
	 * @return \WP_REST_Response|WP_Error
	 */
	public function download() {
		if ( 'not_installed' === self::status() && ! current_user_can( 'install_plugins' ) ) {
			return new WP_Error( 'thumbpress_nirohelp_cap', __( 'You do not have permission to install plugins.', 'image-sizes' ), array( 'status' => 403 ) );
		}

		$result = self::download_plugin();

		if ( is_wp_error( $result ) ) {
			return new WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => 500 ) );
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'status'  => $result,
			)
		);
	}

	/**
	 * POST /nirohelp/activate
	 *
	 * @return \WP_REST_Response|WP_Error
	 */
	public function activate() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return new WP_Error( 'thumbpress_nirohelp_cap', __( 'You do not have permission to activate plugins.', 'image-sizes' ), array( 'status' => 403 ) );
		}

		$result = self::activate_plugin();

		if ( is_wp_error( $result ) ) {
			$code = 'thumbpress_nirohelp_not_installed' === $result->get_error_code() ? 409 : 500;
			return new WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => $code ) );
		}

		return rest_ensure_response(
			array(
				'success'      => true,
				'status'       => $result,
				'message'      => __( 'NiroHelp is installed and active.', 'image-sizes' ),
				'redirect_url' => admin_url( 'admin.php?page=nirohelp' ),
			)
		);
	}

	/**
	 * POST /nirohelp/hide-button: hide the header button for the current user.
	 *
	 * @return \WP_REST_Response
	 */
	public function hide_button() {
		update_user_meta( get_current_user_id(), self::HIDDEN_META, time() );

		return rest_ensure_response( array( 'success' => true ) );
	}
}
