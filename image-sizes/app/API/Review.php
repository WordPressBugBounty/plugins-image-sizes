<?php
/**
 * The review prompt: when to ask after a run, what the site answered, and where feedback goes.
 */

namespace Codexpert\ThumbPress\API;

defined( 'ABSPATH' ) || exit;

use Codexpert\ThumbPress\ThumbPress;
use WP_Error;

class Review {

	/**
	 * { status, shown_count, last_shown_at, updated_at }
	 */
	const STATE_OPTION = 'thumbpress_review_state';

	/**
	 * Days the prompt stays quiet after it was shown, on any feature.
	 */
	const SNOOZE_DAYS = 14;

	const MAX_FEEDBACK_LENGTH = 2000;

	/**
	 * Statuses that end the prompt for good.
	 */
	const FINAL_STATUSES = array( 'reviewed', 'feedback_sent', 'dismissed' );

	/**
	 * Actions POST /review/state accepts.
	 */
	const ACTIONS = array( 'shown', 'never', 'reviewed' );

	/**
	 * Feature key => the feature name sent with feedback.
	 */
	const FEATURES = array(
		'webp'       => 'Convert to WebP',
		'thumbnails' => 'Regenerate Thumbnails',
		'compress'   => 'Compress Images',
		'avif'       => 'Convert to AVIF',
	);

	/**
	 * The state with every key present, so callers never test for a missing one.
	 *
	 * @return array
	 */
	public static function state() {
		$stored = get_option( self::STATE_OPTION, array() );

		return array_merge(
			array(
				'status'        => '',
				'shown_count'   => 0,
				'last_shown_at' => 0,
				'updated_at'    => 0,
			),
			is_array( $stored ) ? $stored : array()
		);
	}

	/**
	 * Whether the prompt may be shown: no final answer and SNOOZE_DAYS since the last show.
	 *
	 * @param int   $now   Current Unix time.
	 * @param array $state As returned by state().
	 * @return bool
	 */
	public static function is_due( $now, $state ) {
		if ( in_array( $state['status'], self::FINAL_STATUSES, true ) ) {
			return false;
		}

		return $now - (int) $state['last_shown_at'] >= self::SNOOZE_DAYS * DAY_IN_SECONDS;
	}

	/**
	 * Whether the prompt may be shown now. What else is on screen is the page's check, not this one.
	 *
	 * @return bool
	 */
	public static function pending() {
		return self::is_due( time(), self::state() );
	}

	/**
	 * Record a show or an answer. Only known actions are read; timestamps are set here, not by the browser.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function save_state( $request ) {
		$action = $request->get_param( 'action' );

		if ( ! in_array( $action, self::ACTIONS, true ) ) {
			return new WP_Error( 'thumbpress_review_action', __( 'Unknown action.', 'image-sizes' ), array( 'status' => 400 ) );
		}

		$state = self::state();
		$now   = time();

		if ( 'shown' === $action ) {
			// Counted as the card opens, so an ask the admin ignores still counts.
			if ( ! self::pending() ) {
				return rest_ensure_response( array( 'success' => true, 'show' => false ) );
			}

			++$state['shown_count'];
			$state['last_shown_at'] = $now;
		} elseif ( 'reviewed' === $action ) {
			$state['status'] = 'reviewed';
		} else {
			$state['status'] = 'dismissed';
		}

		$state['updated_at'] = $now;

		update_option( self::STATE_OPTION, $state, false );

		return rest_ensure_response( array( 'success' => true, 'show' => 'shown' === $action ) );
	}

	/**
	 * Send feedback to our CRM. Runs only from an explicit Send click; the sender's name, email,
	 * site URL, the message and the feature asked about are what leaves the site (disclosed in readme.txt).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function send_feedback( $request ) {
		$message = trim( sanitize_textarea_field( (string) $request->get_param( 'message' ) ) );
		$email   = sanitize_email( (string) $request->get_param( 'email' ) );
		$feature = (string) $request->get_param( 'feature' );

		if ( '' === $message ) {
			return new WP_Error( 'thumbpress_review_message', __( 'Please write a few words first.', 'image-sizes' ), array( 'status' => 400 ) );
		}

		if ( ! is_email( $email ) ) {
			return new WP_Error( 'thumbpress_review_email', __( 'Please enter a valid email so we can reply.', 'image-sizes' ), array( 'status' => 400 ) );
		}

		$plugin = ThumbPress::instance();
		$hash   = (string) $plugin->get_plugin( 'hash_survey', '' );
		$server = (string) $plugin->get_plugin( 'server', '' );
		$url    = apply_filters(
			'thumbpress_feedback_endpoint',
			'' !== $hash && '' !== $server ? "{$server}/?fluentcrm=1&route=contact&hash={$hash}" : ''
		);

		if ( ! $url ) {
			return new WP_Error( 'thumbpress_review_endpoint', __( 'Feedback could not be sent right now.', 'image-sizes' ), array( 'status' => 500 ) );
		}

		$user     = wp_get_current_user();
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 15,
				'body'    => array(
					'first_name' => $user->first_name,
					'last_name'  => $user->last_name,
					'email'      => $email,
					'plugin'     => 'image-sizes',
					'site_url'   => site_url( '/' ),
					'feedback'   => mb_substr( $message, 0, self::MAX_FEEDBACK_LENGTH ),
					'feature'    => array_key_exists( $feature, self::FEATURES ) ? self::FEATURES[ $feature ] : '',
				),
			)
		);

		if ( is_wp_error( $response ) || (int) wp_remote_retrieve_response_code( $response ) >= 400 ) {
			return new WP_Error( 'thumbpress_review_send', __( 'Feedback could not be sent right now. Please try again.', 'image-sizes' ), array( 'status' => 502 ) );
		}

		$state               = self::state();
		$state['status']     = 'feedback_sent';
		$state['updated_at'] = time();

		update_option( self::STATE_OPTION, $state, false );

		return rest_ensure_response( array( 'success' => true ) );
	}
}
