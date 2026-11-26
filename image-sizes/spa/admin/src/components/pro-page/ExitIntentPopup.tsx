import React, { useState, useEffect } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { X, Tag, Clock } from 'lucide-react';
import { toast } from 'sonner';

// Same two-phase rule as the admin-bar offer (Controllers/Admin/Init.php). The BFCM phase
// counts down to the phase end; the holiday phase shows its end date and only starts the
// countdown in its last days, so two timers never run back to back. All deadlines come from
// the server promo gate (UTC seconds) so they stay in sync with PHP; the fallbacks are the
// campaign defaults (phase end 2026-12-01 00:00 UTC, promo end 2026-12-11 00:00 UTC, i.e.
// the sale's last day is 10 December).
const PROMO_END_TS = window.THUMBPRESS?.promo_end
	? window.THUMBPRESS.promo_end * 1000
	: Date.UTC( 2026, 11, 11, 0, 0, 0 );
const PHASE_END_TS = window.THUMBPRESS?.promo_phase_end
	? window.THUMBPRESS.promo_phase_end * 1000
	: Date.UTC( 2026, 11, 1, 0, 0, 0 );
const IS_HOLIDAY = window.THUMBPRESS?.promo_phase === 'holiday';
const HOLIDAY_COUNTDOWN_WINDOW = 3 * 86400;

// The deadline of the phase that is running.
const OFFER_DEADLINE_TS = IS_HOLIDAY ? PROMO_END_TS : Math.min( PROMO_END_TS, PHASE_END_TS );

// The end is exclusive (00:00 UTC of the next day), so the last day is one second earlier.
const LAST_DAY_LABEL = new Date( PROMO_END_TS - 1000 ).toLocaleDateString( window.THUMBPRESS?.locale || undefined, {
	month: 'short',
	day: 'numeric',
	timeZone: 'UTC',
} );

/**
 * Seconds remaining until the offer deadline.
 */
function getRemainingSeconds(): number {
	return Math.max( 0, Math.floor( ( OFFER_DEADLINE_TS - Date.now() ) / 1000 ) );
}

/**
 * Split seconds into zero-padded days, hours, minutes and seconds.
 */
function getTimeParts( seconds: number ): { d: string; h: string; m: string; s: string } {
	const d = Math.floor( seconds / 86400 );
	const h = Math.floor( ( seconds % 86400 ) / 3600 );
	const m = Math.floor( ( seconds % 3600 ) / 60 );
	const s = seconds % 60;
	return {
		d: d.toString().padStart( 2, '0' ),
		h: h.toString().padStart( 2, '0' ),
		m: m.toString().padStart( 2, '0' ),
		s: s.toString().padStart( 2, '0' ),
	};
}

interface Props {
	onClose: () => void;
	onScrollToPricing: () => void;
}

// Coupon codes shown in the coupon box, one per plan (same codes as the pricing cards).
const COUPONS = [
	{ code: 'BFCM26per', label: __( 'Personal · 50% OFF', 'image-sizes' ) },
	{ code: 'BFCM26fess', label: __( 'Professional · 60% OFF', 'image-sizes' ) },
	{ code: 'BFCM26ncy', label: __( 'Agency · 70% OFF', 'image-sizes' ) },
];

export default function ExitIntentPopup( { onClose, onScrollToPricing }: Props ) {
	const [ timeLeft, setTimeLeft ] = useState( getRemainingSeconds );

	useEffect( () => {
		if ( timeLeft <= 0 ) return;
		const id = setInterval( () => {
			setTimeLeft( getRemainingSeconds() );
		}, 1000 );
		return () => clearInterval( id );
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps

	const handleGetDiscount = () => {
		toast.success(
			IS_HOLIDAY ? __( 'Holiday discount applied!', 'image-sizes' ) : __( 'BFCM discount applied!', 'image-sizes' ),
			{ description: __( 'Your up-to-70% discount is auto-applied at checkout.', 'image-sizes' ) }
		);
		onScrollToPricing();
	};

	// Holiday phase: show the end date until the last days, then count down.
	const showEndDate = IS_HOLIDAY && timeLeft > HOLIDAY_COUNTDOWN_WINDOW;

	const { d, h, m, s } = getTimeParts( timeLeft );
	const units = [
		{ value: d, label: __( 'Days', 'image-sizes' ) },
		{ value: h, label: __( 'Hrs', 'image-sizes' ) },
		{ value: m, label: __( 'Min', 'image-sizes' ) },
		{ value: s, label: __( 'Sec', 'image-sizes' ) },
	];

	return (
		<div
			className="fixed inset-0 z-[99999] flex items-center justify-center bg-black/50"
			onClick={ onClose }
		>
			<div
				className="relative mx-4 w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl"
				onClick={ ( e ) => e.stopPropagation() }
			>
				<button
					onClick={ onClose }
					className="absolute right-4 top-4 rounded-full p-1 text-gray-400 transition-colors hover:bg-gray-100 hover:text-gray-600"
					aria-label={ __( 'Close', 'image-sizes' ) }
				>
					<X size={ 18 } />
				</button>

				<div className="p-8 text-center">
					<div className="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-full bg-thumbpress-primary/10">
						<Tag className="text-thumbpress-primary" size={ 26 } />
					</div>

					<h2 className="mb-2 text-2xl font-bold text-thumbpress-title">
						{ IS_HOLIDAY ? __( 'Holiday Sale Is Live!', 'image-sizes' ) : __( 'BFCM Sale Is Live!', 'image-sizes' ) }
					</h2>

					<p className="mb-6 text-thumbpress-body">
						{ IS_HOLIDAY
							? __( 'Save up to 70% on ThumbPress Pro in our extended holiday sale. The discount is automatically applied at checkout—grab it before the offer ends!', 'image-sizes' )
							: __( 'Save up to 70% on ThumbPress Pro during our Black Friday & Cyber Monday sale. The discount is automatically applied at checkout—grab it before the offer ends!', 'image-sizes' ) }
					</p>

					{ /* Countdown timer, or the end date while the holiday sale is far from its end */ }
					{ showEndDate ? (
						<div className="mb-6 inline-flex items-center gap-1.5 rounded-xl border-2 border-dashed border-thumbpress-primary bg-thumbpress-primary/5 px-5 py-3 text-sm font-semibold text-thumbpress-primary">
							<Clock size={ 16 } />
							{ sprintf( /* translators: %s: the last day of the sale, for example "Dec 10". */ __( 'Offer ends %s', 'image-sizes' ), LAST_DAY_LABEL ) }
						</div>
					) : (
						<div className="mb-6 rounded-xl border-2 border-dashed border-thumbpress-primary bg-thumbpress-primary/5 px-5 py-4">
							<div className="mb-3 inline-flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-thumbpress-primary">
								<Clock size={ 14 } />
								{ __( 'Offer ends in:', 'image-sizes' ) }
							</div>
							<div className="flex items-center justify-center gap-2 text-thumbpress-primary">
								{ units.map( ( unit, i ) => (
									<React.Fragment key={ unit.label }>
										{ i > 0 && <span className="pb-4 text-2xl font-bold">:</span> }
										<div className="flex flex-col items-center">
											<span className="min-w-14 rounded-lg bg-white px-3 py-2 text-3xl font-extrabold tabular-nums shadow-sm">
												{ unit.value }
											</span>
											<span className="mt-1 text-[10px] font-semibold uppercase tracking-wide text-thumbpress-primary/70">
												{ unit.label }
											</span>
										</div>
									</React.Fragment>
								) ) }
							</div>
						</div>
					) }

					<button
						onClick={ handleGetDiscount }
						className="w-full rounded-md bg-thumbpress-primary py-3 text-base font-medium text-white transition-opacity hover:opacity-90"
					>
						{ __( 'Get Up to 70% Off — View Pricing →', 'image-sizes' ) }
					</button>

					<button
						onClick={ onClose }
						className="mt-3 block w-full text-sm text-gray-400 hover:text-gray-600"
					>
						{ __( 'No thanks, I\'ll skip the discount', 'image-sizes' ) }
					</button>
				</div>
			</div>
		</div>
	);
}