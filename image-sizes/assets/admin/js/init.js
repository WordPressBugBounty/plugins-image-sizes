const thumbpressToast = ( show = true, message = '', type = 'success' ) => {
	const toast = document.getElementById( 'thumbpress-toast' );
	if ( ! toast ) return;
	if ( show ) {
		toast.textContent = message;
		toast.className = 'thumbpress-toast thumbpress-toast--visible thumbpress-toast--' + type;
		clearTimeout( toast._thumbpressTimer );
		toast._thumbpressTimer = setTimeout( () => thumbpressToast( false ), 3000 );
	} else {
		toast.classList.remove( 'thumbpress-toast--visible' );
	}
};

const thumbpressConfirm = ( options = {} ) => new Promise( ( resolve ) => {
	const icons = {
		convert: '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/>',
		compress: '<path d="M10.3 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v10l-3.1-3.1a2 2 0 0 0-2.814.014L6 21"/><path d="m14 19 3 3v-5.5"/><path d="m17 22 3-3"/><circle cx="9" cy="9" r="2"/>',
	};
	const popup = document.createElement( 'div' );
	popup.className = 'thumbpress-confirm';
	popup.insertAdjacentHTML(
		'afterbegin',
		'<div class="thumbpress-confirm-backdrop"></div>' +
		'<div class="thumbpress-confirm-box" role="dialog" aria-modal="true">' +
			'<button type="button" class="thumbpress-confirm-x"><svg width="10" height="10" viewBox="0 0 10 10" fill="none" aria-hidden="true"><path fill-rule="evenodd" clip-rule="evenodd" d="M0.260418 0.260418C0.607642 -0.086806 1.17015 -0.086806 1.51731 0.260418L5 3.7431L8.48269 0.260418C8.82991 -0.086806 9.39241 -0.086806 9.73958 0.260418C10.0868 0.607642 10.0868 1.17015 9.73958 1.51731L6.2569 5L9.73958 8.48269C10.0868 8.82991 10.0868 9.39241 9.73958 9.73958C9.39236 10.0868 8.82985 10.0868 8.48269 9.73958L5 6.2569L1.51731 9.73958C1.17009 10.0868 0.607587 10.0868 0.260418 9.73958C-0.0867505 9.39236 -0.086806 8.82985 0.260418 8.48269L3.7431 5L0.260418 1.51731C-0.086806 1.17009 -0.086806 0.607587 0.260418 0.260418Z" fill="white"/></svg></button>' +
			'<div class="thumbpress-confirm-head"><span><svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + ( icons[ options.icon ] || icons.convert ) + '</svg></span></div>' +
			'<div class="thumbpress-confirm-body">' +
				'<h4></h4><p></p>' +
				'<div class="thumbpress-confirm-actions"><button type="button" class="thumbpress-confirm-no"></button><button type="button" class="thumbpress-confirm-yes"></button></div>' +
			'</div>' +
		'</div>'
	);
	popup.querySelector( 'h4' ).textContent = options.title || '';
	popup.querySelector( 'p' ).textContent = options.text || '';
	popup.querySelector( '.thumbpress-confirm-no' ).textContent = options.cancel || '';
	popup.querySelector( '.thumbpress-confirm-yes' ).textContent = options.confirm || '';

	const onKey = ( e ) => {
		if ( 'Escape' === e.key ) {
			e.stopPropagation();
			close( false );
		}
	};
	const close = ( answer ) => {
		document.removeEventListener( 'keydown', onKey, true );
		popup.remove();
		resolve( answer );
	};

	popup.querySelector( '.thumbpress-confirm-yes' ).addEventListener( 'click', () => close( true ) );
	popup.querySelectorAll( '.thumbpress-confirm-no, .thumbpress-confirm-x, .thumbpress-confirm-backdrop' ).forEach( ( el ) => el.addEventListener( 'click', () => close( false ) ) );
	document.addEventListener( 'keydown', onKey, true );
	document.body.appendChild( popup );
	popup.querySelector( '.thumbpress-confirm-no' ).focus();
} );

(function() {
	var links = document.querySelectorAll( '#adminmenu a[href*="page=thumbpress"]' );

	links.forEach( function( link ) {
		var href = link.getAttribute( 'href' );
		if ( ! href ) return;

		var hashIndex = href.indexOf( '#' );
		var hash = hashIndex !== -1 ? href.substring( hashIndex ) : '#/';
		if ( hash === '#' ) hash = '#/';

		link.addEventListener( 'click', function( e ) {
			e.preventDefault();
			if ( window.location.search.indexOf( 'page=thumbpress' ) !== -1 ) {
				window.location.hash = hash;
			} else {
				window.location.href = href;
			}
		});
	});
})();

Object.keys(THUMBPRESS.menus).forEach(key => {

    document.querySelectorAll(`.toplevel_page_${key} .wp-submenu.wp-submenu-wrap > li`).forEach(function(item) {

    	// add .current on-click
        item.addEventListener('click', function() {
            document.querySelectorAll(`.toplevel_page_${key} .wp-submenu.wp-submenu-wrap > li`).forEach(function(li) {
                li.classList.remove('current');
            });
            item.classList.add('current');
        });

        // add .current to current menu
        const link = item.querySelector('a');
        if (link && link.hash && link.hash.split('?')[0] === window.location.hash.split('?')[0]) {
            document.querySelectorAll(`.toplevel_page_${key} .wp-submenu.wp-submenu-wrap > li`).forEach(function(li) {
                li.classList.remove('current');
            });
            item.classList.add('current');
        }
    });

    // add # to the first submenu item
    const li = document.querySelector(`#adminmenu li.toplevel_page_${key}`);
    if (li) {
        const firstItem = li.querySelector('a.wp-first-item');
        if (firstItem) {
            const href = firstItem.getAttribute('href');
            if (href) {
                firstItem.setAttribute('href', `${href}#`);
            }
        }
    }
    
});