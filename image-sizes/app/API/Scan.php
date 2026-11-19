<?php
/**
 * The library scan: started only by an explicit request, run by Action Scheduler.
 */

namespace Codexpert\ThumbPress\API;

defined( 'ABSPATH' ) || exit;

use Codexpert\ThumbPress\Controllers\Common\Init;
use Codexpert\ThumbPress\Controllers\Common\Usage_Scan;
use Codexpert\ThumbPress\Models\Hash_Index;
use Codexpert\ThumbPress\Traits\Rest;

class Scan {

	use Rest;

	const ACTION = 'thumbpress_generate_image_hashes';

	/**
	 * At most one runner wake-up per this many seconds, however often the screen polls.
	 */
	const NUDGE_INTERVAL = 10;
	const NUDGE_LOCK     = 'thumbpress_scan_nudged';

	/**
	 * Seconds a due batch may wait for Action Scheduler before the open scan page runs it itself.
	 */
	const STALL_AFTER = 30;

	/**
	 * Set once the page has had to run a batch, so it runs the rest without waiting and says so.
	 */
	const FOREGROUND_OPTION = 'thumbpress_scan_foreground';

	/**
	 * Begin a scan, discarding whatever a previous run left behind.
	 */
	public function start() {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return $this->response_error( array( 'message' => __( 'Action Scheduler is unavailable, so a background scan cannot be started.', 'image-sizes' ) ) );
		}

		// The installer only runs on a version change, so the tables may not exist yet.
		Hash_Index::install();

		as_unschedule_all_actions( self::ACTION );
		delete_option( Init::CANCEL_OPTION );
		Usage_Scan::abort();

		update_option( 'thumbpress_scan_total', $this->total_images() );
		update_option( 'thumbpress_scan_processed', 0 );
		delete_option( 'thumbpress_scan_completed_at' );
		delete_option( self::FOREGROUND_OPTION );

		Hash_Index::mark_stale();

		// The walk re-sets this when it finishes; until then the duplicate group-by would under-count.
		delete_option( 'thumbpress_hashes_generated' );

		as_schedule_single_action( wp_date( 'U' ) - 10, self::ACTION, array( 'offset' => 0 ) );

		// Read before waking the runner, which can finish the batch first and leave this request a stale "not ready" for a scan that is done.
		$state = $this->state();

		$this->nudge();

		return $this->response_success( $state );
	}

	/**
	 * Where the current scan has got to.
	 */
	public function progress() {
		$state = $this->state();
		$ran   = false;

		if ( $state['is_running'] || $state['usage_active'] ) {
			$this->nudge();

			$recovered = $this->recover_dead_batches();
			$ran       = $this->run_stalled_batch( self::ACTION ) || $this->run_stalled_batch( Usage_Scan::ACTION );

			if ( $recovered || $ran ) {
				$state = $this->state();
			}
		}

		// The page reloads its numbers when a batch it ran here finished a job.
		$state['ran'] = $ran;

		return $this->response_success( $state );
	}

	/**
	 * Stop a running scan; the flag is set first so an executing batch stops too.
	 */
	public function cancel() {
		update_option( Init::CANCEL_OPTION, true );

		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::ACTION );

			// A batch whose runner died stays in progress, which would keep the scan running after a cancel.
			foreach ( array( self::ACTION, Usage_Scan::ACTION ) as $hook ) {
				foreach ( $this->find( $hook, \ActionScheduler_Store::STATUS_RUNNING ) as $action_id ) {
					\ActionScheduler::store()->cancel_action( $action_id );
				}
			}
		}

		Usage_Scan::abort();

		return $this->response_success( $this->state() );
	}

	/**
	 * Wake Action Scheduler's runner so the scan starts now, not on the next WP-Cron tick.
	 *
	 * Action Scheduler dispatches its runner only on the shutdown of an admin page load, and
	 * sets a 60s lock there even when nothing is due. The scan screens poll over REST, which
	 * never dispatches, so a scan started just after the page loaded waited a minute or more.
	 * The runner's own allow() still applies: nothing due, or a batch already running, sends nothing.
	 */
	private function nudge() {
		if ( ! class_exists( 'ActionScheduler_AsyncRequest_QueueRunner' ) || get_transient( self::NUDGE_LOCK ) ) {
			return;
		}

		set_transient( self::NUDGE_LOCK, 1, self::NUDGE_INTERVAL );

		( new \ActionScheduler_AsyncRequest_QueueRunner( \ActionScheduler::store() ) )->maybe_dispatch();
	}

	/**
	 * Run the queued batch in this request when Action Scheduler has left it waiting, as on hosts that block loopback requests.
	 *
	 * @param string $hook The scan's hook or the usage pass's.
	 * @return bool Whether a batch ran.
	 */
	private function run_stalled_batch( $hook ) {
		$due  = as_next_scheduled_action( $hook );
		$wait = get_option( self::FOREGROUND_OPTION ) ? 0 : self::STALL_AFTER;

		// True means a runner is executing it; a pending batch is a timestamp.
		if ( ! is_int( $due ) || $due > time() - $wait ) {
			return false;
		}

		$store = \ActionScheduler::store();
		$claim = $store->stake_claim( 1, null, array( $hook ) );

		if ( ! $claim->get_actions() ) {
			$store->release_claim( $claim );
			return false;
		}

		// Set before the batch, so the page says it is doing the work even if the host kills this request.
		update_option( self::FOREGROUND_OPTION, true );

		\ActionScheduler_Compatibility::raise_memory_limit();
		\ActionScheduler_Compatibility::raise_time_limit( (int) apply_filters( 'action_scheduler_queue_runner_time_limit', 30 ) );
		ignore_user_abort( true );

		$monitor = new \ActionScheduler_FatalErrorMonitor( $store );
		$monitor->attach( $claim );

		foreach ( $claim->get_actions() as $action_id ) {
			\ActionScheduler::runner()->process_action( $action_id, 'ThumbPress scan page' );
		}

		$store->release_claim( $claim );
		$monitor->detach();

		return true;
	}

	/**
	 * Release scan and usage batches whose runner died, which a host that runs no Action Scheduler never cleans up.
	 *
	 * @return bool Whether one was released.
	 */
	private function recover_dead_batches() {
		$store   = \ActionScheduler::store();
		$found   = false;
		$timeout = (int) apply_filters( 'action_scheduler_timeout_period', 300 );
		$failure = (int) apply_filters( 'action_scheduler_failure_period', 300 );

		// The same cut-offs and hooks as Action Scheduler's own cleaner, limited to these two jobs.
		foreach ( array( self::ACTION, Usage_Scan::ACTION ) as $hook ) {
			foreach ( $timeout < 0 ? array() : $this->find( $hook, \ActionScheduler_Store::STATUS_PENDING, $timeout, true ) as $action_id ) {
				$store->unclaim_action( $action_id );
				do_action( 'action_scheduler_reset_action', $action_id );
				$found = true;
			}

			foreach ( $failure < 0 ? array() : $this->find( $hook, \ActionScheduler_Store::STATUS_RUNNING, $failure ) as $action_id ) {
				$store->mark_failure( $action_id );
				do_action( 'action_scheduler_failed_action', $action_id, $failure );
				$found = true;
			}
		}

		return $found;
	}

	/**
	 * Actions of one job in one status, optionally only those untouched for at least $idle seconds.
	 *
	 * @param string    $hook    Job hook.
	 * @param string    $status  Action Scheduler status.
	 * @param int|null  $idle    Seconds since the last attempt or claim.
	 * @param bool|null $claimed Only claimed (true) or unclaimed (false) actions.
	 * @return int[]
	 */
	private function find( $hook, $status, $idle = null, $claimed = null ) {
		$query = array(
			'hook'     => $hook,
			'status'   => $status,
			'claimed'  => $claimed,
			'per_page' => 20,
			'orderby'  => 'none',
		);

		if ( null !== $idle ) {
			$query['modified']         = as_get_datetime_object( $idle . ' seconds ago' );
			$query['modified_compare'] = '<=';
		}

		return \ActionScheduler::store()->query_actions( $query );
	}

	/**
	 * Why the latest scan batch failed, from Action Scheduler's log, or '' when it did not.
	 *
	 * @return string
	 */
	private function last_failure() {
		if ( ! class_exists( 'ActionScheduler' ) ) {
			return '';
		}

		$store  = \ActionScheduler::store();
		$latest = $store->query_actions(
			array(
				'hook'     => self::ACTION,
				'orderby'  => 'action_id',
				'order'    => 'DESC',
				'per_page' => 1,
			)
		);

		if ( ! $latest || \ActionScheduler_Store::STATUS_FAILED !== $store->get_status( $latest[0] ) ) {
			return '';
		}

		$logs = \ActionScheduler_Logger::instance()->get_logs( $latest[0] );
		$last = end( $logs );

		return $last ? $last->get_message() : __( 'Unknown error', 'image-sizes' );
	}

	/**
	 * @return array
	 */
	private function state() {
		$total     = (int) get_option( 'thumbpress_scan_total', 0 );
		$processed = (int) get_option( 'thumbpress_scan_processed', 0 );
		$running   = function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( self::ACTION );
		$error     = $running || Hash_Index::is_ready() || get_option( Init::CANCEL_OPTION ) ? '' : $this->last_failure();

		return array(
			'is_running'   => $running,
			'is_ready'     => Hash_Index::is_ready(),
			'total'        => $total,
			'processed'    => min( $processed, $total ),
			'percent'      => $total > 0 ? min( 100, (int) floor( $processed / $total * 100 ) ) : 0,
			'indexed'      => Hash_Index::is_ready() ? Hash_Index::indexed_count() : 0,
			'completed_at' => (int) get_option( 'thumbpress_scan_completed_at', 0 ),
			'foreground'   => (bool) get_option( self::FOREGROUND_OPTION, false ),
			'failed'       => '' !== $error,
			'error'        => $error,
			'usage_active' => function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( Usage_Scan::ACTION ),
		);
	}

	/**
	 * @return int
	 */
	private function total_images() {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts}
				 WHERE post_type = 'attachment' AND post_mime_type LIKE %s AND post_status != 'trash'",
				'image/%'
			)
		);
	}
}
