<?php
namespace Codexpert\ThumbPress\Controllers\Common;

defined( 'ABSPATH' ) || exit;

use Codexpert\ThumbPress\Helpers\Utility;
use Codexpert\ThumbPress\Abstracts\Image_Converter;

class Convert_Webp extends Image_Converter {

	/**
	 * Keyset cursor the watchdog resumes a stalled background conversion from.
	 */
	const LAST_ID_OPTION = 'thumbpress_convert_last_id';

	/**
	 * Source formats the active background conversion was started with.
	 */
	const FORMATS_OPTION = 'thumbpress_convert_active_formats';

	/**
	 * Attachment the current batch is working on, so a run that kills the process can step past it.
	 */
	const INFLIGHT_OPTION = 'thumbpress_convert_inflight';

	/**
	 * The in-flight attachment's pre-conversion metadata, so a killed batch can put it back.
	 */
	const INFLIGHT_STATE_OPTION = 'thumbpress_convert_inflight_state';

	/**
	 * Stored-URL rewrites not yet flushed, so a killed batch cannot lose them.
	 */
	const PENDING_REWRITES_OPTION = 'thumbpress_convert_pending_rewrites';

	/**
	 * Seconds a batch may spend before yielding, half of Action Scheduler's 30s default.
	 */
	const BATCH_TIME_BUDGET = 15;

	/**
	 * Token of the background run in progress; a batch carrying another token stops.
	 */
	const RUN_OPTION = 'thumbpress_convert_run';

	/**
	 * Token of the run the current batch belongs to.
	 *
	 * @var string
	 */
	private $run = '';

	protected function get_config() {
		return array(
			'format'              => 'webp',
			'on_upload_option'    => 'thumbpress_webp_on_upload',
			'single_option'       => 'thumbpress_single_image_convert',
			'script_handle'       => 'thumbpress-convert-single',
			'script_file'         => 'convert-single-webp.js',
			'button_id'           => 'thumbpress-convert-image',
			'button_field'        => 'thumbpress_convert_image',
			'button_label'        => __( 'Convert to WebP', 'image-sizes' ),
			'button_icon'         => '<svg width="16" height="16" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M16.9939 6.30274C16.9947 6.28891 16.9947 6.27505 16.9939 6.26122C16.9845 6.21121 16.9589 6.16546 16.9209 6.1307L13.2687 2.57119C13.233 2.53409 13.1861 2.50914 13.1348 2.5H6.34783C6.1088 2.49995 5.87929 2.59126 5.70858 2.75432C5.53786 2.91737 5.43956 3.13917 5.43478 3.37208V10.1945H3.91304C3.67089 10.1945 3.43865 10.2882 3.26742 10.4551C3.0962 10.622 3 10.8483 3 11.0844V15.2371C3 15.4731 3.0962 15.6995 3.26742 15.8664C3.43865 16.0332 3.67089 16.127 3.91304 16.127H5.43478V17.6101C5.43478 17.8461 5.53098 18.0725 5.70221 18.2394C5.87344 18.4062 6.10567 18.5 6.34783 18.5H16.087C16.3291 18.5 16.5613 18.4062 16.7326 18.2394C16.9038 18.0725 17 17.8461 17 17.6101V6.33834C17 6.33834 16.9939 6.33834 16.9939 6.30274ZM15.9591 6.04171H13.3478V3.49666L15.9591 6.04171ZM3.6087 15.2371V11.0844C3.6087 11.0057 3.64076 10.9302 3.69784 10.8746C3.75491 10.819 3.83233 10.7877 3.91304 10.7877H13.6522C13.7329 10.7877 13.8103 10.819 13.8674 10.8746C13.9245 10.9302 13.9565 11.0057 13.9565 11.0844V15.2371C13.9565 15.3158 13.9245 15.3912 13.8674 15.4469C13.8103 15.5025 13.7329 15.5337 13.6522 15.5337H3.91304C3.83233 15.5337 3.75491 15.5025 3.69784 15.4469C3.64076 15.3912 3.6087 15.3158 3.6087 15.2371ZM16.087 17.9067H6.34783C6.26711 17.9067 6.1897 17.8755 6.13262 17.8199C6.07554 17.7642 6.04348 17.6888 6.04348 17.6101V16.127H13.6522C13.8943 16.127 14.1266 16.0332 14.2978 15.8664C14.469 15.6995 14.5652 15.4731 14.5652 15.2371V11.0844C14.5652 10.8483 14.469 10.622 14.2978 10.4551C14.1266 10.2882 13.8943 10.1945 13.6522 10.1945H6.04348V3.37208C6.04348 3.29341 6.07554 3.21796 6.13262 3.16233C6.1897 3.10671 6.26711 3.07545 6.34783 3.07545H12.7391V6.33834C12.7391 6.41701 12.7712 6.49246 12.8283 6.54809C12.8853 6.60371 12.9628 6.63496 13.0435 6.63496H16.3913V17.6101C16.3913 17.6888 16.3592 17.7642 16.3022 17.8199C16.2451 17.8755 16.1677 17.9067 16.087 17.9067ZM10.913 4.55858C10.913 4.63725 10.881 4.7127 10.8239 4.76833C10.7668 4.82396 10.6894 4.85521 10.6087 4.85521H6.95652C6.8758 4.85521 6.79839 4.82396 6.74131 4.76833C6.68424 4.7127 6.65217 4.63725 6.65217 4.55858C6.65217 4.47991 6.68424 4.40447 6.74131 4.34884C6.79839 4.29321 6.8758 4.26196 6.95652 4.26196H10.6087C10.6894 4.26196 10.7668 4.29321 10.8239 4.34884C10.881 4.40447 10.913 4.47991 10.913 4.55858ZM10.3043 6.33834C10.3043 6.41701 10.2723 6.49246 10.2152 6.54809C10.1581 6.60371 10.0807 6.63496 10 6.63496H6.95652C6.8758 6.63496 6.79839 6.60371 6.74131 6.54809C6.68424 6.49246 6.65217 6.41701 6.65217 6.33834C6.65217 6.25967 6.68424 6.18422 6.74131 6.12859C6.79839 6.07296 6.8758 6.04171 6.95652 6.04171H10C10.0807 6.04171 10.1581 6.07296 10.2152 6.12859C10.2723 6.18422 10.3043 6.25967 10.3043 6.33834ZM9.08696 8.11809C9.08696 8.19676 9.05489 8.27221 8.99782 8.32784C8.94074 8.38347 8.86333 8.41472 8.78261 8.41472H6.95652C6.8758 8.41472 6.79839 8.38347 6.74131 8.32784C6.68424 8.27221 6.65217 8.19676 6.65217 8.11809C6.65217 8.03942 6.68424 7.96398 6.74131 7.90835C6.79839 7.85272 6.8758 7.82147 6.95652 7.82147H8.78261C8.86333 7.82147 8.94074 7.85272 8.99782 7.90835C9.05489 7.96398 9.08696 8.03942 9.08696 8.11809ZM5.73913 14.5964C5.66866 14.5976 5.60005 14.5744 5.54545 14.5309C5.49085 14.4875 5.4538 14.4266 5.44087 14.3591L5.27043 13.5345L5.13043 14.3591C5.1164 14.4261 5.07905 14.4863 5.0247 14.5296C4.97035 14.5728 4.90234 14.5964 4.83217 14.5964C4.76171 14.5976 4.69309 14.5744 4.63849 14.5309C4.5839 14.4875 4.54685 14.4266 4.53391 14.3591L4.06522 12.081C4.05722 12.0428 4.05701 12.0035 4.06461 11.9653C4.07221 11.927 4.08747 11.8906 4.10951 11.8581C4.13156 11.8256 4.15996 11.7976 4.19309 11.7758C4.22622 11.754 4.26344 11.7388 4.30261 11.731C4.34183 11.7224 4.38245 11.7215 4.422 11.7286C4.46156 11.7357 4.49925 11.7504 4.53279 11.772C4.56634 11.7937 4.59506 11.8217 4.61722 11.8544C4.63938 11.8871 4.65452 11.9238 4.66174 11.9624L4.83217 12.787L5.00261 11.9624C5.01554 11.8948 5.05259 11.834 5.10719 11.7905C5.16179 11.7471 5.2304 11.7239 5.30087 11.7251C5.37103 11.7251 5.43904 11.7487 5.49339 11.7919C5.54775 11.8351 5.5851 11.8954 5.59913 11.9624L5.73913 12.787L5.90348 11.9624C5.91147 11.9234 5.92726 11.8864 5.94994 11.8534C5.97262 11.8204 6.00175 11.792 6.03566 11.77C6.06957 11.748 6.10761 11.7327 6.14759 11.7249C6.18758 11.7172 6.22873 11.7173 6.2687 11.7251C6.30866 11.7329 6.34666 11.7482 6.38053 11.7703C6.4144 11.7925 6.44346 11.8208 6.46607 11.8539C6.48868 11.8869 6.50439 11.924 6.5123 11.963C6.52021 12.002 6.52017 12.0421 6.51217 12.081L6.04348 14.3591C6.02818 14.4266 5.98965 14.4869 5.93428 14.5301C5.87891 14.5733 5.81004 14.5967 5.73913 14.5964ZM6.83478 14.2998V12.0217C6.83478 11.943 6.86685 11.8676 6.92392 11.8119C6.981 11.7563 7.05841 11.7251 7.13913 11.7251H8.54522C8.62594 11.7251 8.70335 11.7563 8.76042 11.8119C8.8175 11.8676 8.84956 11.943 8.84956 12.0217C8.84956 12.1004 8.8175 12.1758 8.76042 12.2314C8.70335 12.2871 8.62594 12.3183 8.54522 12.3183H7.44957V12.8641H8.5513C8.63202 12.8641 8.70943 12.8954 8.76651 12.951C8.82359 13.0066 8.85565 13.0821 8.85565 13.1607C8.85565 13.2394 8.82359 13.3149 8.76651 13.3705C8.70943 13.4261 8.63202 13.4574 8.5513 13.4574H7.44957V14.0032H8.5513C8.63202 14.0032 8.70943 14.0344 8.76651 14.09C8.82359 14.1457 8.85565 14.2211 8.85565 14.2998C8.85565 14.3784 8.82359 14.4539 8.76651 14.5095C8.70943 14.5652 8.63202 14.5964 8.5513 14.5964H7.14522C7.0645 14.5964 6.98709 14.5652 6.93001 14.5095C6.87293 14.4539 6.84087 14.3784 6.84087 14.2998H6.83478ZM9.47652 14.5964H10.3043C10.4231 14.5996 10.5413 14.5795 10.6519 14.5374C10.7626 14.4953 10.8634 14.432 10.9485 14.3513C11.0337 14.2705 11.1013 14.174 11.1475 14.0673C11.1937 13.9606 11.2174 13.846 11.2174 13.7303C11.2222 13.5129 11.1442 13.3015 10.9983 13.137C11.1442 12.9725 11.2222 12.7611 11.2174 12.5438C11.2174 12.314 11.1238 12.0937 10.9571 11.9313C10.7904 11.7689 10.5644 11.6776 10.3287 11.6776H9.48261C9.40189 11.6776 9.32448 11.7089 9.2674 11.7645C9.21033 11.8201 9.17826 11.8956 9.17826 11.9742V14.2523C9.17115 14.2951 9.17372 14.3388 9.1858 14.3804C9.19788 14.4221 9.21916 14.4607 9.24817 14.4935C9.27717 14.5263 9.31319 14.5525 9.35369 14.5703C9.39419 14.588 9.43819 14.597 9.48261 14.5964H9.47652ZM9.78087 12.3183H10.2983C10.3725 12.3183 10.4437 12.3471 10.4963 12.3982C10.5488 12.4494 10.5783 12.5188 10.5783 12.5912C10.5783 12.6636 10.5488 12.733 10.4963 12.7842C10.4437 12.8354 10.3725 12.8641 10.2983 12.8641H9.78087V12.3183ZM9.78087 13.4574H10.2983C10.3725 13.4574 10.4437 13.4861 10.4963 13.5373C10.5488 13.5885 10.5783 13.6579 10.5783 13.7303C10.5783 13.8026 10.5488 13.872 10.4963 13.9232C10.4437 13.9744 10.3725 14.0032 10.2983 14.0032H9.78087V13.4574ZM11.8261 14.5964C11.9068 14.5964 11.9842 14.5652 12.0413 14.5095C12.0984 14.4539 12.1304 14.3784 12.1304 14.2998V13.7065H12.5322C12.7985 13.7065 13.054 13.6034 13.2424 13.4198C13.4307 13.2362 13.5365 12.9873 13.5365 12.7277C13.5365 12.468 13.4307 12.2191 13.2424 12.0355C13.054 11.8519 12.7985 11.7488 12.5322 11.7488H11.8261C11.7454 11.7488 11.668 11.78 11.6109 11.8357C11.5538 11.8913 11.5217 11.9668 11.5217 12.0454V14.3235C11.5279 14.398 11.5626 14.4675 11.6191 14.5181C11.6755 14.5687 11.7494 14.5966 11.8261 14.5964ZM12.1304 12.3183H12.5322C12.6371 12.3183 12.7377 12.3589 12.8119 12.4313C12.8861 12.5036 12.9278 12.6017 12.9278 12.7039C12.9278 12.8062 12.8861 12.9043 12.8119 12.9766C12.7377 13.0489 12.6371 13.0895 12.5322 13.0895H12.1304V12.3183Z" fill="currentColor"/></svg>',
			'already_message'     => __( 'This image is already a WebP file.', 'image-sizes' ),
			/* translators: %s: underlying image-editor error message */
			'save_failed_message' => __( 'Could not write the WebP file (%s).', 'image-sizes' ),
			'unsupported_message' => __( 'The server image library could not produce a WebP file (WebP output is not supported here).', 'image-sizes' ),
			'requires_php8'       => false,
		);
	}

	public function __construct() {
		parent::__construct();
		$this->action( 'thumbpress_convert_all_image', array( $this, 'convert_all_image' ), 10, 3 );
		$this->action( 'admin_init', array( $this, 'rearm_stalled_conversion' ) );
	}

	/**
	 * Re-arm a background conversion whose batch died before scheduling its successor (#469).
	 */
	public function rearm_stalled_conversion() {
		if ( ! (int) get_option( 'thumbpress_now_convert_background_total_images', 0 ) ) {
			return;
		}

		if ( get_option( 'thumbpress_webp_cancelled', false ) ) {
			return;
		}

		if ( (float) get_option( 'thumbpress_convert_progress', 0 ) >= 100 ) {
			return;
		}

		$formats = get_option( self::FORMATS_OPTION, array() );
		if ( empty( $formats ) || ! is_array( $formats ) ) {
			return;
		}

		Utility::rearm_batch(
			'thumbpress_convert_all_image',
			array(
				'last_id'      => (int) get_option( self::LAST_ID_OPTION, 0 ),
				'file_formats' => $formats,
				'run'          => (string) get_option( self::RUN_OPTION, '' ),
			)
		);
	}

	/**
	 * Clear WebP stat caches after a successful on-upload conversion.
	 */
	protected function after_upload_convert() {
		$this->clear_caches();
	}

	public function clear_webp_caches() {
		$this->clear_caches();
	}

	public function get_image_mime_types_for_webp( $formats ) {
		return $this->get_image_mime_types( $formats );
	}

	public function convert_image_to_webp( $source ) {
		return $this->convert_image( $source );
	}

	public function convert_all_image( $last_id = 0, $file_formats = array( 'jpeg', 'png', 'jpg' ), $run = '' ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		global $wpdb;

		$last_id           = absint( $last_id );
		$image_types       = $this->get_image_mime_types_for_webp( $file_formats );
		$limit             = (int) get_option( 'thumbpress_convert_img_val', 100 );
		$total_attachments = (int) get_option( 'thumbpress_now_convert_background_total_images' );
		$processed_count = (int) get_option( 'thumbpress_convert_total_processed', 0 );
		$converted_count   = (int) get_option( 'thumbpress_convert_total_converted', 0 );
		$space_saved       = (int) get_option( 'thumbpress_convert_space_saved', 0 );

		$this->run = (string) $run;

		if ( ! $total_attachments || $this->run_replaced() ) {
			return;
		}

		$this->recover_interrupted();

		$mime_in = "'" . implode( "','", array_map( 'esc_sql', $image_types ) ) . "'";

		// Cursor pagination by ID: converted images change mime and drop out of the
		// filter, but we never look back, so each attachment is visited exactly once.
		$query = $wpdb->prepare(
			"
			SELECT ID
			FROM {$wpdb->posts}
			WHERE post_type = 'attachment'
			AND post_mime_type IN ($mime_in)
			AND post_status != 'trash'
			AND ID > %d
			ORDER BY ID ASC
			LIMIT %d
		",
			$last_id,
			$limit
		);

		$attachments = $wpdb->get_results( $query );

		// No more rows — we've reached the end of the set. Mark complete.
		if ( empty( $attachments ) ) {
			update_option( 'thumbpress_convert_progress', 100 );
			update_option( 'thumbpress_convert_last_completed_time', wp_date( 'U' ) );
			delete_option( self::INFLIGHT_OPTION );
			$this->clear_webp_caches();
			// After completion, so a flush that dies cannot keep the watchdog re-arming this page.
			Utility::replace_attachment_urls_batch( (array) get_option( self::PENDING_REWRITES_OPTION, array() ) );
			delete_option( self::PENDING_REWRITES_OPTION );
			return;
		}

		$batch_saved     = 0;
		$batch_grown     = 0;
		$batch_not_found = 0;
		$batch_failed    = 0;
		$batch_converted = 0;
		$new_last_id     = $last_id;
		$url_rewrites    = (array) get_option( self::PENDING_REWRITES_OPTION, array() );
		$done            = 0;
		$started         = microtime( true );
		$inflight        = (int) get_option( self::INFLIGHT_OPTION, 0 );
		$prev_not_found  = (int) get_option( 'thumbpress_webp_total_not_found', 0 );
		$prev_failed     = (int) get_option( 'thumbpress_convert_total_failed', 0 );
		$prev_skipped    = (int) get_option( 'thumbpress_convert_total_skipped', 0 );
		$batch_skipped   = 0;

		foreach ( $attachments as $attachment ) {
			if ( $this->run_replaced() ) {
				break;
			}

			$img_id      = (int) $attachment->ID;
			$new_last_id = $img_id;

			// A marker left from the previous run means this image killed it — count it failed and move past.
			if ( $inflight && $img_id === $inflight ) {
				$inflight = 0;
				$batch_failed++;
				++$done;
				$this->persist( $processed_count + $done, $converted_count + $batch_converted, $space_saved, $prev_not_found + $batch_not_found, $prev_failed + $batch_failed, $new_last_id, $total_attachments );
				continue;
			}

			update_option( self::INFLIGHT_OPTION, $img_id );
			++$done;

			$main_img    = get_attached_file( $img_id );

			if ( ! $main_img || ! file_exists( $main_img ) ) {
				$batch_not_found++;
				$this->persist( $processed_count + $done, $converted_count + $batch_converted, $space_saved, $prev_not_found + $batch_not_found, $prev_failed + $batch_failed, $new_last_id, $total_attachments );
				continue;
			}

			$attached_file = $main_img;
			$original      = wp_get_original_image_path( $img_id );
			if ( $original && pathinfo( $attached_file, PATHINFO_FILENAME ) === pathinfo( $original, PATHINFO_FILENAME ) . '-scaled' ) {
				$main_img = $original;
			}

			if ( ! file_exists( $main_img ) ) {
				$batch_not_found++;
				$this->persist( $processed_count + $done, $converted_count + $batch_converted, $space_saved, $prev_not_found + $batch_not_found, $prev_failed + $batch_failed, $new_last_id, $total_attachments );
				continue;
			}

			$old_metadata = wp_get_attachment_metadata( $img_id );
			$thumb_dir    = dirname( $main_img ) . DIRECTORY_SEPARATOR;

			// Calculate old total size before conversion.
			$old_size = file_exists( $main_img ) ? filesize( $main_img ) : 0;
			if ( ! empty( $old_metadata['sizes'] ) ) {
				foreach ( $old_metadata['sizes'] as $thumb ) {
					$thumb_path = $thumb_dir . $thumb['file'];
					if ( file_exists( $thumb_path ) ) {
						$old_size += filesize( $thumb_path );
					}
				}
			}

			$webp_file_path = $this->convert_image_to_webp( $main_img );

			if ( is_wp_error( $webp_file_path ) ) {
				// Genuine conversion failure (unsupported/decode/memory) — tracked separately
				// from missing source files so the UI can show a distinct "Failed" count.
				$batch_failed++;
				$this->persist( $processed_count + $done, $converted_count + $batch_converted, $space_saved, $prev_not_found + $batch_not_found, $prev_failed + $batch_failed, $new_last_id, $total_attachments );
				continue;
			}

			$old_file = get_post_meta( $img_id, '_wp_attached_file', true );
			update_option(
				self::INFLIGHT_STATE_OPTION,
				array(
					'id'   => $img_id,
					'file' => $old_file,
					'meta' => $old_metadata,
					'webp' => $webp_file_path,
				),
				false
			);

			$webp_metadata = wp_generate_attachment_metadata( $img_id, $webp_file_path );

			// Metadata generation failed — roll back. Delete the WebP we just created so a retry
			// doesn't collide into a -1 copy and orphan this one, and leave the original attachment
			// + its files untouched. Deleting the old files now would strand the DB on metadata that
			// still references them (blank thumbnails, "media still says jpeg").
			if ( ! $webp_metadata || is_wp_error( $webp_metadata ) ) {
				$this->restore_attachment( $img_id, $old_metadata, $old_file, $webp_file_path );
				if ( file_exists( $webp_file_path ) ) {
					wp_delete_file( $webp_file_path );
				}
				$batch_failed++;
				$this->persist( $processed_count + $done, $converted_count + $batch_converted, $space_saved, $prev_not_found + $batch_not_found, $prev_failed + $batch_failed, $new_last_id, $total_attachments );
				continue;
			}

			// A converted set that is not smaller than the original is a loss: keep the original and drop
			// the new files. The attachment is left exactly as it was (#582).
			$webp_files = array( $webp_file_path );
			foreach ( ( $webp_metadata['sizes'] ?? array() ) as $webp_thumb ) {
				$webp_files[] = $thumb_dir . $webp_thumb['file'];
			}
			$webp_files = array_diff( array_unique( $webp_files ), array( $main_img ) );
			if ( array_sum( array_map( 'filesize', array_filter( $webp_files, 'file_exists' ) ) ) >= $old_size ) {
				if ( ! empty( $webp_metadata['file'] ) ) {
					$webp_files[] = wp_get_upload_dir()['basedir'] . DIRECTORY_SEPARATOR . $webp_metadata['file'];
				}
				// Generating the sizes already saved the new metadata; put the original's back.
				wp_update_attachment_metadata( $img_id, $old_metadata );
				if ( ! empty( $old_metadata['file'] ) ) {
					update_post_meta( $img_id, '_wp_attached_file', $old_metadata['file'] );
				}
				array_map( 'wp_delete_file', array_diff( $webp_files, array( $main_img ) ) );
				update_option( 'thumbpress_convert_total_skipped', $prev_skipped + ++$batch_skipped );
				$this->persist( $processed_count + $done, $converted_count + $batch_converted, $space_saved, $prev_not_found + $batch_not_found, $prev_failed + $batch_failed, $new_last_id, $total_attachments );
				continue;
			}

			wp_update_attachment_metadata( $img_id, $webp_metadata );

			// Keep _wp_attached_file aligned with metadata['file']. For big images WP scales the
			// converted file and points the attachment at the -scaled copy; forcing the non-scaled
			// path here would orphan the -scaled file on delete and serve the full-size image.
			if ( ! empty( $webp_metadata['file'] ) ) {
				update_post_meta( $img_id, '_wp_attached_file', $webp_metadata['file'] );
			} else {
				update_attached_file( $img_id, $webp_file_path );
			}
			wp_update_post(
				array(
					'ID'             => $img_id,
					'post_mime_type' => 'image/webp',
					'guid'           => wp_get_attachment_url( $img_id ),
				)
			);
			delete_option( self::INFLIGHT_STATE_OPTION );

			// A WPML/Polylang duplicate attachment can point at the same files; deleting them would break it (#539).
			global $wpdb;
			$shared_rel = _wp_relative_upload_path( $main_img );
			$shared = (bool) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value IN ( %s, %s ) AND post_id <> %d LIMIT 1",
					$shared_rel,
					_wp_relative_upload_path( $attached_file ),
					$img_id
				)
			);

			// Delete old files only AFTER the DB points at the new WebP. If the request is
			// interrupted during metadata generation above, the original survives and the DB
			// still resolves it — instead of a webp on disk with the attachment stuck on jpeg.
			foreach ( ( $old_metadata['sizes'] ?? array() ) as $size_name => $size_data ) {
				if ( $shared || 'image/svg+xml' === $size_data['mime-type'] ) {
					continue;
				}
				wp_delete_file( $thumb_dir . $size_data['file'] );
			}
			if ( ! $shared && file_exists( $main_img ) ) {
				wp_delete_file( $main_img );
			}
			$scaled_path = $attached_file;
			if ( ! $shared && $scaled_path !== $main_img && file_exists( $scaled_path ) ) {
				wp_delete_file( $scaled_path );
			}

			Utility::refresh_file_meta( $img_id, $webp_file_path );

			// Queue the stored-URL rewrite; flushed as one batch after the loop so a full
			// AS batch is 3 table scans total, not 3 unindexed LIKE scans per image (#385).
			$url_rewrites[] = array(
				'attachment_id' => $img_id,
				'old_main_path' => $attached_file,
				'old_metadata'  => $old_metadata,
			);
			update_option( self::PENDING_REWRITES_OPTION, $url_rewrites, false );

			// Calculate new total size after conversion.
			$new_size     = file_exists( $webp_file_path ) ? filesize( $webp_file_path ) : 0;
			$new_metadata = wp_get_attachment_metadata( $img_id );
			if ( ! empty( $new_metadata['sizes'] ) ) {
				foreach ( $new_metadata['sizes'] as $thumb ) {
					$thumb_path = dirname( $webp_file_path ) . '/' . $thumb['file'];
					if ( file_exists( $thumb_path ) ) {
						$new_size += filesize( $thumb_path );
					}
				}
			}
			$space_saved += $old_size - $new_size;
			$batch_saved += $old_size - $new_size;
			$batch_grown += $new_size > $old_size ? 1 : 0;
			$batch_converted++;
			$this->persist( $processed_count + $done, $converted_count + $batch_converted, $space_saved, $prev_not_found + $batch_not_found, $prev_failed + $batch_failed, $new_last_id, $total_attachments );

			if ( microtime( true ) - $started >= self::BATCH_TIME_BUDGET ) {
				break;
			}
		}

		// One rewrite pass for the whole batch (3 table scans) instead of 3 per image.
		if ( ! empty( $url_rewrites ) ) {
			Utility::replace_attachment_urls_batch( $url_rewrites );
			delete_option( self::PENDING_REWRITES_OPTION );
		}

		thumbpress_add_space_saved( $batch_saved, $batch_grown );

		if ( $this->run_replaced() ) {
			return;
		}

		$processed_count += $done;
		$is_complete      = ( $processed_count >= $total_attachments );

		if ( ! $is_complete ) {
			if ( ! get_option( 'thumbpress_webp_cancelled', false ) ) {
				as_schedule_single_action(
					wp_date( 'U' ) - 10,
					'thumbpress_convert_all_image',
					array(
						'last_id'      => $new_last_id,
						'file_formats' => $file_formats,
						'run'          => $this->run,
					)
				);
			}
		} else {
			update_option( 'thumbpress_convert_progress', 100 );
			update_option( 'thumbpress_convert_last_completed_time', wp_date( 'U' ) );
			delete_option( self::INFLIGHT_OPTION );
			$this->clear_webp_caches();
		}
	}

	/**
	 * Whether cancel or a newer run has replaced the run the current batch belongs to.
	 *
	 * @return bool
	 */
	private function run_replaced() {
		global $wpdb;

		if ( '' === $this->run ) {
			return false;
		}

		// Read the database, not the option cache: cancel and restart happen in another request.
		return $this->run !== $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::RUN_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- must bypass this request's option cache.
	}

	/**
	 * Undo a conversion a killed request left half-applied.
	 */
	private function recover_interrupted() {
		$state = get_option( self::INFLIGHT_STATE_OPTION );

		if ( ! is_array( $state ) || empty( $state['id'] ) ) {
			return;
		}

		delete_option( self::INFLIGHT_STATE_OPTION );

		$mime = get_post_mime_type( (int) $state['id'] );
		if ( $mime && 'image/webp' !== $mime ) {
			$this->restore_attachment( (int) $state['id'], $state['meta'] ?? false, $state['file'] ?? '', $state['webp'] ?? '' );
		}
	}

	/**
	 * Put an attachment back as it was before core's metadata generation half-rewrote it, and drop the WebP files it made.
	 *
	 * @param int         $img_id       Attachment ID.
	 * @param array|false $old_metadata `_wp_attachment_metadata` from before the conversion.
	 * @param string      $old_file     `_wp_attached_file` from before the conversion.
	 * @param string      $webp_path    Converted file the interrupted call was building sizes for.
	 */
	private function restore_attachment( $img_id, $old_metadata, $old_file, $webp_path ) {
		$partial = wp_get_attachment_metadata( $img_id );
		$orphans = array( $webp_path );

		if ( ! empty( $partial['file'] ) ) {
			$orphans[] = wp_get_upload_dir()['basedir'] . DIRECTORY_SEPARATOR . $partial['file'];
		}
		foreach ( ( $partial['sizes'] ?? array() ) as $size ) {
			$orphans[] = dirname( $webp_path ) . DIRECTORY_SEPARATOR . $size['file'];
		}

		if ( $old_metadata ) {
			wp_update_attachment_metadata( $img_id, $old_metadata );
		}
		if ( $old_file ) {
			update_post_meta( $img_id, '_wp_attached_file', $old_file );
		}

		foreach ( array_unique( array_filter( $orphans ) ) as $file ) {
			if ( 'webp' === strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * Write the run cursor and counters so a killed batch still advances.
	 *
	 * @param int $processed Cumulative processed count.
	 * @param int $converted Cumulative converted count.
	 * @param int $space     Cumulative bytes saved.
	 * @param int $not_found Cumulative missing-file count.
	 * @param int $failed    Cumulative failed count.
	 * @param int $last_id   ID of the last attachment visited.
	 * @param int $total     Total images in the run.
	 */
	private function persist( $processed, $converted, $space, $not_found, $failed, $last_id, $total ) {
		$progress = $total > 0 ? ( $processed / $total ) * 100 : 100;

		delete_option( self::INFLIGHT_OPTION );
		delete_option( self::INFLIGHT_STATE_OPTION );

		if ( $this->run_replaced() ) {
			return;
		}

		update_option( 'thumbpress_convert_progress', $processed >= $total ? 100 : min( 99, floor( $progress ) ) );
		// The last row actually converted, never the page end — a resume must not skip work.
		update_option( self::LAST_ID_OPTION, $last_id );
		update_option( 'thumbpress_convert_total_processed', $processed );
		update_option( 'thumbpress_convert_total_converted', $converted );
		update_option( 'thumbpress_convert_space_saved', $space );
		update_option( 'thumbpress_webp_total_not_found', $not_found );
		update_option( 'thumbpress_convert_total_failed', $failed );
	}
}
