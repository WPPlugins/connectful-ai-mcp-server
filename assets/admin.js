/* Connectful admin screen: the site check before connecting and the "..." menu. No libraries. */
( function () {
	'use strict';
	var data = window.connectfulAdmin || {};
	var text = data.text || {};

	function post( action, extra ) {
		var body = new window.FormData();
		body.append( 'action', action );
		body.append( 'nonce', data.nonce || '' );
		Object.keys( extra || {} ).forEach( function ( key ) {
			body.append( key, extra[ key ] );
		} );
		return window.fetch( data.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( response ) {
			return response.json();
		} );
	}

	function el( tag, className, content ) {
		var node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( content ) {
			node.textContent = content;
		}
		return node;
	}

	/* The site check before connecting, shown above the button. The button waits for it; a blocker replaces the button
	   with its fix and a "Check again"; a problem that may stop the connection is shown plainly with the button still
	   there; all clear shows nothing extra. */
	function check() {
		var box = document.querySelector( '[data-connectful-check]' );
		if ( ! box ) {
			return;
		}
		var mode = box.getAttribute( 'data-connectful-check' );
		var action = document.querySelector( '[data-connectful-connect]' );
		var connect = action ? action.querySelector( 'button' ) : null;
		var label = connect ? connect.textContent : '';
		function waiting( on ) {
			if ( ! connect ) {
				return;
			}
			connect.disabled = on;
			connect.classList.toggle( 'is-busy', on );
			connect.textContent = on ? text.checking : label;
		}
		function run() {
			box.textContent = '';
			box.hidden = true;
			if ( 'connect' === mode ) {
				if ( action ) {
					action.hidden = false;
				}
				waiting( true );
			}
			post( 'connectful_check', { mode: mode } ).then( function ( reply ) {
				var result = reply && reply.success ? reply.data : null;
				if ( ! result ) {
					throw new Error( 'check' );
				}
				waiting( false );
				if ( ! result.problems.length ) {
					return;
				}
				box.hidden = false;
				box.className = 'connectful-check ' + ( result.blocks ? 'is-blocker' : 'is-note' );
				box.appendChild( el( 'strong', 'connectful-check-title', result.heading ) );
				var list = el( 'ul' );
				result.problems.forEach( function ( problem ) {
					var item = el( 'li' );
					item.appendChild( el( 'strong', '', problem.label ) );
					item.appendChild( el( 'span', '', problem.fix ) );
					list.appendChild( item );
				} );
				box.appendChild( list );
				if ( result.blocks && 'connect' === mode ) {
					// Nothing to press until the blocker is fixed: the fix and one way to check again.
					if ( action ) {
						action.hidden = true;
					}
					var again = el( 'button', 'button connectful-button cf-recheck', text.recheck );
					again.type = 'button';
					again.addEventListener( 'click', run );
					box.appendChild( again );
				}
			} ).catch( function () {
				// The check is a help, never a gate: if it cannot run, connecting still works.
				waiting( false );
			} );
		}
		run();
	}

	/* The "..." menu closes on a click outside and on Escape. */
	function more() {
		var menu = document.querySelector( '[data-connectful-more]' );
		if ( ! menu ) {
			return;
		}
		document.addEventListener( 'click', function ( event ) {
			if ( menu.open && ! menu.contains( event.target ) ) {
				menu.open = false;
			}
		} );
		document.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key && menu.open ) {
				menu.open = false;
				menu.querySelector( 'summary' ).focus();
			}
		} );
	}

	/* A short message under the card that fades away. */
	function toast( message, bad ) {
		var box = document.querySelector( '[data-connectful-toast]' );
		if ( ! box ) {
			return;
		}
		box.textContent = message;
		box.className = 'cf-toast' + ( bad ? ' is-bad' : '' );
		box.hidden = false;
		window.clearTimeout( toast.timer );
		toast.timer = window.setTimeout( function () {
			box.hidden = true;
		}, bad ? 6000 : 3000 );
	}

	/* Saves access on connectful.ai; resolves with the new state or rejects with a message. */
	function saveAccess( fields ) {
		return post( 'connectful_access', fields ).then( function ( reply ) {
			if ( reply && reply.success ) {
				return reply.data;
			}
			throw new Error( reply && reply.data && reply.data.message ? reply.data.message : ( text.saveFailed || 'Could not save.' ) );
		}, function () {
			throw new Error( text.saveFailed || 'Could not save.' );
		} );
	}

	/* The access list box: arrow keys move, Enter or a click picks, Escape closes. */
	function picker() {
		var root = document.querySelector( '[data-connectful-picker]' );
		if ( ! root ) {
			return;
		}
		var button = root.querySelector( '.cf-picker-button' );
		var list = root.querySelector( '[role="listbox"]' );
		var value = root.querySelector( '.cf-picker-value' );
		var options = Array.prototype.slice.call( list.querySelectorAll( '[role="option"]' ) );
		var active = 0;
		function mark( index ) {
			active = ( index + options.length ) % options.length;
			options.forEach( function ( option, i ) {
				option.classList.toggle( 'is-active', i === active );
			} );
			list.setAttribute( 'aria-activedescendant', options[ active ].id );
		}
		function open() {
			list.hidden = false;
			button.setAttribute( 'aria-expanded', 'true' );
			var selected = options.findIndex( function ( option ) {
				return 'true' === option.getAttribute( 'aria-selected' );
			} );
			mark( selected < 0 ? 0 : selected );
			list.focus();
		}
		function close( refocus ) {
			list.hidden = true;
			button.setAttribute( 'aria-expanded', 'false' );
			if ( refocus ) {
				button.focus();
			}
		}
		function choose( option ) {
			close( true );
			var next = option.getAttribute( 'data-value' );
			if ( next === root.getAttribute( 'data-value' ) || root.classList.contains( 'is-busy' ) ) {
				return;
			}
			var before = value.textContent;
			root.classList.add( 'is-busy' );
			button.disabled = true;
			value.textContent = option.querySelector( 'strong' ).textContent;
			saveAccess( { preset: next } ).then( function ( state ) {
				root.setAttribute( 'data-value', state.preset );
				options.forEach( function ( item ) {
					item.setAttribute( 'aria-selected', item.getAttribute( 'data-value' ) === state.preset ? 'true' : 'false' );
				} );
				toast( state.message );
			} ).catch( function ( error ) {
				value.textContent = before;
				toast( error.message, true );
			} ).then( function () {
				root.classList.remove( 'is-busy' );
				button.disabled = false;
			} );
		}
		button.addEventListener( 'click', function () {
			if ( list.hidden ) {
				open();
			} else {
				close( false );
			}
		} );
		options.forEach( function ( option, i ) {
			option.addEventListener( 'click', function () {
				choose( option );
			} );
			option.addEventListener( 'mousemove', function () {
				mark( i );
			} );
		} );
		list.addEventListener( 'keydown', function ( event ) {
			if ( 'ArrowDown' === event.key ) {
				event.preventDefault();
				mark( active + 1 );
			} else if ( 'ArrowUp' === event.key ) {
				event.preventDefault();
				mark( active - 1 );
			} else if ( 'Enter' === event.key || ' ' === event.key ) {
				event.preventDefault();
				choose( options[ active ] );
			} else if ( 'Escape' === event.key || 'Tab' === event.key ) {
				close( 'Escape' === event.key );
			}
		} );
		document.addEventListener( 'click', function ( event ) {
			if ( ! list.hidden && ! root.contains( event.target ) ) {
				close( false );
			}
		} );
	}

	/* The "Skip all approvals" switch. */
	function skipSwitch() {
		var toggle = document.querySelector( '[data-connectful-skip]' );
		if ( ! toggle ) {
			return;
		}
		toggle.addEventListener( 'click', function () {
			if ( toggle.classList.contains( 'is-busy' ) ) {
				return;
			}
			var on = 'true' !== toggle.getAttribute( 'aria-checked' );
			toggle.classList.add( 'is-busy' );
			toggle.setAttribute( 'aria-checked', on ? 'true' : 'false' );
			saveAccess( { skip_approvals: on ? '1' : '0' } ).then( function ( state ) {
				toggle.setAttribute( 'aria-checked', state.skip_approvals ? 'true' : 'false' );
				toast( state.message );
			} ).catch( function ( error ) {
				toggle.setAttribute( 'aria-checked', on ? 'false' : 'true' );
				toast( error.message, true );
			} ).then( function () {
				toggle.classList.remove( 'is-busy' );
			} );
		} );
	}

	/* Copy buttons: copy the field named in data-connectful-copy, then say "Copied" for two seconds. */
	function copies() {
		document.addEventListener( 'click', function ( event ) {
			var button = event.target.closest ? event.target.closest( '[data-connectful-copy]' ) : null;
			if ( ! button ) {
				return;
			}
			var field = document.getElementById( button.getAttribute( 'data-connectful-copy' ) );
			if ( ! field ) {
				return;
			}
			var label = button.querySelector( '.cf-copy-text' );
			var status = document.querySelector( '[data-connectful-copy-status]' );
			var done = button.getAttribute( 'data-copied' ) || 'Copied';
			function copied() {
				var before = label ? label.textContent : '';
				button.classList.add( 'is-copied' );
				if ( label ) {
					label.textContent = done;
				}
				if ( status ) {
					status.textContent = done;
				}
				window.clearTimeout( button.copyTimer );
				button.copyTimer = window.setTimeout( function () {
					button.classList.remove( 'is-copied' );
					if ( label ) {
						label.textContent = before;
					}
					if ( status ) {
						status.textContent = '';
					}
				}, 2000 );
			}
			function fallback() {
				field.focus();
				field.select();
				try {
					if ( document.execCommand( 'copy' ) ) {
						copied();
					}
				} catch ( e ) {}
			}
			if ( window.navigator.clipboard && window.isSecureContext ) {
				window.navigator.clipboard.writeText( field.value ).then( copied, fallback );
			} else {
				fallback();
			}
		} );
		document.addEventListener( 'focusin', function ( event ) {
			if ( event.target.classList && event.target.classList.contains( 'cf-mcp-input' ) ) {
				event.target.select();
			}
		} );
	}

	function start() {
		check();
		more();
		copies();
		picker();
		skipSwitch();
	}
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
