import { useCallback, useEffect, useRef } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { doAction } from '@wordpress/hooks';
import { numberFormat, formatBytes } from './i18n';

/** Fired when a bulk run finishes while its page is open. ThumbPress Pro fires it for its own runs. */
export const RUN_FINISHED = 'thumbpress_run_finished';

export type ReviewFeature = 'webp' | 'thumbnails' | 'compress' | 'avif';

/** A finished run. `handled` is the feature's own count: converted, processed or compressed. */
export interface FinishedRun {
	feature: ReviewFeature;
	handled: number;
	failed: number;
	notFound: number;
	saved: number;
	cancelled?: boolean;
}

export interface ReviewAsk {
	feature: ReviewFeature;
	question: string;
	result: string;
}

const MIN_IMAGES = 10;

function copy( feature: ReviewFeature, count: number ) {
	const n = numberFormat( count );

	switch ( feature ) {
		case 'webp':
			return {
				question: __( 'Did the WebP conversion go well?', 'image-sizes' ),
				/* translators: %s: number of images */
				done: sprintf( _n( '%s image converted.', '%s images converted.', count, 'image-sizes' ), n ),
			};
		case 'thumbnails':
			return {
				question: __( 'Did the thumbnail regeneration go well?', 'image-sizes' ),
				/* translators: %s: number of images */
				done: sprintf( _n( '%s image processed.', '%s images processed.', count, 'image-sizes' ), n ),
			};
		case 'compress':
			return {
				question: __( 'Did the image compression go well?', 'image-sizes' ),
				/* translators: %s: number of images */
				done: sprintf( _n( '%s image compressed.', '%s images compressed.', count, 'image-sizes' ), n ),
			};
		case 'avif':
			return {
				question: __( 'Did the AVIF conversion go well?', 'image-sizes' ),
				/* translators: %s: number of images */
				done: sprintf( _n( '%s image converted.', '%s images converted.', count, 'image-sizes' ), n ),
			};
		default:
			return null;
	}
}

/** The prompt for a run that went well, or null when the run must not be asked about. */
export function reviewAsk( run: FinishedRun ): ReviewAsk | null {
	const handled = Number( run.handled ) || 0;
	const saved = Number( run.saved ) || 0;
	const text = copy( run.feature, handled );

	if ( ! text || run.cancelled || Number( run.failed ) || Number( run.notFound ) || handled < MIN_IMAGES ) {
		return null;
	}

	if ( [ 'webp', 'compress', 'avif' ].includes( run.feature ) && saved <= 0 ) {
		return null;
	}

	return {
		feature: run.feature,
		question: text.question,
		/* translators: %s: disk space saved, e.g. "38 MB" */
		result: saved > 0 ? `${ text.done } ${ sprintf( __( '%s saved.', 'image-sizes' ), formatBytes( saved ) ) }` : text.done,
	};
}

/** Reports a finished run, but only while the page that ran it is still open. */
export function useReportRun() {
	const mounted = useRef( false );

	useEffect( () => {
		mounted.current = true;

		return () => {
			mounted.current = false;
		};
	}, [] );

	return useCallback( ( run: FinishedRun ) => {
		if ( mounted.current ) {
			doAction( RUN_FINISHED, run );
		}
	}, [] );
}
