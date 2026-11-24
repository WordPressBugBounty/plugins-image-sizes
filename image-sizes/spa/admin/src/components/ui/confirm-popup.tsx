import React, { useEffect, useRef } from 'react';
import { __ } from '@wordpress/i18n';

interface Props {
	open: boolean;
	title: string;
	description: string;
	confirmLabel: string;
	cancelLabel?: string;
	icon: React.ReactNode;
	onConfirm: () => void;
	onCancel: () => void;
}

const FOCUSABLE = 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])';

/** Confirmation popup for actions that change files; Cancel, Escape and the backdrop all do nothing. */
export default function ConfirmPopup( { open, title, description, confirmLabel, cancelLabel, icon, onConfirm, onCancel }: Props ) {
	const dialog = useRef<HTMLDivElement>( null );
	const cancelRef = useRef<HTMLButtonElement>( null );
	const cancel = useRef( onCancel );
	cancel.current = onCancel;

	useEffect( () => {
		if ( ! open ) {
			return;
		}

		const opener = document.activeElement as HTMLElement | null;
		cancelRef.current?.focus();

		const onKey = ( e: KeyboardEvent ) => {
			if ( e.key === 'Escape' ) {
				cancel.current();
				return;
			}

			if ( e.key !== 'Tab' || ! dialog.current ) {
				return;
			}

			const items = Array.from( dialog.current.querySelectorAll<HTMLElement>( FOCUSABLE ) );
			const first = items[ 0 ];
			const last = items[ items.length - 1 ];

			if ( e.shiftKey && document.activeElement === first ) {
				e.preventDefault();
				last.focus();
			} else if ( ! e.shiftKey && document.activeElement === last ) {
				e.preventDefault();
				first.focus();
			}
		};
		document.addEventListener( 'keydown', onKey );

		return () => {
			document.removeEventListener( 'keydown', onKey );
			opener?.focus?.();
		};
	}, [ open ] );

	if ( ! open ) {
		return null;
	}

	return (
		<div className="fixed inset-0 z-[99999] flex items-center justify-center p-4">
			<div className="fixed inset-0 bg-black/50" onClick={ onCancel } aria-hidden="true" />
			<div
				ref={ dialog }
				role="dialog"
				aria-modal="true"
				aria-labelledby="tp-confirm-title"
				aria-describedby="tp-confirm-body"
				className="relative bg-white rounded-2xl shadow-xl w-full max-w-[480px]"
			>
				<button
					type="button"
					onClick={ onCancel }
					aria-label={ __( 'Close', 'image-sizes' ) }
					className="absolute -top-5 -right-5 z-10 w-6 h-6 rounded-full bg-thumbpress-title flex items-center justify-center hover:bg-thumbpress-red transition-colors cursor-pointer"
				>
					<svg width="10" height="10" viewBox="0 0 10 10" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
						<path
							fillRule="evenodd"
							clipRule="evenodd"
							d="M0.260418 0.260418C0.607642 -0.086806 1.17015 -0.086806 1.51731 0.260418L5 3.7431L8.48269 0.260418C8.82991 -0.086806 9.39241 -0.086806 9.73958 0.260418C10.0868 0.607642 10.0868 1.17015 9.73958 1.51731L6.2569 5L9.73958 8.48269C10.0868 8.82991 10.0868 9.39241 9.73958 9.73958C9.39236 10.0868 8.82985 10.0868 8.48269 9.73958L5 6.2569L1.51731 9.73958C1.17009 10.0868 0.607587 10.0868 0.260418 9.73958C-0.0867505 9.39236 -0.086806 8.82985 0.260418 8.48269L3.7431 5L0.260418 1.51731C-0.086806 1.17009 -0.086806 0.607587 0.260418 0.260418Z"
							fill="white"
						/>
					</svg>
				</button>

				<div className="w-full h-[220px] bg-[#F5F3FF] flex items-center justify-center overflow-hidden rounded-t-2xl">
					<div className="w-[120px] h-[120px] rounded-xl bg-white flex items-center justify-center text-thumbpress-primary">
						{ icon }
					</div>
				</div>

				<div className="p-8">
					<h4 id="tp-confirm-title" className="text-xl text-[#121216] font-medium text-center mb-1">{ title }</h4>
					<p id="tp-confirm-body" className="text-center block text-[#3C3C42] mb-6 text-sm">{ description }</p>

					<div className="flex gap-4">
						<button
							ref={ cancelRef }
							type="button"
							onClick={ onCancel }
							className="flex-1 px-4 py-2.5 whitespace-nowrap rounded-lg border border-thumbpress-title text-thumbpress-title text-sm font-medium hover:bg-gray-50 transition-colors cursor-pointer"
						>
							{ cancelLabel || __( 'No, Keep Original', 'image-sizes' ) }
						</button>
						<button
							type="button"
							onClick={ onConfirm }
							className="flex-1 px-4 py-2.5 whitespace-nowrap rounded-lg bg-thumbpress-red text-white text-sm font-medium hover:bg-purple-800 transition-colors cursor-pointer"
						>
							{ confirmLabel }
						</button>
					</div>
				</div>
			</div>
		</div>
	);
}
