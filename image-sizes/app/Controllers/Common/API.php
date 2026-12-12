<?php
namespace Codexpert\ThumbPress\Controllers\Common;

defined( 'ABSPATH' ) || exit;

use WP_REST_Server;
use Codexpert\ThumbPress\Bootstrap\Activator;
use Codexpert\ThumbPress\API\Regenerate;
use Codexpert\ThumbPress\API\Thumbnails;
use Codexpert\ThumbPress\API\Convert_Webp;
use Codexpert\ThumbPress\API\Convert_Avif;
use Codexpert\ThumbPress\API\Settings;
use Codexpert\ThumbPress\API\Dashboard;
use Codexpert\ThumbPress\API\NiroHelp;
use Codexpert\ThumbPress\API\Review;
use Codexpert\ThumbPress\API\Scan;
use Codexpert\ThumbPress\API\Setup;
use Codexpert\ThumbPress\API\Compression_Check;
use Codexpert\ThumbPress\Controllers\Common\Thumbnails as Thumbnails_Controller;
use Codexpert\ThumbPress\Controllers\Common\Convert_Webp as Convert_Webp_Controller;
use Codexpert\ThumbPress\Helpers\Utility;
use Codexpert\ThumbPress\ThumbPress;
use Codexpert\ThumbPress\Traits\Hook;
use Codexpert\ThumbPress\Traits\Auth;
use Codexpert\ThumbPress\Traits\Rest;

class API {

	use Hook;
	use Auth;
	use Rest;

	/**
	 * Constructor to add all hooks.
	 */
	public function __construct() {
		$this->action( 'rest_api_init', array( $this, 'register_endpoints' ) );
		$this->filter( 'rest_pre_dispatch', array( $this, 'send_nocache_headers' ), 10, 3 );
	}

	/**
	 * Forbid caching of action and progress responses.
	 *
	 * @param mixed             $result
	 * @param \WP_REST_Server   $server
	 * @param \WP_REST_Request  $request
	 * @return mixed
	 */
	public function send_nocache_headers( $result, $server, $request ) {
		if ( headers_sent() || ! is_object( $request ) ) {
			return $result;
		}

		$route = (string) $request->get_route();
		$ours  = 0 === strpos( $route, '/thumbpress/v1/' ) || 0 === strpos( $route, '/thumbpress-pro/v1/' );

		if ( ! $ours ) {
			return $result;
		}

		// Our handlers answer with wp_send_json(), which dies inside dispatch, so the headers must go out before it runs.
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Pragma: no-cache' );
		header( 'Expires: Wed, 11 Jan 1984 05:00:00 GMT' );

		return $result;
	}

	public function register_endpoints() {

		/**
		 * Thumbnails API - Get all registered image sizes
		 */
		register_rest_route(
			$this->namespace,
			'/thumbnails',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( new Thumbnails(), 'get_all_sizes' ),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/thumbnails/disabled',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( new Thumbnails(), 'get_disabled_sizes' ),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/thumbnails/disabled',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Thumbnails(), 'save_disabled_sizes' ),
				'args'                => array(
					'sizes' => array(
						'description' => __( 'Array of disabled size names', 'image-sizes' ),
						'required'    => true,
						'type'        => 'array',
					),
				),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		/**
		 * Regenerate Thumbnails APIs
		 */
		register_rest_route(
			$this->namespace,
			'/regenerate/now',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Regenerate(), 'regen_now' ),
				'args'                => array(
					'offset'          => array(
						'description' => __( 'Offset for pagination', 'image-sizes' ),
						'type'        => 'integer',
						'default'     => 0,
					),
					'limit'           => array(
						'description' => __( 'Number of images to process', 'image-sizes' ),
						'type'        => 'integer',
						'default'     => 40,
					),
					'thumbs_deleteds' => array(
						'description' => __( 'Previously deleted thumbnails count', 'image-sizes' ),
						'type'        => 'integer',
						'default'     => 0,
					),
					'thumbs_createds' => array(
						'description' => __( 'Previously created thumbnails count', 'image-sizes' ),
						'type'        => 'integer',
						'default'     => 0,
					),
				),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/regenerate/background',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Regenerate(), 'regen_background' ),
				'args'                => array(
					'limit' => array(
						'description' => __( 'Batch size for background processing', 'image-sizes' ),
						'type'        => 'integer',
						'default'     => 500,
					),
				),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/regenerate/progress',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( new Regenerate(), 'get_progress' ),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/regenerate/single',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Regenerate(), 'regen_single' ),
				'args'                => array(
					'image_id' => array(
						'description' => __( 'Attachment ID to regenerate', 'image-sizes' ),
						'required'    => true,
						'type'        => 'integer',
					),
				),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/regenerate/cancel',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => function () {
					update_option( 'thumbpress_regenerate_cancelled', true );
					delete_option( Thumbnails_Controller::RUN_OPTION );
					as_unschedule_all_actions( 'thumbpress_regenerate_all_image' );
					delete_option( Thumbnails_Controller::OFFSET_OPTION );
					delete_option( Thumbnails_Controller::LAST_ID_OPTION );
					delete_option( 'thumbpress_regenerate_progress' );
					delete_option( 'thumbpress_regenerate_total_processed' );
					delete_option( 'thumbpress_regenerate_total_deleted' );
					delete_option( 'thumbpress_regenerate_total_created' );
					delete_option( 'thumbpress_regenerate_total_image' );
					delete_option( Thumbnails_Controller::INFLIGHT_OPTION );
					delete_option( Thumbnails_Controller::FAILED_IDS_OPTION );
					return rest_ensure_response( array( 'success' => true ) );
				},
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/convert/cancel',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => function () {
					update_option( 'thumbpress_webp_cancelled', true );
					delete_option( Convert_Webp_Controller::RUN_OPTION );
					as_unschedule_all_actions( 'thumbpress_convert_all_image' );
					delete_option( Convert_Webp_Controller::LAST_ID_OPTION );
					delete_option( Convert_Webp_Controller::FORMATS_OPTION );
					delete_option( Convert_Webp_Controller::INFLIGHT_OPTION );
					delete_option( 'thumbpress_convert_progress' );
					delete_option( 'thumbpress_convert_total_processed' );
					delete_option( 'thumbpress_convert_total_processd' );
					delete_option( 'thumbpress_convert_total_converted' );
					delete_option( 'thumbpress_convert_space_saved' );
					delete_option( 'thumbpress_now_convert_total_image' );
					delete_option( 'thumbpress_now_convert_background_total_images' );
					Utility::replace_attachment_urls_batch( (array) get_option( Convert_Webp_Controller::PENDING_REWRITES_OPTION, array() ) );
					delete_option( Convert_Webp_Controller::PENDING_REWRITES_OPTION );
					return rest_ensure_response( array( 'success' => true ) );
				},
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		/**
		 * Convert Images APIs
		 */
		register_rest_route(
			$this->namespace,
			'/convert/now',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Convert_Webp(), 'convert_now' ),
				'args'                => array(
					'last_id'   => array(
						'description' => __( 'Last processed attachment ID (pagination cursor)', 'image-sizes' ),
						'type'        => 'integer',
						'default'     => 0,
					),
					'limit'     => array(
						'description' => __( 'Number of images to process', 'image-sizes' ),
						'type'        => 'integer',
						'default'     => 10,
					),
					'processed' => array(
						'description' => __( 'Cumulative processed count', 'image-sizes' ),
						'type'        => 'integer',
						'default'     => 0,
					),
					'converted' => array(
						'description' => __( 'Cumulative converted count', 'image-sizes' ),
						'type'        => 'integer',
						'default'     => 0,
					),
				),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/convert/background',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Convert_Webp(), 'convert_background' ),
				'args'                => array(
					'limit' => array(
						'description' => __( 'Batch size for background processing', 'image-sizes' ),
						'type'        => 'integer',
						'default'     => 10,
					),
				),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/convert/progress',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( new Convert_Webp(), 'get_progress' ),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/convert/single',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Convert_Webp(), 'convert_single' ),
				'args'                => array(
					'image_id' => array(
						'description' => __( 'Attachment ID to convert', 'image-sizes' ),
						'required'    => true,
						'type'        => 'integer',
					),
				),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		/**
		 * Convert to AVIF APIs
		 */
		register_rest_route(
			$this->namespace,
			'/convert-avif/single',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Convert_Avif(), 'convert_single' ),
				'args'                => array(
					'image_id' => array(
						'description' => __( 'Attachment ID to convert', 'image-sizes' ),
						'required'    => true,
						'type'        => 'integer',
					),
				),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		/**
		 * Library scan APIs — started only by an explicit request.
		 */
		register_rest_route(
			$this->namespace,
			'/scan/start',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Scan(), 'start' ),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/scan/progress',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( new Scan(), 'progress' ),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/scan/cancel',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Scan(), 'cancel' ),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		/**
		 * Site Image Checkup state
		 */
		register_rest_route(
			$this->namespace,
			'/setup/state',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( new Setup(), 'get_state' ),
					'permission_callback' => array( $this, 'is_admin' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( new Setup(), 'save_state' ),
					'args'                => array(
						'site_type'          => array( 'type' => 'string' ),
						'mode'               => array( 'type' => 'string' ),
						'started'            => array( 'type' => 'boolean' ),
						'completed'          => array( 'type' => 'boolean' ),
						'skipped'            => array( 'type' => 'boolean' ),
						'invite_dismissed'   => array( 'type' => 'boolean' ),
						'grade_before'       => array( 'type' => 'string' ),
						'score_before'       => array( 'type' => 'integer' ),
						'free_fixes_applied' => array( 'type' => 'array' ),
					),
					'permission_callback' => array( $this, 'is_admin' ),
				),
			)
		);

		/**
		 * Compression check APIs — compress throwaway copies to estimate savings; the library is never written.
		 */
		register_rest_route(
			$this->namespace,
			'/compression-check/start',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Compression_Check(), 'start' ),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/compression-check/step',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Compression_Check(), 'step' ),
				'permission_callback' => array( $this, 'is_admin' ),
				'args'                => array(
					'token' => array(
						'required' => true,
						'type'     => 'string',
					),
					'index' => array(
						'required' => true,
						'type'     => 'integer',
						'minimum'  => 0,
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/compression-check/preview',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( new Compression_Check(), 'preview' ),
				'permission_callback' => array( $this, 'is_admin' ),
				'args'                => array(
					'file' => array(
						'required' => true,
						'type'     => 'string',
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/compression-check/discard',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Compression_Check(), 'discard' ),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		/**
		 * Settings APIs
		 */
		register_rest_route(
			$this->namespace,
			'/settings',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( new Settings(), 'get' ),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/settings',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Settings(), 'save' ),
				'args'                => array(
					'right_click_disable' => array(
						'type' => 'boolean',
					),
					'lazy_load'           => array(
						'type' => 'boolean',
					),
					'hotlink_protection'  => array(
						'type' => 'boolean',
					),
					'max_size'            => array(
						'type' => 'string',
					),
					'max_size_unit'       => array(
						'type' => 'string',
					),
					'max_width'           => array(
						'type' => 'string',
					),
					'max_height'          => array(
						'type' => 'string',
					),
					'image_editor'        => array(
						'type' => 'boolean',
					),
					'replace_images'      => array(
						'type' => 'boolean',
					),
				),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		/**
		 * Generic Option API
		 */
		register_rest_route(
			$this->namespace,
			'/option',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => function ( $request ) {
					$key = sanitize_text_field( $request->get_param( 'key' ) );
					if ( ! $key ) {
						return rest_ensure_response( array( 'value' => null ) );
					}
					$allowed_keys = apply_filters( 'thumbpress_allowed_option_keys', [
						'thumbpress_fresh_install_notice_dismissed',
						'thumbpress_regen_view_state',
						'thumbpress_webp_view_state',
						'thumbpress_avif_view_state',
						'thumbpress_compress_view_state',
					] );
					if ( ! in_array( $key, $allowed_keys, true ) ) {
						return rest_ensure_response( array( 'value' => null ) );
					}
					return rest_ensure_response( array( 'value' => get_option( $key, null ) ) );
				},
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/option',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => function ( $request ) {
					$key   = sanitize_text_field( $request->get_param( 'key' ) );
					$value = $request->get_param( 'value' );
					if ( ! $key ) {
						return rest_ensure_response( array( 'success' => false ) );
					}
					$allowed_keys = apply_filters( 'thumbpress_allowed_option_keys', [
						'thumbpress_fresh_install_notice_dismissed',
						'thumbpress_regen_view_state',
						'thumbpress_webp_view_state',
						'thumbpress_avif_view_state',
						'thumbpress_compress_view_state',
					] );
					if ( ! in_array( $key, $allowed_keys, true ) ) {
						return rest_ensure_response( array( 'success' => false ) );
					}
					update_option( $key, $value );
					return rest_ensure_response( array( 'success' => true ) );
				},
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		/**
		 * Dismiss the "What's new" popup. The server stamps the announced version itself, so the
		 * browser cannot store anything else.
		 */
		register_rest_route(
			$this->namespace,
			'/whats-new/dismiss',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => function () {
					Activator::dismiss_whats_new();
					return rest_ensure_response( array( 'success' => true ) );
				},
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		/**
		 * Review prompt: a show or an answer ("shown" / "never" / "reviewed"), and feedback for our CRM.
		 */
		register_rest_route(
			$this->namespace,
			'/review/state',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Review(), 'save_state' ),
				'args'                => array(
					'action' => array( 'type' => 'string' ),
				),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/review/feedback',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( new Review(), 'send_feedback' ),
				'args'                => array(
					'message' => array( 'type' => 'string' ),
					'email'   => array( 'type' => 'string' ),
					'feature' => array( 'type' => 'string' ),
				),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		/**
		 * NiroHelp header button: download, then activate (two calls, so the button can show each
		 * step), and hide the button.
		 */
		$nirohelp = new NiroHelp();
		foreach ( array(
			'download'    => 'download',
			'activate'    => 'activate',
			'hide-button' => 'hide_button',
		) as $route => $method ) {
			register_rest_route(
				$this->namespace,
				'/nirohelp/' . $route,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $nirohelp, $method ),
					'permission_callback' => array( $this, 'is_admin' ),
				)
			);
		}

		/**
		 * Dashboard Stats API
		 */
		register_rest_route(
			$this->namespace,
			'/dashboard/stats/counts',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( new Dashboard(), 'get_counts_stats' ),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/dashboard/stats/optimization',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( new Dashboard(), 'get_optimization_stats' ),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/dashboard/stats/analysis',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( new Dashboard(), 'get_analysis_stats' ),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/dashboard/stats',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( new Dashboard(), 'get_stats' ),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);

		/**
		 * Debug Info API
		 */
		register_rest_route(
			$this->namespace,
			'/debug/info',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_debug_info' ),
				'permission_callback' => array( $this, 'is_admin' ),
			)
		);
	}

	public function get_debug_info() {
		global $wpdb;

		// MySQL version
		$mysql_version = $wpdb->get_var( 'SELECT VERSION()' );

		// Active plugins with name + version
		$all_plugins    = get_plugins();
		$active_slugs   = get_option( 'active_plugins', array() );
		$active_plugins = array();
		foreach ( $active_slugs as $slug ) {
			if ( isset( $all_plugins[ $slug ] ) ) {
				$p                = $all_plugins[ $slug ];
				$active_plugins[] = array(
					'name'    => $p['Name'],
					'version' => $p['Version'],
					'slug'    => $slug,
				);
			}
		}

		// Active theme
		$theme       = wp_get_theme();
		$parent      = $theme->parent();
		$active_theme = array(
			'name'    => $theme->get( 'Name' ),
			'version' => $theme->get( 'Version' ),
		);
		if ( $parent ) {
			$active_theme['parent'] = array(
				'name'    => $parent->get( 'Name' ),
				'version' => $parent->get( 'Version' ),
			);
		}

		// ThumbPress settings
		$prevent      = get_option( 'prevent_image_sizes', array() );
		$disabled     = isset( $prevent['disables'] ) ? $prevent['disables'] : array();
		$max_size_raw = get_option( 'thumbpress_image_max_size', array() );
		$tp_settings  = array(
			'lazy_load'          => (bool) get_option( 'thumbpress_lazy_load', false ),
			'right_click_disable'=> (bool) get_option( 'thumbpress_image_download_disable', false ),
			'hotlink_protection' => (bool) get_option( 'thumbpress_hotlink_protection', false ),
			'webp_on_upload'     => (bool) get_option( 'thumbpress_webp_on_upload', false ),
			'avif_on_upload'     => (bool) get_option( 'thumbpress_avif_convert_on_upload', false ),
			'disabled_sizes'     => $disabled,
			'max_file_size'      => isset( $max_size_raw['max-size'] ) && $max_size_raw['max-size'] !== '' ? $max_size_raw['max-size'] . ' ' . ( $max_size_raw['max-size-unit'] ?? 'KB' ) : 'Not set',
			'max_dimensions'     => ( isset( $max_size_raw['max-width'] ) && $max_size_raw['max-width'] ) ? $max_size_raw['max-width'] . 'x' . ( $max_size_raw['max-height'] ?? '0' ) . 'px' : 'Not set',
			// Reuse the header parsed in define(); get_plugin_data() isn't loaded on REST (#472).
			'thumbpress_version' => ThumbPress::instance()->get_plugin( 'Version', 'Unknown' ),
			'pro_active'         => defined( 'THUMBPRESS_PRO_VERSION' ),
			'pro_version'        => defined( 'THUMBPRESS_PRO_VERSION' ) ? THUMBPRESS_PRO_VERSION : null,
			'license_status'     => apply_filters( 'thumbpress_debug_license_status', null ),
			'license_key_set'    => apply_filters( 'thumbpress_debug_license_key_set', false ),
		);

		$total_images = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts}
			 WHERE post_type = 'attachment'
			 AND post_mime_type LIKE 'image/%'
			 AND post_status = 'inherit'"
		);

		$data = array(
			'wordpress_version' => get_bloginfo( 'version' ),
			'php_version'       => PHP_VERSION,
			'mysql_version'     => $mysql_version,
			'server_software'   => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( $_SERVER['SERVER_SOFTWARE'] ) : 'Unknown',
			'wp_debug'          => defined( 'WP_DEBUG' ) && WP_DEBUG,
			'wp_debug_display'  => defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY,
			'wp_debug_log'      => defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG,
			'wp_memory_limit'   => defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : ini_get( 'memory_limit' ),
			'php_memory_limit'  => ini_get( 'memory_limit' ),
			'php_max_execution' => ini_get( 'max_execution_time' ),
			'php_upload_max'    => ini_get( 'upload_max_filesize' ),
			'total_images'      => $total_images,
			'active_plugins'    => $active_plugins,
			'active_theme'      => $active_theme,
			'thumbpress'        => $tp_settings,
		);

		return rest_ensure_response( array( 'success' => true, 'data' => $data ) );
	}
}
