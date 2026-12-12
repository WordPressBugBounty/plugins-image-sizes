import React, { useEffect, useRef, useState } from 'react';
import { Outlet, useLocation, useNavigate } from 'react-router-dom';
import { addAction, removeAction } from '@wordpress/hooks';
import Sidebar from './Sidebar';
import ExitIntentPopup from '../pro-page/ExitIntentPopup';
import EvergreenExitIntentPopup from '../pro-page/EvergreenExitIntentPopup';
import WhatsNewPopup from './WhatsNewPopup';
import ReviewPrompt from './ReviewPrompt';
import { dismissWhatsNew, saveReviewAnswer } from '../../api';
import { reviewAsk, RUN_FINISHED, FinishedRun, ReviewAsk } from '../../lib/review';

interface NavItemData {
	to: string;
	label: string;
	icon: string;
	pro?: boolean;
}

interface LayoutProps {
	navItems?: NavItemData[];
}

const STORAGE_KEY = 'thumbpress_exit_popup_shown';

export default function Layout( { navItems }: LayoutProps ) {
	const location = useLocation();
	const navigate = useNavigate();
	const [ showPopup, setShowPopup ] = useState( false );

	// "What's new": the server decides (right release, not dismissed yet). Held back briefly so it eases in.
	const [ showWhatsNew, setShowWhatsNew ] = useState( false );

	useEffect( () => {
		if ( ! window.THUMBPRESS?.show_whats_new ) return;
		const id = setTimeout( () => setShowWhatsNew( true ), 800 );
		return () => clearTimeout( id );
	}, [] );

	// Every way out is remembered, so it shows once. The server stamps the version itself.
	const dismissWhatsNewPopup = () => {
		setShowWhatsNew( false );
		dismissWhatsNew().catch( () => {} );
	};

	const goFromWhatsNew = ( path: string ) => {
		dismissWhatsNewPopup();
		navigate( path );
	};

	// Review prompt: one second after a run goes well, while the server allows another ask.
	const [ review, setReview ] = useState< ReviewAsk | null >( null );
	const reviewDue = useRef( !! window.THUMBPRESS?.show_review );
	const whatsNewOpen = useRef( false );
	whatsNewOpen.current = showWhatsNew;
	const currentPath = useRef( location.pathname );
	currentPath.current = location.pathname;

	useEffect( () => {
		let timer: ReturnType< typeof setTimeout > | undefined;

		addAction( RUN_FINISHED, 'thumbpress/review-prompt', ( run: FinishedRun ) => {
			const ask = reviewAsk( run );
			if ( ! ask || ! reviewDue.current ) return;

			const ranOn = currentPath.current;
			clearTimeout( timer );
			timer = setTimeout( () => {
				if ( ranOn !== currentPath.current || whatsNewOpen.current || document.querySelector( '[aria-modal="true"]' ) ) return;

				reviewDue.current = false;
				setReview( ask );
				saveReviewAnswer( 'shown' ).then( ( res ) => {
					if ( ! res?.show ) setReview( null );
				} ).catch( () => {} );
			}, 1000 );
		} );

		return () => {
			clearTimeout( timer );
			removeAction( RUN_FINISHED, 'thumbpress/review-prompt' );
		};
	}, [] );

	const isProInstalled = () => typeof window.THUMBPRESS_PRO !== 'undefined';

	// Which variant to render: the dated Summer Sale popup while that campaign
	// is live, otherwise the evergreen TPTHANKS offer.
	const isPromoActive = () => window.THUMBPRESS?.promo_active ?? false;

	// Exit intent: mouse leaves browser viewport from top while on /pro. This is the only trigger:
	// clicking a menu item always navigates straight away (#591).
	useEffect( () => {
		const handleMouseLeave = ( e: MouseEvent ) => {
			// if ( ! isPromoActive() ) return;
			if ( e.clientY > 0 ) return;
			if ( location.pathname !== '/pro' ) return;
			if ( isProInstalled() ) return;
			if ( sessionStorage.getItem( STORAGE_KEY ) ) return;

			sessionStorage.setItem( STORAGE_KEY, '1' );
			setShowPopup( true );
		};

		document.addEventListener( 'mouseleave', handleMouseLeave );
		return () => document.removeEventListener( 'mouseleave', handleMouseLeave );
	}, [ location.pathname ] );

	const handleClose = () => setShowPopup( false );

	const handleScrollToPricing = () => {
		setShowPopup( false );
		setTimeout( () => {
			document.getElementById( 'thumbpress-pro-pricing' )?.scrollIntoView( { behavior: 'smooth' } );
		}, 100 );
	};

	return (
		<div className="flex font-inter">
			<Sidebar navItems={ navItems } />

			<main className="flex-1 ">
				<Outlet />
			</main>

			{ showWhatsNew && (
				<WhatsNewPopup
					version={ window.THUMBPRESS?.whats_new_version || '' }
					items={ window.THUMBPRESS?.whats_new_items || [] }
					onDismiss={ dismissWhatsNewPopup }
					onGo={ goFromWhatsNew }
				/>
			) }

			{ review && ! showWhatsNew && (
				<ReviewPrompt
					feature={ review.feature }
					question={ review.question }
					result={ review.result }
					email={ window.THUMBPRESS?.review_email || '' }
					onClose={ () => setReview( null ) }
				/>
			) }

			{ showPopup && (
				isPromoActive()
					? <ExitIntentPopup onClose={ handleClose } onScrollToPricing={ handleScrollToPricing } />
					: <EvergreenExitIntentPopup onClose={ handleClose } onScrollToPricing={ handleScrollToPricing } />
			) }
		</div>
	);
}