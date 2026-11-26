<?php
namespace Codexpert\ThumbPress\Controllers\Admin;

defined( 'ABSPATH' ) || exit;

use Codexpert\ThumbPress\API\Compression_Check;
use Codexpert\ThumbPress\API\Dashboard;
use Codexpert\ThumbPress\API\Review;
use Codexpert\ThumbPress\Bootstrap\Activator;
use Codexpert\ThumbPress\Models\Hash_Index;
use Codexpert\ThumbPress\Traits\Hook;
use Codexpert\ThumbPress\Traits\Asset;

class Init {

	use Hook;
	use Asset;

	public function __construct() {
		$this->action( 'admin_enqueue_scripts', array( $this, 'add_assets' ) );
		$this->action( 'admin_notices', array( $this, 'show_fresh_install_notice' ) );
		$this->action( 'admin_footer', array( $this, 'render_toast' ) );

		// Promo offer / Media Health admin-bar notice (mutually exclusive).
		$this->action( 'admin_bar_menu', array( $this, 'add_admin_bar_notice' ), 100 );
		$this->action( 'admin_head', array( $this, 'render_admin_bar_notice_assets' ) );
		$this->action( 'wp_ajax_thumbpress_dismiss_offer', array( $this, 'dismiss_offer' ) );
		$this->action( 'wp_ajax_thumbpress_dismiss_health_notice', array( $this, 'dismiss_health_notice' ) );
	}

	/**
	 * Option recording that the current campaign's offer bar was dismissed.
	 *
	 * Each campaign gets its own option, so dismissing one offer does not
	 * silently hide every future one. Bump this when the campaign changes.
	 */
	const OFFER_DISMISSED_OPTION = 'thumbpress_bfcm_offer_dismissed';

	/**
	 * Same, for the extended holiday phase. It has its own option so a site that
	 * dismissed the BFCM bar sees the new message once.
	 */
	const HOLIDAY_OFFER_DISMISSED_OPTION = 'thumbpress_holiday_offer_dismissed';

	/**
	 * Transient caching the two numbers the offer message can quote, so the admin
	 * bar (every admin and front-end page) never runs a count on its own.
	 */
	const OFFER_FACTS_TRANSIENT = 'thumbpress_offer_facts';

	/**
	 * Images over this many KB count as "large" in the offer message.
	 */
	const OFFER_LARGE_KB = 1024;

	/**
	 * Fewest large images worth quoting; below it the generic message shows.
	 */
	const OFFER_MIN_LARGE = 3;

	/**
	 * In the holiday phase the countdown appears only this close to the end.
	 */
	const HOLIDAY_COUNTDOWN_WINDOW = 3 * DAY_IN_SECONDS;

	/**
	 * Default for how many times a day the offer shakes (filter `thumbpress_offer_shakes_per_day`).
	 */
	const OFFER_SHAKES_PER_DAY = 2;

	/**
	 * Option recording that the Media Health admin-bar notice was dismissed.
	 */
	const HEALTH_NOTICE_DISMISSED_OPTION = 'thumbpress_health_notice_dismissed';

	/**
	 * Add the promo offer OR the Media Health notice to the admin bar.
	 *
	 * The two are mutually exclusive and switch on the promo date gate: while the
	 * campaign is live the upgrade offer shows; once it ends the offer and all of
	 * its styling disappear entirely (no "expired" state) and the Media Health
	 * status notice takes its place.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar The admin bar instance.
	 * @return void
	 */
	public function add_admin_bar_notice( $wp_admin_bar ) {
		if ( $this->should_show_offer() ) {
			$this->add_offer_node( $wp_admin_bar );
			return;
		}

		if ( $this->should_show_health_notice() ) {
			$this->add_health_notice_node( $wp_admin_bar );
		}
	}

	/**
	 * Inline CSS/JS for whichever admin-bar node is active.
	 *
	 * @return void
	 */
	public function render_admin_bar_notice_assets() {
		if ( $this->should_show_offer() ) {
			$this->render_offer_assets();
			return;
		}

		if ( $this->should_show_health_notice() ) {
			$this->render_health_notice_assets();
		}
	}

	/**
	 * Whether the Black Friday upgrade offer should be shown to the current user.
	 *
	 * Shown only while the promo campaign is live ({@see thumbpress_promo_active()}).
	 * Hidden when Pro is active, when the user lacks the manage_options capability,
	 * or once dismissed (persisted so it never reappears).
	 *
	 * @return bool
	 */
	protected function should_show_offer() {
		if ( ! thumbpress_promo_active() ) {
			return false;
		}

		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		if ( apply_filters( 'thumbpress_is_pro_active', defined( 'THUMBPRESS_PRO_VERSION' ) ) ) {
			return false;
		}

		if ( get_option( $this->offer_dismiss_option() ) ) {
			return false;
		}

		return (bool) apply_filters( 'thumbpress_show_offer_admin_bar', true );
	}

	/**
	 * Whether the Media Health status notice should be shown.
	 *
	 * Replaces the promo offer once the campaign ends: shown to manage_options
	 * admins when the promo is not active, a score is available, and it has not
	 * been dismissed. Hidden gracefully when there is no score yet.
	 *
	 * @return bool
	 */
	protected function should_show_health_notice() {
		if ( thumbpress_promo_active() ) {
			return false;
		}

		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		if ( get_option( self::HEALTH_NOTICE_DISMISSED_OPTION ) ) {
			return false;
		}

		return null !== $this->get_health_score();
	}

	/**
	 * Media Library health score for the admin-bar notice — the exact same value
	 * the dashboard shows, since it reuses Dashboard::get_health_score(). Memoized
	 * per request because the node is queried a few times per render. Null when
	 * there are no images, so the notice hides gracefully.
	 *
	 * @return int|null
	 */
	protected function get_health_score() {
		static $computed = false;
		static $score    = null;

		if ( ! $computed ) {
			$score    = ( new Dashboard() )->get_health_score();
			$computed = true;
		}

		return $score;
	}

	/**
	 * Map a health score to the notice's premium gradient background and an
	 * auto-contrast font color, switched across four score bands (per the campaign
	 * spec): 0–50 red, 51–75 orange, 76–95 lime, 96–100 green. Font stays WCAG-AA
	 * legible — white on the darker red/green, near-black on the lighter orange/lime.
	 *
	 * @param int $score 0–100.
	 * @return array{bg:string,text:string}
	 */
	protected function health_band_colors( $score ) {
		if ( $score <= 50 ) {
			return array( 'bg' => 'linear-gradient(135deg, #E24C5B, #B21E35)', 'text' => '#FFFFFF' );
		}

		if ( $score <= 75 ) {
			return array( 'bg' => 'linear-gradient(135deg, #F6A821, #E17A0E)', 'text' => '#3A2A00' );
		}

		if ( $score <= 95 ) {
			return array( 'bg' => 'linear-gradient(135deg, #BBD94B, #98BE2C)', 'text' => '#26340F' );
		}

		return array( 'bg' => 'linear-gradient(135deg, #21A85E, #128046)', 'text' => '#FFFFFF' );
	}

	/**
	 * The dismissal option for the phase that is running.
	 *
	 * @return string
	 */
	protected function offer_dismiss_option() {
		return 'holiday' === thumbpress_promo_phase() ? self::HOLIDAY_OFFER_DISMISSED_OPTION : self::OFFER_DISMISSED_OPTION;
	}

	/**
	 * The two numbers the offer message can quote: what the compression check
	 * estimates Pro would save, and how many images are over 1 MB. Cached for an
	 * hour, and only read from sources that are already in the database: the
	 * check's saved result, and the hash index once the scan has populated it.
	 * Nothing here ever walks the library.
	 *
	 * @return array{saved_bytes:int,large:int}
	 */
	protected function offer_facts() {
		$facts = get_transient( self::OFFER_FACTS_TRANSIENT );

		if ( is_array( $facts ) ) {
			return $facts;
		}

		$check = Compression_Check::get_result();
		$facts = array(
			'saved_bytes' => ( $check && ! empty( $check['worth'] ) ) ? (int) $check['saved_bytes'] : 0,
			'large'       => Hash_Index::is_ready() ? Hash_Index::large_count( self::OFFER_LARGE_KB ) : 0,
		);

		set_transient( self::OFFER_FACTS_TRANSIENT, $facts, HOUR_IN_SECONDS );

		return $facts;
	}

	/**
	 * Which value line the offer leads with: `saved` (the estimate), `large`
	 * (images over 1 MB) or `generic`. The sale and its discount are in all three.
	 *
	 * @param array $facts Output of {@see offer_facts()}.
	 * @return string
	 */
	protected function offer_variant( $facts ) {
		if ( ! empty( $facts['saved_bytes'] ) ) {
			return 'saved';
		}

		if ( ! empty( $facts['large'] ) && $facts['large'] >= self::OFFER_MIN_LARGE ) {
			return 'large';
		}

		return 'generic';
	}

	/**
	 * The offer's message, without the countdown.
	 *
	 * @param string $variant `saved`, `large` or `generic`.
	 * @param string $phase   `bfcm` or `holiday`.
	 * @param array  $facts   Output of {@see offer_facts()}.
	 * @return string Plain text.
	 */
	protected function offer_text( $variant, $phase, $facts ) {
		if ( 'saved' === $variant ) {
			/* translators: %s: formatted size, for example "340 MB". */
			return sprintf( __( 'Pro can save ~%s on your images - up to 70%% OFF', 'image-sizes' ), size_format( (int) $facts['saved_bytes'] ) );
		}

		if ( 'large' === $variant ) {
			return sprintf(
				/* translators: %d: number of images over 1 MB. */
				_n( '%d image over 1 MB - fix it at up to 70%% OFF', '%d images over 1 MB - fix them at up to 70%% OFF', (int) $facts['large'], 'image-sizes' ),
				(int) $facts['large']
			);
		}

		if ( 'holiday' === $phase ) {
			return __( 'ThumbPress: Holiday Sale - Up to 70% OFF', 'image-sizes' );
		}

		return __( 'ThumbPress: BFCM - Up to 70% OFF', 'image-sizes' );
	}

	/**
	 * Seconds until the current phase ends.
	 *
	 * @param string $phase `bfcm` or `holiday`.
	 * @return int
	 */
	protected function offer_seconds_left( $phase ) {
		$end = thumbpress_promo_end_timestamp();

		if ( 'bfcm' === $phase ) {
			$end = min( $end, thumbpress_promo_phase_end_timestamp() );
		}

		return max( 0, $end - time() );
	}

	/**
	 * The unit letters the countdown uses, translated once for PHP and the JS ticker.
	 *
	 * @return array{d:string,h:string,m:string,s:string}
	 */
	protected static function countdown_units() {
		return array(
			'd' => _x( 'd', 'countdown unit: days', 'image-sizes' ),
			'h' => _x( 'h', 'countdown unit: hours', 'image-sizes' ),
			'm' => _x( 'm', 'countdown unit: minutes', 'image-sizes' ),
			's' => _x( 's', 'countdown unit: seconds', 'image-sizes' ),
		);
	}

	/**
	 * Remaining time as the countdown shows it: one pill per unit, "3d 04h 12m 09s".
	 * Leading units that are zero are left out ("04h 12m 09s", then "12m 09s"); the
	 * minutes and seconds always show. The JS ticker in render_offer_assets() builds
	 * the same markup.
	 *
	 * @param int $seconds Seconds left.
	 * @return string HTML, already escaped.
	 */
	public static function format_remaining( $seconds ) {
		$seconds = max( 0, (int) $seconds );
		$units   = self::countdown_units();
		$days    = intdiv( $seconds, DAY_IN_SECONDS );
		$hours   = intdiv( $seconds % DAY_IN_SECONDS, HOUR_IN_SECONDS );
		$parts   = array();

		if ( $days > 0 ) {
			$parts[] = array( (string) $days, $units['d'] );
		}

		if ( $days > 0 || $hours > 0 ) {
			$parts[] = array( sprintf( '%02d', $hours ), $units['h'] );
		}

		$parts[] = array( sprintf( '%02d', intdiv( $seconds % HOUR_IN_SECONDS, MINUTE_IN_SECONDS ) ), $units['m'] );
		$parts[] = array( sprintf( '%02d', $seconds % MINUTE_IN_SECONDS ), $units['s'] );

		$html = array();
		foreach ( $parts as $part ) {
			$html[] = '<span class="thumbpress-offer-unit"><b>' . esc_html( $part[0] ) . '</b><i>' . esc_html( $part[1] ) . '</i></span>';
		}

		return implode( ' ', $html );
	}

	/**
	 * The offer's tail: a live countdown, or the end date.
	 *
	 * BFCM always counts down to its end. The holiday phase shows the end date
	 * and only starts the countdown in its last days, so the bar never runs two
	 * timers back to back.
	 *
	 * @param string $phase `bfcm` or `holiday`.
	 * @return string HTML, already escaped.
	 */
	protected function offer_suffix( $phase ) {
		$left = $this->offer_seconds_left( $phase );

		if ( 'bfcm' === $phase || $left <= self::HOLIDAY_COUNTDOWN_WINDOW ) {
			return sprintf(
				'<span class="thumbpress-offer-countdown"><span class="thumbpress-offer-live" aria-hidden="true"></span><span class="thumbpress-offer-timer" data-seconds-left="%1$d">%2$s</span></span>',
				$left,
				self::format_remaining( $left )
			);
		}

		// The end is exclusive (00:00 UTC of the next day), so the last day is one second earlier.
		return '&middot; ' . sprintf(
			/* translators: %s: the last day of the sale, for example "Dec 10". */
			esc_html__( 'ends %s', 'image-sizes' ),
			esc_html( wp_date( 'M j', thumbpress_promo_end_timestamp() - 1, new \DateTimeZone( 'UTC' ) ) )
		);
	}

	/**
	 * Add the upgrade offer node to the admin bar.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar The admin bar instance.
	 * @return void
	 */
	protected function add_offer_node( $wp_admin_bar ) {
		$phase   = thumbpress_promo_phase();
		$facts   = $this->offer_facts();
		$variant = $this->offer_variant( $facts );

		$upgrade_url = add_query_arg(
			array(
				'utm_source'   => 'thumbpress-free',
				'utm_medium'   => 'plugin',
				'utm_campaign' => 'bfcm2026',
				'utm_content'  => 'admin-bar-' . $phase . '-' . $variant,
			),
			'https://thumbpress.co/pricing'
		);

		$title = sprintf(
			'<span class="thumbpress-offer-dismiss" role="button" tabindex="0" aria-label="%4$s" title="%4$s">&times;</span><span class="thumbpress-offer-text"><span class="thumbpress-offer-msg">%1$s</span><span class="thumbpress-offer-short">%2$s</span> %3$s</span>',
			esc_html( $this->offer_text( $variant, $phase, $facts ) ),
			esc_html__( 'Up to 70% OFF', 'image-sizes' ),
			$this->offer_suffix( $phase ),
			esc_attr__( 'Dismiss', 'image-sizes' )
		);

		$wp_admin_bar->add_node(
			array(
				'id'    => 'thumbpress-offer',
				'title' => $title,
				'href'  => $upgrade_url,
				'meta'  => array(
					'class'  => 'thumbpress-offer-node',
					'target' => '_blank',
				),
			)
		);
	}

	/**
	 * Add the Media Health status node to the admin bar.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar The admin bar instance.
	 * @return void
	 */
	protected function add_health_notice_node( $wp_admin_bar ) {
		$score         = (int) $this->get_health_score();
		$dashboard_url = admin_url( 'admin.php?page=thumbpress' );

		// The whole node links to the dashboard; "View Details" is underlined to
		// read as the actionable link, per the spec.
		$notice_text = sprintf(
			/* translators: 1: health score percentage, 2: opening span tag, 3: closing span tag. */
			esc_html__( 'Media Health at %1$d%% - %2$sView Details%3$s', 'image-sizes' ),
			$score,
			'<span class="thumbpress-health-link">',
			'</span>'
		);

		$title = sprintf(
			'<span class="thumbpress-health-text">%1$s</span><span class="thumbpress-health-dismiss" role="button" tabindex="0" aria-label="%2$s" title="%2$s">&times;</span>',
			$notice_text,
			esc_attr__( 'Dismiss', 'image-sizes' )
		);

		$wp_admin_bar->add_node(
			array(
				'id'    => 'thumbpress-health-notice',
				'title' => $title,
				'href'  => $dashboard_url,
				'meta'  => array( 'class' => 'thumbpress-health-node' ),
			)
		);
	}

	/**
	 * Inline CSS/JS for the offer admin-bar node: orange styling and dismiss
	 * handling (persists dismissal via admin-ajax so it never returns).
	 *
	 * @return void
	 */
	protected function render_offer_assets() {
		$nonce = wp_create_nonce( 'thumbpress_dismiss_offer' );

		/**
		 * How many times a day the offer shakes to catch the eye, at most (0 turns it off).
		 * Counted per browser, in localStorage, so the bar never writes to the database.
		 */
		$shakes_per_day = max( 0, (int) apply_filters( 'thumbpress_offer_shakes_per_day', self::OFFER_SHAKES_PER_DAY ) );
		?>
		<style>
			#wpadminbar #wp-admin-bar-thumbpress-offer > .ab-item {
				background: #FA9624;
				color: #000 !important;
				font-weight: 500;
			}
			/* A short shake, switched on by the script below only a couple of times a day. */
			#wpadminbar #wp-admin-bar-thumbpress-offer > .ab-item.thumbpress-offer-shaking {
				animation: thumbpress-offer-shake 0.8s ease-in-out 1;
			}
			#wpadminbar #wp-admin-bar-thumbpress-offer:hover > .ab-item {
				animation: none;
				background: #E8850F;
				color: #000 !important;
			}
			/* Core's `#wpadminbar *` sets font-weight 400 on every inner span, so the weight has to be
			   set on the message spans themselves, not only on their wrapper. */
			#wpadminbar #wp-admin-bar-thumbpress-offer .thumbpress-offer-text,
			#wpadminbar #wp-admin-bar-thumbpress-offer .thumbpress-offer-msg,
			#wpadminbar #wp-admin-bar-thumbpress-offer .thumbpress-offer-short {
				font-weight: 500;
			}
			/* One line, never wrapped: a wrapped item is clipped by the 32px bar. The long message
			   ellipsizes, and below 1280px it gives way to the short label so the countdown always fits. */
			#wpadminbar #wp-admin-bar-thumbpress-offer > .ab-item {
				white-space: nowrap;
			}
			#wpadminbar #wp-admin-bar-thumbpress-offer .thumbpress-offer-msg {
				display: inline-block;
				max-width: 480px;
				overflow: hidden;
				text-overflow: ellipsis;
				vertical-align: top;
			}
			#wpadminbar #wp-admin-bar-thumbpress-offer .thumbpress-offer-short {
				display: none;
			}
			@media ( max-width: 1279px ) {
				#wpadminbar #wp-admin-bar-thumbpress-offer .thumbpress-offer-msg {
					display: none;
				}
				#wpadminbar #wp-admin-bar-thumbpress-offer .thumbpress-offer-short {
					display: inline;
				}
			}
			/* One white badge around the whole countdown, like WooCommerce's "Store coming soon". */
			#wpadminbar #wp-admin-bar-thumbpress-offer .thumbpress-offer-countdown {
				display: inline-flex;
				align-items: center;
				gap: 6px;
				margin: -4px 0 0 2px;
				padding: 0 8px;
				border-radius: 3px;
				background: #fff;
				color: #1B2538;
				font-weight: 600;
				line-height: 20px;
				vertical-align: middle;
				font-variant-numeric: tabular-nums;
			}
			/* Core's `#wpadminbar *` sets line-height on every inner element, so the badge's own
			   line-height never reaches its children and they would stretch it to the full 32px bar. */
			#wpadminbar #wp-admin-bar-thumbpress-offer .thumbpress-offer-countdown * {
				line-height: 20px;
			}
			#wpadminbar #wp-admin-bar-thumbpress-offer .thumbpress-offer-timer {
				display: inline-flex;
				align-items: baseline;
				gap: 6px;
			}
			#wpadminbar #wp-admin-bar-thumbpress-offer .thumbpress-offer-unit {
				display: inline-flex;
				align-items: baseline;
				gap: 1px;
			}
			#wpadminbar #wp-admin-bar-thumbpress-offer .thumbpress-offer-unit b {
				color: #1B2538;
				font-weight: 800;
			}
			#wpadminbar #wp-admin-bar-thumbpress-offer .thumbpress-offer-unit i {
				color: #40189D;
				font-size: 10px;
				font-style: normal;
				font-weight: 700;
			}
			#wpadminbar #wp-admin-bar-thumbpress-offer .thumbpress-offer-live {
				width: 7px;
				height: 7px;
				border-radius: 50%;
				background: #16A34A;
				box-shadow: 0 0 0 2px rgba( 22, 163, 74, 0.25 );
				animation: thumbpress-offer-pulse 1.2s ease-in-out infinite;
			}
			@keyframes thumbpress-offer-shake {
				0%, 100% { transform: translateX( 0 ); }
				10%, 30%, 50% { transform: translateX( -4px ); }
				20%, 40%, 60% { transform: translateX( 4px ); }
				70% { transform: translateX( -2px ); }
				80% { transform: translateX( 2px ); }
				90% { transform: translateX( -1px ); }
			}
			@keyframes thumbpress-offer-pulse {
				0%, 100% { opacity: 1; transform: scale( 1 ); }
				50% { opacity: 0.25; transform: scale( 0.7 ); }
			}
			@media ( prefers-reduced-motion: reduce ) {
				#wpadminbar #wp-admin-bar-thumbpress-offer .thumbpress-offer-live,
				#wpadminbar #wp-admin-bar-thumbpress-offer > .ab-item {
					animation: none;
				}
			}
			#wpadminbar #wp-admin-bar-thumbpress-offer .thumbpress-offer-dismiss {
				margin-right: 10px;
				font-size: 13px;
				line-height: 1;
				opacity: 0.4;
				cursor: pointer;
			}
			#wpadminbar #wp-admin-bar-thumbpress-offer .thumbpress-offer-dismiss:hover {
				opacity: 0.9;
			}
		</style>
		<script>
			( function() {
				// Countdown. PHP renders the first value; this only keeps it ticking. It
				// counts from the seconds-left the server sent, so a wrong visitor clock
				// cannot move the deadline. The bar is not in the DOM yet while the head
				// is parsed, so it starts on DOMContentLoaded.
				var started  = Date.now();
				var units    = <?php echo wp_json_encode( self::countdown_units() ); ?>;
				var pad      = function( n ) { return ( n < 10 ? '0' : '' ) + n; };
				var startTimer = function() {
					var timer = document.querySelector( '#wp-admin-bar-thumbpress-offer .thumbpress-offer-timer' );
					if ( ! timer ) {
						return;
					}

					var endAt  = started + parseInt( timer.getAttribute( 'data-seconds-left' ), 10 ) * 1000;
					var ticker = null;
					var tick   = function() {
						var left  = Math.max( 0, Math.floor( ( endAt - Date.now() ) / 1000 ) );
						var days  = Math.floor( left / 86400 );
						var hours = Math.floor( ( left % 86400 ) / 3600 );
						var parts = [];
						if ( days > 0 ) {
							parts.push( [ String( days ), units.d ] );
						}
						if ( days > 0 || hours > 0 ) {
							parts.push( [ pad( hours ), units.h ] );
						}
						parts.push( [ pad( Math.floor( ( left % 3600 ) / 60 ) ), units.m ], [ pad( left % 60 ), units.s ] );

						// Digits and the translated unit letters only, built from this script's own values.
						timer.innerHTML = parts.map( function( p ) {
							return '<span class="thumbpress-offer-unit"><b>' + p[0] + '</b><i>' + p[1] + '</i></span>';
						} ).join( ' ' );
						if ( left <= 0 ) {
							window.clearInterval( ticker );
						}
					};
					ticker = window.setInterval( tick, 1000 );
				};

				if ( 'loading' === document.readyState ) {
					document.addEventListener( 'DOMContentLoaded', startTimer );
				} else {
					startTimer();
				}

				// Shake the offer ~2.5s after load, at most `perDay` times in any 24 hours. The log
				// lives in localStorage; when it cannot be written (blocked storage) the offer stays
				// still rather than shaking on every page.
				var perDay = <?php echo (int) $shakes_per_day; ?>;
				var shakeKey = 'thumbpress_offer_shakes';
				var maybeShake = function() {
					var item = document.querySelector( '#wp-admin-bar-thumbpress-offer > .ab-item' );
					if ( ! item || perDay < 1 || ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) ) {
						return;
					}

					var now = Date.now();
					var raw = '[]';
					var log = [];
					try {
						raw = window.localStorage.getItem( shakeKey ) || '[]';
					} catch ( err ) {
						return; // Storage is blocked: stay still rather than shake on every page.
					}
					try {
						log = JSON.parse( raw );
					} catch ( err ) {
						log = []; // A damaged value is replaced by the next write.
					}
					log = Array.isArray( log ) ? log.filter( function( t ) { return now - t < 86400000; } ) : [];

					if ( log.length >= perDay ) {
						return;
					}

					log.push( now );
					try {
						window.localStorage.setItem( shakeKey, JSON.stringify( log ) );
					} catch ( err ) {
						return;
					}

					item.classList.add( 'thumbpress-offer-shaking' );
					item.addEventListener( 'animationend', function( e ) {
						if ( e.target === item ) {
							item.classList.remove( 'thumbpress-offer-shaking' );
						}
					} );
				};
				var armShake = function() {
					window.setTimeout( maybeShake, 2500 );
				};

				if ( 'loading' === document.readyState ) {
					document.addEventListener( 'DOMContentLoaded', armShake );
				} else {
					armShake();
				}

				document.addEventListener( 'click', function( e ) {
					var btn = e.target.closest( '#wp-admin-bar-thumbpress-offer .thumbpress-offer-dismiss' );
					if ( ! btn ) {
						return;
					}
					e.preventDefault();
					e.stopPropagation();

					var node = document.getElementById( 'wp-admin-bar-thumbpress-offer' );
					if ( node ) {
						node.parentNode.removeChild( node );
					}

					var body = new URLSearchParams();
					body.append( 'action', 'thumbpress_dismiss_offer' );
					body.append( 'nonce', '<?php echo esc_js( $nonce ); ?>' );

					window.fetch( '<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>', {
						method: 'POST',
						credentials: 'same-origin',
						headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
						body: body.toString(),
					} );
				}, true );
			} )();
		</script>
		<?php
	}

	/**
	 * Inline CSS/JS for the Media Health node: dashboard status-band background
	 * (green/amber/red by score) and dismiss handling via admin-ajax.
	 *
	 * @return void
	 */
	protected function render_health_notice_assets() {
		$colors = $this->health_band_colors( (int) $this->get_health_score() );
		$nonce  = wp_create_nonce( 'thumbpress_dismiss_health_notice' );
		?>
		<style>
			#wpadminbar #wp-admin-bar-thumbpress-health-notice > .ab-item {
				background: <?php echo esc_attr( $colors['bg'] ); ?>;
				color: <?php echo esc_attr( $colors['text'] ); ?> !important;
				font-weight: 600;
			}
			#wpadminbar #wp-admin-bar-thumbpress-health-notice:hover > .ab-item {
				background: <?php echo esc_attr( $colors['bg'] ); ?>;
				color: <?php echo esc_attr( $colors['text'] ); ?> !important;
				opacity: 0.9;
			}
			#wpadminbar #wp-admin-bar-thumbpress-health-notice .thumbpress-health-text {
				font-weight: 700;
			}
			#wpadminbar #wp-admin-bar-thumbpress-health-notice .thumbpress-health-link {
				text-decoration: underline;
			}
			#wpadminbar #wp-admin-bar-thumbpress-health-notice .thumbpress-health-dismiss {
				margin-left: 8px;
				font-size: 16px;
				line-height: 1;
				opacity: 0.85;
				cursor: pointer;
			}
			#wpadminbar #wp-admin-bar-thumbpress-health-notice .thumbpress-health-dismiss:hover {
				opacity: 1;
			}
		</style>
		<script>
			( function() {
				document.addEventListener( 'click', function( e ) {
					var btn = e.target.closest( '#wp-admin-bar-thumbpress-health-notice .thumbpress-health-dismiss' );
					if ( ! btn ) {
						return;
					}
					e.preventDefault();
					e.stopPropagation();

					var node = document.getElementById( 'wp-admin-bar-thumbpress-health-notice' );
					if ( node ) {
						node.parentNode.removeChild( node );
					}

					var body = new URLSearchParams();
					body.append( 'action', 'thumbpress_dismiss_health_notice' );
					body.append( 'nonce', '<?php echo esc_js( $nonce ); ?>' );

					window.fetch( '<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>', {
						method: 'POST',
						credentials: 'same-origin',
						headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
						body: body.toString(),
					} );
				}, true );
			} )();
		</script>
		<?php
	}

	/**
	 * AJAX handler: persist dismissal of the Black Friday offer.
	 *
	 * @return void
	 */
	public function dismiss_offer() {
		check_ajax_referer( 'thumbpress_dismiss_offer', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'image-sizes' ) ), 403 );
		}

		update_option( $this->offer_dismiss_option(), 1 );

		wp_send_json_success();
	}

	/**
	 * AJAX handler: persist dismissal of the Media Health notice.
	 *
	 * @return void
	 */
	public function dismiss_health_notice() {
		check_ajax_referer( 'thumbpress_dismiss_health_notice', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'image-sizes' ) ), 403 );
		}

		update_option( self::HEALTH_NOTICE_DISMISSED_OPTION, 1 );

		wp_send_json_success();
	}

	public function render_toast() {
		echo '<div id="thumbpress-toast" class="thumbpress-toast" aria-live="polite"></div>';
	}

	public function show_fresh_install_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( isset( $_GET['page'] ) && 'thumbpress' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			update_option( 'thumbpress_fresh_install_notice_dismissed', 1 );
			return;
		}

		if ( get_option( 'thumbpress_fresh_install_notice_dismissed' ) ) {
			return;
		}

		// // Only for totally new users — no modules configured yet.
		// if ( get_option( 'thumbpress_modules' ) ) {
		// return;
		// }

		$dashboard_url = admin_url( 'admin.php?page=thumbpress#/setup' );
		?>
		<div class="notice notice-info" id="thumbpress-fresh-install-notice" style="padding: 12px 16px; position: relative;">
			<button type="button" class="notice-dismiss" id="thumbpress-fresh-install-dismiss">
				<span class="screen-reader-text"><?php esc_html_e( 'Dismiss this notice.', 'image-sizes' ); ?></span>
			</button>
			<p style="font-size: 14px; margin: 0 0 10px;">
				<strong><?php esc_html_e( 'ThumbPress is installed!', 'image-sizes' ); ?></strong><br>
				<?php esc_html_e( 'Find out how your images are doing. The checkup takes about a minute and changes nothing until you say so.', 'image-sizes' ); ?>
			</p>
			<p style="margin: 0;">
				<a href="<?php echo esc_url( $dashboard_url ); ?>" id="thumbpress-fresh-install-visit" class="button button-primary">
					<?php esc_html_e( 'Run your image checkup', 'image-sizes' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	public function add_assets() {
		wp_enqueue_style(
			'thumbpress-admin',
			THUMBPRESS_PLUGIN_URL . 'assets/admin/css/style.css',
			array(),
			THUMBPRESS_VERSION
		);

		$this->enqueue_script(
			'image-sizes_admin',
			THUMBPRESS_PLUGIN_URL . 'assets/admin/js/init.js'
		);

		$this->enqueue_script(
			'thumbpress-notices',
			THUMBPRESS_PLUGIN_URL . 'assets/admin/js/notices.js'
		);

		wp_localize_script(
			'thumbpress-notices',
			'thumbpressNoticesData',
			array(
				'optionUrl' => esc_url_raw( rest_url( 'thumbpress/v1/option' ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
			)
		);

		global $thumbpress_menus;

		$whats_new_items = Activator::whats_new_pending() ? Activator::whats_new_items() : array();

		$this->localize_script(
			'image-sizes_admin',
			'THUMBPRESS',
			array(
				'menus'              => $thumbpress_menus,
				'api_base'           => rest_url( 'thumbpress/v1' ),
				'nonce'              => wp_create_nonce( 'wp_rest' ),
				'assets_url'         => THUMBPRESS_ASSETS_URL,
				'pro_active'         => apply_filters( 'thumbpress_is_pro_active', defined( 'THUMBPRESS_PRO_VERSION' ) ),
				'pro_installed'      => defined( 'THUMBPRESS_PRO_VERSION' ),
				// The dashboard renders its own lines for Pro users; a Pro release that sees this skips its old cards.
				'dashboard_lines'    => true,
				// The site's own name, so the watermark preview shows what Pro would stamp by default.
				'site_name'          => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
				// The running release (the dashboard's cache key).
				'version'            => THUMBPRESS_VERSION,
				// The "What's new" popup: shown once per announced release, until dismissed.
				'show_whats_new'     => ! empty( $whats_new_items ),
				// The announced release, for the popup's title (a later patch still says "6.9").
				'whats_new_version'  => Activator::announced(),
				// Every item the site has not seen yet, from app/Config/whats-new.php.
				'whats_new_items'    => $whats_new_items,
				// The review prompt: due a while after install, until answered.
				'show_review'        => Review::pending(),
				// Pre-fills the feedback form's reply address; the admin can change it before sending.
				'review_email'       => (string) wp_get_current_user()->user_email,
				'is_new_user'        => ( false === get_option( 'thumbpress_modules', false ) ),
				// Promo campaign gate — the SPA reads server truth instead of computing
				// its own deadline, so pricing/popup flip off in sync with PHP.
				'promo_active'       => thumbpress_promo_active(),
				'promo_end'          => thumbpress_promo_end_timestamp(), // UTC Unix seconds.
'promo_phase'        => thumbpress_promo_phase(), // 'bfcm' | 'holiday' | ''.
'promo_phase_end'    => thumbpress_promo_phase_end_timestamp(), // UTC Unix seconds; the BFCM phase ends here.
				// The Pro page BFCM banner stays hidden for 7 days after it is dismissed.
				'bfcm_banner_hidden' => ( time() - (int) get_option( 'thumbpress_bfcm_banner_dismissed_at', 0 ) ) < 7 * DAY_IN_SECONDS,
				// BCP-47 locale tag for locale-aware number/size formatting in the SPA.
				'locale'             => str_replace( '_', '-', get_locale() ),
			)
		);
	}
}
