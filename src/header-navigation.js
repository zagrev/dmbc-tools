( function () {
	document.addEventListener( 'click', function ( event ) {
		const item = event.target.closest( '.dmbc-nav-members' );

		if ( ! item ) {
			return;
		}

		if ( event.target.closest( '.wp-block-navigation__submenu-container' ) ) {
			return;
		}

		const toggle = item.querySelector( '.wp-block-navigation-submenu__toggle' );
		if ( ! toggle ) {
			return;
		}

		event.preventDefault();
		if ( event.target !== toggle ) {
			toggle.click();
		}
	} );

	document.addEventListener( 'DOMContentLoaded', function () {
		document.querySelectorAll( '.dmbc-nav-members' ).forEach( function ( item ) {
			const toggle = item.querySelector( '.wp-block-navigation-submenu__toggle' );
			if ( ! toggle ) {
				return;
			}

			toggle.addEventListener( 'click', function () {
				const open = toggle.getAttribute( 'aria-expanded' ) === 'true';
				item.classList.toggle( 'is-open', open );
			} );
		} );
	} );

	document.addEventListener( 'click', function ( event ) {
		document.querySelectorAll( '.dmbc-nav-members.is-open' ).forEach( function ( item ) {
			if ( ! item.contains( event.target ) ) {
				const toggle = item.querySelector( '.wp-block-navigation-submenu__toggle' );
				if ( toggle && toggle.getAttribute( 'aria-expanded' ) === 'true' ) {
					toggle.click();
				}
				item.classList.remove( 'is-open' );
			}
		} );
	} );
}() );
