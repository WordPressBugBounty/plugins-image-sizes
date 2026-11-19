<?php
namespace Codexpert\ThumbPress\Controllers\Front;

defined( 'ABSPATH' ) || exit;

use Codexpert\ThumbPress\Traits\Hook;

class Lazy_Load {

	use Hook;

	/**
	 * Fallback for core's omission threshold, matching its default of 3.
	 */
	const SKIP_IMAGES = 3;

	/**
	 * Images narrower or shorter than this are chrome, not LCP candidates.
	 */
	const CHROME_MAX_SIZE = 100;

	/**
	 * Filter asking for a decision measured on real visits ('eager', 'lazy' or 'high'); ThumbPress Pro answers it.
	 */
	const MEASURED_FILTER = 'thumbpress_lazy_load_measured';

	/**
	 * Opt-out markers, other optimizers' own attributes, and core's never-lazy logo class.
	 */
	const EXCLUSIONS = array(
		'skip-lazy',           // Cross-plugin convention, also matches data-skip-lazy.
		'no-lazy',             // WP Rocket and Divi, also matches data-no-lazy.
		'lazyload',            // lazysizes, Smush, WP Rocket classes and data-lazyload(ed).
		'data-src',            // lazysizes, Smush, a3, EWWW, also matches data-srcset.
		'data-lazy-src',       // WP Rocket and Jetpack, also matches data-lazy-srcset.
		'data-lazysrc',
		'data-lazy-original',
		'data-litespeed-src',  // LiteSpeed with delayed JS.
		'jetpack-lazy-image',
		'data-bg',             // WP Rocket background images.
		'data-opt-src',        // Optimole.
		'data-od-removed-loading', // Image Prioritizer measured it in the initial viewport.
		'custom-logo',             // Core never lazy-loads the site logo.
	);

	public function __construct() {
		$this->action( 'update_option_thumbpress_lazy_load', array( $this, 'purge_page_caches' ) );

		if ( is_admin() || ! get_option( 'thumbpress_lazy_load', 0 ) ) {
			return;
		}

		$this->action( 'template_redirect', array( $this, 'start_buffer' ) );
	}

	/**
	 * Purge page caches on toggle, else the user saves the setting and nothing changes.
	 */
	public function purge_page_caches() {
		$callbacks = array(
			'rocket_clean_domain',           // WP Rocket.
			'w3tc_flush_all',                // W3 Total Cache.
			'wp_cache_clear_cache',          // WP Super Cache.
			'sg_cachepress_purge_cache',     // SiteGround Optimizer.
			'wpo_cache_flush',               // WP-Optimize.
			'swift_performance_clear_all_cache',
			'wp_fastest_cache_clear_all',    // WP Fastest Cache helper, when present.
		);

		foreach ( $callbacks as $callback ) {
			if ( function_exists( $callback ) ) {
				call_user_func( $callback );
			}
		}

		if ( class_exists( 'WpFastestCache' ) && method_exists( 'WpFastestCache', 'deleteCache' ) ) {
			( new \WpFastestCache() )->deleteCache( true );
		}

		if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
			\autoptimizeCache::clearall();
		}

		$actions = array(
			'wpfc_clear_all_cache',              // WP Fastest Cache.
			'litespeed_purge_all',               // LiteSpeed Cache.
			'cache_enabler_clear_complete_cache', // Cache Enabler.
			'breeze_clear_all_cache',            // Breeze.
			'wphb_clear_page_cache',             // Hummingbird.
			'nginx_helper_purge_all',            // Nginx Helper.
			'kinsta_cache_purge_all',            // Kinsta.
			'wpe_cache_purge_all',               // WP Engine.
		);

		foreach ( $actions as $action ) {
			do_action( $action, true );
		}

		do_action( 'thumbpress_lazy_load_toggled' );
	}

	/**
	 * Start output buffering to process all HTML.
	 */
	public function start_buffer() {
		if ( ! $this->should_process() ) {
			return;
		}

		$this->filter( 'wp_get_loading_optimization_attributes', array( $this, 'keep_core_eager' ), 10, 4 );

		// WordPress 6.9+ holds the whole page in one unflushable buffer, inside Optimization Detective's.
		if ( function_exists( 'wp_start_template_enhancement_output_buffer' ) ) {
			$this->filter( 'wp_template_enhancement_output_buffer', array( $this, 'process_html' ) );
			$this->action( 'wp_before_include_template', array( $this, 'start_own_buffer' ), 1001 );
			return;
		}

		ob_start( array( $this, 'process_html' ) );
	}

	/**
	 * Open our own buffer when another plugin stopped core's from starting.
	 */
	public function start_own_buffer() {
		if ( ! did_action( 'wp_template_enhancement_output_buffer_started' ) ) {
			ob_start( array( $this, 'process_html' ) );
		}
	}

	/**
	 * Make core's in-viewport decision explicit, so the buffer never lazy-loads an image core kept eager.
	 *
	 * @param array  $loading_attrs Loading optimization attributes core chose.
	 * @param string $tag_name      Tag name.
	 * @param array  $attr          Attributes of the tag.
	 * @param string $context       Context core judged the tag in.
	 * @return array
	 */
	public function keep_core_eager( $loading_attrs, $tag_name, $attr, $context ) {
		// Core sets decoding only past its early exits, and judges the viewport only with both dimensions.
		if ( 'img' !== $tag_name || ! is_array( $loading_attrs ) || isset( $loading_attrs['loading'] ) || ! isset( $loading_attrs['decoding'], $attr['width'], $attr['height'] ) ) {
			return $loading_attrs;
		}

		$priority = isset( $loading_attrs['fetchpriority'] ) ? $loading_attrs['fetchpriority'] : '';

		if ( in_array( $priority, array( 'low', 'auto' ), true ) || ! wp_lazy_loading_enabled( $tag_name, $context ) ) {
			return $loading_attrs;
		}

		// Only the caller's own choice (the logo passes loading=false) and core's count of the first content images.
		if ( ! isset( $attr['loading'] ) && ! ( in_the_loop() && is_main_query() ) ) {
			return $loading_attrs;
		}

		$loading_attrs['loading'] = 'eager';

		return $loading_attrs;
	}

	/**
	 * Whether the current request should be buffered and rewritten.
	 *
	 * @return bool
	 */
	public function should_process() {
		$skip = is_admin()
			|| is_feed()
			|| is_embed()
			|| is_preview()
			|| is_customize_preview()
			|| wp_doing_ajax()
			|| wp_is_json_request()
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			|| ( defined( 'DOING_CRON' ) && DOING_CRON )
			|| ( function_exists( 'amp_is_request' ) && amp_is_request() );

		return ! apply_filters( 'thumbpress_lazy_load_skip_request', $skip );
	}

	/**
	 * Add native loading="lazy" to every img the page renders outside the WP APIs.
	 * This catches hardcoded images, custom field images, theme images, etc.
	 *
	 * @param string $html Buffered page HTML.
	 * @return string
	 */
	public function process_html( $html ) {
		if ( empty( $html ) || false === stripos( $html, '<img' ) ) {
			return $html;
		}

		// Defer to core's own LCP judgement rather than second-guessing it.
		$default = function_exists( 'wp_omit_loading_attr_threshold' ) ? wp_omit_loading_attr_threshold() : self::SKIP_IMAGES;
		$skip    = (int) apply_filters( 'thumbpress_lazy_load_skip_images', $default );
		$source  = $html;
		$low     = (bool) apply_filters( 'thumbpress_lazy_load_low_priority_menus', true );
		$measure = has_filter( self::MEASURED_FILTER );
		$seen    = array(
			'nav'     => 0,
			'content' => 0,
		);

		// Text the browser does not read as markup: an <img> in there is data, and an appended attribute breaks it.
		// Another loader's <noscript> copies would also spend the budget meant for real images.
		$stash   = array();
		$html    = $this->stash_blocks( $html, $stash );
		$regions = $this->regions( $html );

		// A quote is only read as one when it closes before the next tag, so a stray one cannot swallow what follows.
		$html = preg_replace_callback(
			'/<img\b((?:[^>"\']++|"[^"<]*+"|\'[^\'<]*+\')*+)>/i',
			function ( $match ) use ( $skip, &$seen, $regions, $low, $measure ) {
				$tag        = $match[0][0];
				$attributes = $match[1][0];

				// Markup escaped for a JS or JSON string (\") is that string's content, not a tag of the page.
				if ( preg_match( '/\\\\["\']/', $attributes ) ) {
					return $tag;
				}

				// A visit saw the viewport, which the server cannot; tags that already chose are still left alone.
				$measured = $measure ? (string) apply_filters( self::MEASURED_FILTER, '', $attributes ) : '';

				if ( 'eager' === $measured ) {
					return $tag;
				}

				if ( 'lazy' === $measured || 'high' === $measured ) {
					return $this->add_loading_attr( $tag, $attributes, 'high' === $measured ? 'fetchpriority="high"' : 'loading="lazy"' );
				}

				$region = $this->region_of( $match[0][1], $regions );

				// Before the main content is the site header, which core never lazy-loads either.
				if ( 'header' === $region ) {
					return $low && $this->in_nav( $match[0][1], $regions['nav'] ) ? $this->deprioritize( $tag, $attributes ) : $tag;
				}

				// Menus on a page without main keep their own leading images, so they cannot cost the hero its slot.
				if ( $seen[ $region ] < $skip && $this->spends_budget( $attributes ) ) {
					++$seen[ $region ];

					if ( $seen[ $region ] <= $skip ) {
						return $low && 'nav' === $region ? $this->deprioritize( $tag, $attributes ) : $tag;
					}
				}

				return $this->add_loading_attr( $tag, $attributes );
			},
			$html,
			-1,
			$count,
			PREG_OFFSET_CAPTURE
		);

		// A failed pattern returns null; serve the page as it was rather than an empty one.
		if ( null === $html ) {
			return $source;
		}

		if ( empty( $stash ) ) {
			return $html;
		}

		$restored = preg_replace_callback(
			'/<!--thumbpress-stash-(\d+)-->/',
			function ( $match ) use ( $stash ) {
				return isset( $stash[ $match[1] ] ) ? $stash[ $match[1] ] : $match[0];
			},
			$html
		);

		return null === $restored ? $source : $restored;
	}

	/**
	 * Swap the blocks whose content is not page markup for placeholders, noting them in $stash.
	 *
	 * Found with a short pattern for the opening tag and a plain scan for the closing one: a lazy
	 * pattern across a multi-megabyte inline script exhausts the backtrack limit and returns null.
	 * A block that never closes runs to the end of the document, as it does in a browser.
	 *
	 * @param string $html  Buffered page HTML.
	 * @param array  $stash Receives the original blocks, in order.
	 * @return string
	 */
	private function stash_blocks( $html, array &$stash ) {
		if ( ! preg_match_all( '/<(noscript|script|style|textarea|template)(?=[\s\/>])[^>]*>/i', $html, $opens, PREG_OFFSET_CAPTURE ) ) {
			return $html;
		}

		$out = '';
		$pos = 0;

		foreach ( $opens[0] as $i => $open ) {
			$start = $open[1];

			if ( $start < $pos ) {
				continue; // Inside a block already taken.
			}

			$end = strlen( $html );

			if ( 1 === preg_match( '#</' . $opens[1][ $i ][0] . '(?=[\s/>])[^>]*>#i', $html, $close, PREG_OFFSET_CAPTURE, $start + strlen( $open[0] ) ) ) {
				$end = $close[0][1] + strlen( $close[0][0] );
			}

			$stash[] = substr( $html, $start, $end - $start );
			$out    .= substr( $html, $pos, $start - $pos ) . '<!--thumbpress-stash-' . ( count( $stash ) - 1 ) . '-->';
			$pos     = $end;
		}

		return $out . substr( $html, $pos );
	}

	/**
	 * Offset where the main content starts, and the ranges of closed nav blocks.
	 *
	 * @param string $html Buffered page HTML, inert blocks already stashed.
	 * @return array
	 */
	private function regions( $html ) {
		$regions = array(
			'main' => false,
			'nav'  => array(),
		);

		if ( preg_match( '/<main(?=[\s\/>])/i', $html, $found, PREG_OFFSET_CAPTURE ) ) {
			$regions['main'] = $found[0][1];
		} else {
			$regions['main'] = $this->content_start( $html );
		}

		if ( preg_match_all( '#<(/?)nav(?=[\s/>])[^>]*>#i', $html, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			$depth = 0;
			$start = 0;

			foreach ( $found as $tag ) {
				if ( '' === $tag[1][0] ) {
					if ( 0 === $depth ) {
						$start = $tag[0][1];
					}
					++$depth;
				} elseif ( $depth > 0 ) {
					--$depth;

					if ( 0 === $depth ) {
						$regions['nav'][] = array( $start, $tag[0][1] );
					}
				}
			}
		}

		return $regions;
	}

	/**
	 * Where the content starts on a page without main: after the site header, or at the theme's content area.
	 *
	 * @param string $html Buffered page HTML, inert blocks already stashed.
	 * @return int|false
	 */
	private function content_start( $html ) {
		$start = false;

		if ( preg_match_all( '#<(/?)header(?=[\s/>])[^>]*>#i', $html, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			$depth = 0;

			foreach ( $found as $tag ) {
				if ( '' === $tag[1][0] ) {
					++$depth;
				} elseif ( $depth > 0 && 0 === --$depth ) {
					$start = $tag[0][1];
					break;
				}
			}
		}

		// role="main", Divi's #main-content, or the #main Enfold and The7 wrap their content in.
		if ( preg_match( '#<[a-z][a-z0-9-]*\s[^>]*?(?<=\s)(?:role\s*=\s*(["\']?)main\1|id\s*=\s*(["\']?)main(?:-content)?\2)(?=[\s/>])#i', $html, $found, PREG_OFFSET_CAPTURE ) ) {
			$start = max( (int) $start, $found[0][1] );
		}

		return $start;
	}

	/**
	 * Whether an offset falls in the site header (before main), in a menu on a page without main, or in the content.
	 *
	 * @param int   $offset  Offset of the tag in the stashed HTML.
	 * @param array $regions Result of regions().
	 * @return string
	 */
	private function region_of( $offset, array $regions ) {
		if ( false !== $regions['main'] ) {
			return $offset < $regions['main'] ? 'header' : 'content';
		}

		return $this->in_nav( $offset, $regions['nav'] ) ? 'nav' : 'content';
	}

	/**
	 * Whether an offset falls inside a closed nav block.
	 *
	 * @param int   $offset Offset of the tag in the stashed HTML.
	 * @param array $ranges Closed nav blocks, each [ start, end ].
	 * @return bool
	 */
	private function in_nav( $offset, array $ranges ) {
		foreach ( $ranges as $range ) {
			if ( $offset > $range[0] && $offset < $range[1] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Mark an eager menu image low priority, as Chrome advises for a hidden mega menu, so it cannot slow the hero.
	 *
	 * @param string $tag        Full img tag.
	 * @param string $attributes Attribute string of the tag.
	 * @return string
	 */
	private function deprioritize( $tag, $attributes ) {
		if ( false !== stripos( $attributes, 'logo' ) ) {
			return $tag;
		}

		return $this->add_loading_attr( $tag, $attributes, 'fetchpriority="low"' );
	}

	/**
	 * Whether the author opted this tag out, or another lazy loader already claimed it.
	 *
	 * @param string $attributes Attribute string of the tag.
	 * @return bool
	 */
	private function is_excluded( $attributes ) {
		foreach ( apply_filters( 'thumbpress_lazy_load_exclusions', self::EXCLUSIONS ) as $marker ) {
			if ( false !== stripos( $attributes, $marker ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a tag paints first and is big enough to be the LCP image, so it may spend the skip budget.
	 *
	 * @param string $attributes Attribute string of the tag.
	 * @return bool
	 */
	private function spends_budget( $attributes ) {
		if ( ! $this->is_lcp_candidate( $attributes ) ) {
			return false;
		}

		return ! preg_match( '/(?<![\w-])(?:loading\s*=\s*["\']?\s*lazy|fetchpriority\s*=\s*["\']?\s*(?:low|auto))/i', $attributes )
			&& ! $this->is_excluded( $attributes );
	}

	/**
	 * Whether a tag is big enough to be the LCP image, so it can spend the skip budget.
	 *
	 * @param string $attributes Attribute string of the tag.
	 * @return bool
	 */
	private function is_lcp_candidate( $attributes ) {
		if ( preg_match( '/\bsrc\s*=\s*["\']\s*data:/i', $attributes ) ) {
			return false;
		}

		$max = (int) apply_filters( 'thumbpress_lazy_load_chrome_max_size', self::CHROME_MAX_SIZE );

		if ( preg_match_all( '/(?<![\w-])(?:width|height)\s*=\s*(["\']?)(\d+)\1(?![\w%.])/i', $attributes, $sizes ) ) {
			foreach ( $sizes[2] as $size ) {
				if ( (int) $size < $max ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Append loading="lazy", or the given attribute, to one img tag unless it opts out or already declares a loading choice.
	 *
	 * @param string $tag        Full img tag.
	 * @param string $attributes Attribute string of the tag.
	 * @param string $attribute  Attribute to append.
	 * @return string
	 */
	private function add_loading_attr( $tag, $attributes, $attribute = 'loading="lazy"' ) {
		if ( false === stripos( $attributes, 'src' ) ) {
			return $tag;
		}

		// fetchpriority marks the LCP candidate; loading means the decision is already made.
		if ( preg_match( '/\b(loading|fetchpriority)\s*=/i', $attributes ) ) {
			return $tag;
		}

		if ( $this->is_excluded( $attributes ) ) {
			return $tag;
		}

		$attributes  = rtrim( $attributes );
		$self_closer = '';

		if ( '/' === substr( $attributes, -1 ) ) {
			$attributes  = rtrim( substr( $attributes, 0, -1 ) );
			$self_closer = ' /';
		}

		return '<img' . $attributes . ' ' . $attribute . $self_closer . '>';
	}
}
