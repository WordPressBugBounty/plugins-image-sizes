<?php
namespace Codexpert\ThumbPress\Controllers\Admin;

defined( 'ABSPATH' ) || exit;

use Codexpert\ThumbPress\Traits\Hook;
use Codexpert\ThumbPress\Traits\Asset;
use Codexpert\ThumbPress\Traits\Menu as Menu_Trait;

class Menu {

	use Hook;
	use Asset;
	use Menu_Trait;

	/**
	 * Constructor to add all hooks.
	 */
	public function __construct() {
		$this->action( 'admin_enqueue_scripts', array( $this, 'add_assets' ) );
		$this->action( 'admin_menu', array( $this, 'register' ) );
		$this->filter( 'plugin_action_links_' . plugin_basename( THUMBPRESS_FILE ), array( $this, 'action_links' ) );
		$this->filter( 'update_footer', array( $this, 'footer_version' ), 11 );
	}

	/**
	 * Shows the ThumbPress version instead of WordPress's in the footer of the plugin's pages.
	 *
	 * @param string $content
	 * @return string
	 */
	public function footer_version( $content ) {
		$screen = get_current_screen();

		if ( ! $screen || false === strpos( $screen->base, 'thumbpress' ) ) {
			return $content;
		}

		/* translators: %s: plugin version */
		return esc_html( sprintf( __( 'ThumbPress %s', 'image-sizes' ), THUMBPRESS_VERSION ) );
	}

	/**
	 * Settings and Setup Wizard links in the plugin's row on the Plugins screen, before Deactivate.
	 *
	 * @param string[] $links
	 * @return string[]
	 */
	public function action_links( $links ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $links;
		}

		return array_merge(
			array(
				'settings' => sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=thumbpress#/settings' ) ), esc_html__( 'Settings', 'image-sizes' ) ),
				'setup'    => sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=thumbpress#/setup?mode=manual' ) ), esc_html__( 'Setup Wizard', 'image-sizes' ) ),
			),
			$links
		);
	}

	public function add_assets() {
		global $current_screen;

		if ( isset( $current_screen->base ) && strpos( $current_screen->base, 'thumbpress' ) !== false ) {

			$admin_asset = require THUMBPRESS_PLUGIN_DIR . 'build/admin.asset.php';

			$this->enqueue_script(
				'image-sizes_main-menu',
				THUMBPRESS_PLUGIN_URL . 'build/admin.js',
				array_merge( $admin_asset['dependencies'], array( 'image-sizes_common' ) ),
				$admin_asset['version']
			);

			// The Watermark settings pick their logo from the Media Library.
			wp_enqueue_media();

			// Feed the React bundle's __() strings the translations for the current locale.
			// Reads languages/image-sizes-{locale}-image-sizes_main-menu.json (built via
			// `yarn make-json`). Without this the SPA renders English only.
			wp_set_script_translations( 'image-sizes_main-menu', 'image-sizes', THUMBPRESS_PATH . 'languages' );

			// Localize dynamic nav items for the React sidebar.
			$nav_items = $this->get_nav_items();
			$routes    = $this->get_routes();

			wp_localize_script(
				'image-sizes_main-menu',
				'thumbpress_nav',
				array(
					'items'  => $nav_items,
					'routes' => $routes,
				)
			);

			$this->enqueue_style(
				'image-sizes_settings',
				THUMBPRESS_ASSETS_URL . 'admin/css/settings.css'
			);
		}
	}

	public function register() {
		$slug = 'thumbpress';

		$this->add_menu(
			__( 'ThumbPress', 'image-sizes' ),
			__( 'ThumbPress', 'image-sizes' ),
			'manage_options',
			$slug,
			array( $this, 'render_spa' ),
			'dashicons-format-image',
			10.1
		);

		// Pro submenu label. Pro users see a plain "Pro" label. Otherwise the
		// styled CTA pill is kept in both states — only the text changes: the
		// discount copy while the promo campaign is live, "Upgrade to Pro" once it
		// ends. The pill background is intentionally retained across the flip.
		if ( apply_filters( 'thumbpress_is_pro_active', defined( 'THUMBPRESS_PRO_VERSION' ) ) ) {
			$pro_label = __( 'Pro', 'image-sizes' );
		} else {
			$pro_cta_text = thumbpress_promo_active()
				? __( 'Get Up to 48% OFF', 'image-sizes' )
				: __( 'Upgrade to Pro', 'image-sizes' );

			$pro_label = '<span style="background: #ea580c; width: 100%; display: inline-block; color: #fff; text-align: center; padding: 5px 0; border-radius: 4px; font-weight: bold;">' . $pro_cta_text . '</span>';
		}

		// "New" pill, same treatment as the Pro submenu label: WP prints submenu
		// titles unescaped, so the badge travels with the label string.
		$new_badge = '<span style="background: #FF3A52; color: #fff; font-size: 9px; font-weight: 600; line-height: 1; padding: 3px 6px; border-radius: 8px; margin-left: 6px; vertical-align: middle;">' . __( 'New', 'image-sizes' ) . '</span>';

		// All submenus point to the same page slug.
		// React Router handles the actual routing via hash.
		$submenus = array(
			array(
				'label' => __( 'Dashboard', 'image-sizes' ),
				'hash'  => '',
			),
			array(
				'label' => __( 'Thumbnails', 'image-sizes' ),
				'hash'  => '#/thumbnails',
			),
			array(
				'label' => __( 'Unused Images', 'image-sizes' ),
				'hash'  => '#/unused-images',
			),
			array(
				'label' => __( 'Duplicate Images', 'image-sizes' ),
				'hash'  => '#/duplicate-images',
			),
			array(
				'label' => __( 'Large Images', 'image-sizes' ),
				'hash'  => '#/large-images',
			),
			array(
				'label' => __( 'Compress Images', 'image-sizes' ),
				'hash'  => '#/compress-images',
			),
			array(
				'label' => __( 'Watermark', 'image-sizes' ) . $new_badge,
				'hash'  => '#/watermark',
			),
			array(
				'label' => __( 'Convert to WebP', 'image-sizes' ),
				'hash'  => '#/convert-to-webp',
			),
			array(
				'label' => __( 'Convert to AVIF', 'image-sizes' ),
				'hash'  => '#/convert-to-avif',
			),
			array(
				'label' => __( 'Trashed Images', 'image-sizes' ),
				'hash'  => '#/trashed-files',
			),
			array(
				'label' => __( 'Settings', 'image-sizes' ),
				'hash'  => '#/settings',
			),
			array(
				'label' => $pro_label,
				'hash'  => '#/pro?src=menu-pill',
			),
		);

		// CDN is pro-only. The free promo page owns #/cdn while pro is missing or
		// unlicensed; once pro is active it registers the route itself, so the
		// free submenu entry is dropped rather than pointing at a route the
		// installed pro build may not have.
		if ( ! apply_filters( 'thumbpress_is_pro_active', defined( 'THUMBPRESS_PRO_VERSION' ) ) ) {
			$position = array_search( '#/trashed-files', array_column( $submenus, 'hash' ), true );
			$cdn_submenu = array(
				'label' => __( 'CDN', 'image-sizes' ) . $new_badge,
				'hash'  => '#/cdn',
			);

			if ( false !== $position ) {
				array_splice( $submenus, $position, 0, array( $cdn_submenu ) );
			} else {
				$submenus[] = $cdn_submenu;
			}
		}

		/**
		 * Filter the admin submenus for ThumbPress.
		 * Pro plugins can add their own submenu items here.
		 *
		 * Each item: array( 'label' => string, 'hash' => string )
		 *
		 * @param array $submenus The submenu items.
		 */
		$submenus = apply_filters( 'thumbpress_admin_submenus', $submenus );

		foreach ( $submenus as $submenu ) {
			$this->add_submenu(
				$slug,
				$submenu['label'],
				$submenu['label'],
				'manage_options',
				$slug . $submenu['hash'],
				array( $this, 'render_spa' )
			);
		}
	}

	/**
	 * Single SPA container for all pages.
	 */
	public function render_spa() {
		// Empty wrap div so WordPress places admin_notices here, not inside the SPA.
		echo '<div class="wrap"><h2></h2></div>';
		printf(
			'<div id="image-sizes_render">%s</div>',
			esc_html( __( 'Loading..', 'image-sizes' ) )
		);
	}

	/**
	 * Get the nav items for the React sidebar.
	 * Extensible via the 'thumbpress_nav_items' filter.
	 *
	 * Each item: array( 'to' => route_path, 'label' => display_label, 'icon' => lucide_icon_name )
	 *
	 * @return array
	 */
	private function get_nav_items() {
		$pro_unlocked = apply_filters( 'thumbpress_is_pro_active', defined( 'THUMBPRESS_PRO_VERSION' ) );

		$items = array(
			array(
				'to'    => '/',
				'label' => __( 'Dashboard', 'image-sizes' ),
				'icon'  => 'DashboardIcon',
			),
			array(
				'to'    => '/thumbnails',
				'label' => __( 'Thumbnails', 'image-sizes' ),
				'icon'  => 'ThumbnailsIcon',
			),
			array(
				'to'    => '/unused-images',
				'label' => __( 'Unused Images', 'image-sizes' ),
				'icon'  => 'UnusedImagesIcon',
				'pro'   => ! $pro_unlocked,
			),
			array(
				'to'    => '/duplicate-images',
				'label' => __( 'Duplicate Images', 'image-sizes' ),
				'icon'  => 'DuplicateImageIcon',
				'pro'   => ! $pro_unlocked,
			),
			array(
				'to'    => '/large-images',
				'label' => __( 'Large Images', 'image-sizes' ),
				'icon'  => 'LargeImageIcon',
				'pro'   => ! $pro_unlocked,
			),
			array(
				'to'    => '/compress-images',
				'label' => __( 'Compress Images', 'image-sizes' ),
				'icon'  => 'CompressImageIcon',
				'pro'   => ! $pro_unlocked,
			),
			array(
				'to'    => '/watermark',
				'label' => __( 'Watermark', 'image-sizes' ),
				'icon'  => 'WatermarkIcon',
				'pro'   => ! $pro_unlocked,
				'isNew' => true,
			),
			array(
				'to'    => '/convert-to-webp',
				'label' => __( 'Convert to WebP', 'image-sizes' ),
				'icon'  => 'ConvertToWebPIcon',
			),
			array(
				'to'    => '/convert-to-avif',
				'label' => __( 'Convert to AVIF', 'image-sizes' ),
				'icon'  => 'ConvertToAvifIcon',
				'pro'   => ! $pro_unlocked,
			),
			array(
				'to'    => '/trashed-files',
				'label' => __( 'Trashed Images', 'image-sizes' ),
				'icon'  => 'TrashIcon',
				'pro'   => ! $pro_unlocked,
			),
			array(
				'to'    => '/settings',
				'label' => __( 'Settings', 'image-sizes' ),
				'icon'  => 'SettingsIcon',
			),
			array(
				'to'    => '/pro?src=sidebar',
				'label' => __( 'Pro', 'image-sizes' ),
				'icon'  => 'ProIcon',
			),
		);

		// CDN is pro-only. Pro registers its own /cdn item once the license is
		// active, so the free promo item is added only while it is not.
		if ( ! $pro_unlocked ) {
			$cdn_item = array(
				'to'    => '/cdn',
				'label' => __( 'CDN', 'image-sizes' ),
				'icon'  => 'CdnIcon',
				'pro'   => true,
				'isNew' => true,
			);

			$position = array_search( '/trashed-files', array_column( $items, 'to' ), true );
			if ( false !== $position ) {
				array_splice( $items, $position, 0, array( $cdn_item ) );
			} else {
				$items[] = $cdn_item;
			}
		}

		return apply_filters( 'thumbpress_nav_items', $items );
	}

	/**
	 * Get the routes for React Router.
	 * Extensible via the 'thumbpress_routes' filter.
	 *
	 * Each item: array( 'path' => route_path, 'component' => component_name )
	 * Pro plugins can register their own routes here.
	 *
	 * @return array
	 */
	private function get_routes() {
		$routes = array(
			array(
				'path'      => '/',
				'component' => 'Dashboard',
			),
			array(
				'path'      => '/thumbnails',
				'component' => 'RegenerateThumbnails',
			),
			array(
				'path'      => '/unused-images',
				'component' => 'DetectUnusedImages',
			),
			array(
				'path'      => '/duplicate-images',
				'component' => 'DetectDuplicateImages',
			),
			array(
				'path'      => '/large-images',
				'component' => 'DetectLargeImages',
			),
			array(
				'path'      => '/compress-images',
				'component' => 'CompressImages',
			),
			array(
				'path'      => '/watermark',
				'component' => 'Watermark',
			),
			array(
				'path'      => '/convert-to-webp',
				'component' => 'ConvertToWebP',
			),
			array(
				'path'      => '/convert-to-avif',
				'component' => 'ConvertToAvif',
			),
			array(
				'path'      => '/trashed-files',
				'component' => 'TrashFiles',
			),
			array(
				'path'      => '/settings',
				'component' => 'Settings',
			),
			array(
				'path'      => '/pro',
				'component' => 'Pro',
			),
		);

		if ( ! apply_filters( 'thumbpress_is_pro_active', defined( 'THUMBPRESS_PRO_VERSION' ) ) ) {
			$routes[] = array(
				'path'      => '/cdn',
				'component' => 'CDN',
			);
		}

		return apply_filters( 'thumbpress_routes', $routes );
	}
}
