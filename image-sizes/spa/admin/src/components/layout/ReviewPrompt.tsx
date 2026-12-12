import React, { useEffect, useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { X, Heart, Star, ThumbsUp, ThumbsDown } from 'lucide-react';
import { saveReviewAnswer, sendReviewFeedback } from '../../api';
import { ReviewFeature } from '../../lib/review';

const REVIEW_URL = 'https://wordpress.org/support/plugin/image-sizes/reviews/#new-post';

type Step = 'ask' | 'happy' | 'unhappy' | 'feedback' | 'thanks';

interface Props {
	feature: ReviewFeature;
	question: string;
	result: string;
	/** Pre-filled reply address; the admin can change it. */
	email: string;
	onClose: () => void;
}

/** Asks in a corner card whether the run that just finished went well; Yes can review or send feedback, Not really sends feedback. */
export default function ReviewPrompt( { feature, question, result, email, onClose }: Props ) {
	const card = useRef<HTMLDivElement>( null );
	const field = useRef<HTMLTextAreaElement>( null );
	const [ step, setStep ] = useState< Step >( 'ask' );
	const [ message, setMessage ] = useState( '' );
	const [ reply, setReply ] = useState( email );
	const [ sending, setSending ] = useState( false );
	const [ error, setError ] = useState( '' );
	const writing = step === 'unhappy' || step === 'feedback';

	useEffect( () => {
		( writing ? field : card ).current?.focus();

		const onKey = ( e: KeyboardEvent ) => {
			if ( 'Escape' === e.key ) {
				onClose();
			}
		};

		document.addEventListener( 'keydown', onKey );
		return () => document.removeEventListener( 'keydown', onKey );
	}, [ step ] );

	useEffect( () => {
		if ( step !== 'thanks' ) return;
		const id = setTimeout( onClose, 3000 );
		return () => clearTimeout( id );
	}, [ step ] );

	const leaveReview = () => {
		saveReviewAnswer( 'reviewed' ).catch( () => {} );
		window.open( REVIEW_URL, '_blank', 'noopener,noreferrer' );
		setStep( 'thanks' );
	};

	const never = () => {
		saveReviewAnswer( 'never' ).catch( () => {} );
		onClose();
	};

	const send = async ( event: React.FormEvent ) => {
		event.preventDefault();
		setSending( true );
		setError( '' );

		try {
			await sendReviewFeedback( message, reply, feature );
			setStep( 'thanks' );
		} catch ( e: any ) {
			setError( e?.message || __( 'Feedback could not be sent right now. Please try again.', 'image-sizes' ) );
		} finally {
			setSending( false );
		}
	};

	const primary = 'cursor-pointer rounded-lg border-0 bg-thumbpress-primary px-5 py-3 text-sm font-medium text-white transition-opacity hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-50';
	const answer = 'inline-flex cursor-pointer items-center justify-center gap-2 rounded-lg border border-solid border-[#E2E8F0] bg-white px-5 py-3 text-sm font-medium text-thumbpress-title transition-colors hover:border-thumbpress-primary hover:bg-[#F1EBFF]';
	const link = 'cursor-pointer border-0 bg-transparent p-0 text-sm text-[#64748B] underline underline-offset-2 hover:text-thumbpress-primary';

	return (
		<div
			ref={ card }
			tabIndex={ -1 }
			role="dialog"
			aria-labelledby="thumbpress-review-title"
			className="fixed bottom-6 right-6 z-[99998] w-[380px] max-w-[calc(100vw-2rem)] overflow-hidden rounded-2xl border-2 border-solid border-thumbpress-primary bg-white p-6 pt-7 shadow-[0_20px_50px_rgba(64,24,157,0.3)] outline-none"
		>
			<div aria-hidden="true" className="absolute inset-x-0 top-0 h-1.5 bg-thumbpress-pro-yellow" />
			<button
				type="button"
				onClick={ onClose }
				className="absolute right-4 top-5 cursor-pointer rounded-full border-0 bg-transparent p-1 text-gray-400 transition-colors hover:bg-gray-100 hover:text-gray-600"
				aria-label={ __( 'Close', 'image-sizes' ) }
			>
				<X size={ 20 } />
			</button>

			{ step === 'ask' && (
				<>
					<span className="mb-3 inline-flex items-center rounded-full bg-thumbpress-primary/10 px-3 py-1 text-xs font-bold tracking-wide text-thumbpress-primary">
						{ __( 'QUICK QUESTION', 'image-sizes' ) }
					</span>
					<h3 id="thumbpress-review-title" className="m-0 mb-2 pr-8 text-lg font-bold text-thumbpress-title">
						{ question }
					</h3>
					<p className="m-0 mb-5 text-sm leading-relaxed text-[#64748B]">
						{ result }
					</p>
					<div className="grid grid-cols-2 gap-2">
						<button type="button" className={ answer } onClick={ () => setStep( 'happy' ) }>
							<ThumbsUp size={ 18 } className="text-thumbpress-primary" />
							{ __( 'Yes', 'image-sizes' ) }
						</button>
						<button type="button" className={ answer } onClick={ () => setStep( 'unhappy' ) }>
							<ThumbsDown size={ 18 } className="text-thumbpress-primary" />
							{ __( 'Not really', 'image-sizes' ) }
						</button>
					</div>
					<div className="mt-3 flex justify-end">
						<button type="button" className={ link } onClick={ never }>{ __( 'Don’t ask again', 'image-sizes' ) }</button>
					</div>
				</>
			) }

			{ step === 'happy' && (
				<>
					<h3 id="thumbpress-review-title" className="m-0 mb-2 flex items-center gap-2 pr-8 text-lg font-bold text-thumbpress-title">
						<Star size={ 22 } className="text-thumbpress-pro-yellow" fill="currentColor" />
						{ __( 'That’s great to hear!', 'image-sizes' ) }
					</h3>
					<p className="m-0 mb-5 text-sm leading-relaxed text-[#64748B]">
						{ __( 'Would you share it with others in a quick review on WordPress.org? It helps other site owners find ThumbPress.', 'image-sizes' ) }
					</p>
					<button type="button" className={ `${ primary } w-full` } onClick={ leaveReview }>{ __( 'Leave a review', 'image-sizes' ) }</button>
					<div className="mt-3 flex justify-end">
						<button type="button" className={ link } onClick={ () => setStep( 'feedback' ) }>{ __( 'Send feedback', 'image-sizes' ) }</button>
					</div>
				</>
			) }

			{ writing && (
				<form onSubmit={ send }>
					<h3 id="thumbpress-review-title" className="m-0 mb-2 pr-8 text-lg font-bold text-thumbpress-title">
						{ step === 'unhappy' ? __( 'Sorry to hear that. What went wrong?', 'image-sizes' ) : __( 'What would you like to tell us?', 'image-sizes' ) }
					</h3>
					{ step === 'unhappy' && (
						<p className="m-0 mb-4 text-base leading-relaxed text-[#64748B]">
							{ __( 'Tell us and we’ll do our best to fix it.', 'image-sizes' ) }
						</p>
					) }
					<textarea
						ref={ field }
						value={ message }
						onChange={ ( e ) => setMessage( e.target.value ) }
						maxLength={ 2000 }
						rows={ 4 }
						aria-label={ __( 'Your feedback', 'image-sizes' ) }
						placeholder={ __( 'What could be better?', 'image-sizes' ) }
						className="mb-2 w-full resize-none rounded-lg border border-solid border-[#E2E8F0] p-3 text-sm text-thumbpress-title"
					/>
					<input
						type="email"
						value={ reply }
						onChange={ ( e ) => setReply( e.target.value ) }
						aria-label={ __( 'Your email', 'image-sizes' ) }
						placeholder={ __( 'Your email, so we can reply', 'image-sizes' ) }
						className="mb-2 w-full rounded-lg border border-solid border-[#E2E8F0] p-3 text-sm text-thumbpress-title"
					/>
					<p className="m-0 mb-3 text-xs leading-relaxed text-[#64748B]">
						{ __( 'Sending shares this message, your email, your name, your site address and the feature you used with the ThumbPress team. Nothing is sent unless you click Send feedback.', 'image-sizes' ) }
					</p>
					{ error && <p role="alert" className="m-0 mb-3 text-xs text-[#FF3A52]">{ error }</p> }
					<div className="flex flex-wrap items-center gap-x-3.5 gap-y-2.5">
						<button type="submit" className={ primary } disabled={ sending || ! message.trim() || ! reply.trim() }>
							{ sending ? __( 'Sending…', 'image-sizes' ) : __( 'Send feedback', 'image-sizes' ) }
						</button>
					</div>
				</form>
			) }

			{ step === 'thanks' && (
				<>
					<h3 id="thumbpress-review-title" className="m-0 mb-2 flex items-center gap-2 pr-8 text-lg font-bold text-thumbpress-title">
						<Heart size={ 22 } className="text-thumbpress-primary" fill="currentColor" />
						{ __( 'Thank you!', 'image-sizes' ) }
					</h3>
					<p className="m-0 text-base leading-relaxed text-[#64748B]">
						{ __( 'We really appreciate it.', 'image-sizes' ) }
					</p>
				</>
			) }
		</div>
	);
}
