/**
 * Seedream Studio — shared admin helpers.
 * DOM is always built with createElement/textContent (no untrusted innerHTML).
 */
( function () {
	'use strict';

	const { __, sprintf } = wp.i18n;
	const data = window.sdstData || {};

	/**
	 * REST call through wp.apiFetch (nonce middleware is added by WordPress).
	 *
	 * @param {string} path    Route path after the namespace.
	 * @param {Object} options apiFetch options.
	 * @return {Promise<any>} Response.
	 */
	function api( path, options = {} ) {
		return wp.apiFetch( Object.assign( { path: '/' + data.namespace + path }, options ) );
	}

	/**
	 * Builds a query string.
	 *
	 * @param {Object} params Params.
	 * @return {string} Query string with leading "?" or empty string.
	 */
	function qs( params ) {
		const usp = new URLSearchParams();
		Object.keys( params ).forEach( ( key ) => {
			const value = params[ key ];
			if ( value !== undefined && value !== null && value !== '' && value !== false ) {
				usp.append( key, value === true ? '1' : String( value ) );
			}
		} );
		const str = usp.toString();
		return str ? '?' + str : '';
	}

	const ICONS = {
		search: 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM21 21l-4.3-4.3',
		image: 'M4 5h16v14H4zM4 15l4-4 4 4 3-3 5 5M9 9.5a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0',
		camera: 'M4 8h3l2-3h6l2 3h3v11H4zM12 17a4 4 0 1 0 0-8 4 4 0 0 0 0 8z',
		sun: 'M12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4',
		wand: 'M15 4V2M15 10V8M12 5h-2M20 5h-2M17.8 2.2l-1.4 1.4M3 21l12-12M17.8 7.8l-1.4-1.4',
		grid: 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
		layers: 'M12 3l9 5-9 5-9-5 9-5zM3 13l9 5 9-5M3 17.5l9 5 9-5',
		megaphone: 'M3 11v3l12 5V6L3 11zM15 8.5c3 0 5 1.6 5 4s-2 4-5 4M7 15.5V20h3v-3.2',
		pen: 'M4 20h4L19 9l-4-4L4 16v4zM13.5 6.5l4 4',
		download: 'M12 4v11M7 10l5 5 5-5M4 20h16',
		zoom: 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM21 21l-4.3-4.3M11 8v6M8 11h6',
		star: 'M12 3l2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3 6.4 20.2l1.1-6.2L3 9.6l6.2-.9L12 3z',
		trash: 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13',
		check: 'M5 12.5l4.5 4.5L19 7.5',
		x: 'M6 6l12 12M18 6L6 18',
		refresh: 'M20 11a8 8 0 0 0-14.9-3.5M4 4v4h4M4 13a8 8 0 0 0 14.9 3.5M20 20v-4h-4',
		plus: 'M12 5v14M5 12h14',
		undo: 'M9 14L4 9l5-5M4 9h10a6 6 0 0 1 0 12h-3',
		compare: 'M12 3v18M5 7l-3 5 3 5M19 7l3 5-3 5',
		clock: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 7v5l3 2',
		alert: 'M12 3l10 18H2L12 3zM12 10v4M12 17.5v.5',
		box: 'M3 7.5L12 3l9 4.5v9L12 21l-9-4.5v-9zM3 7.5l9 4.5 9-4.5M12 12v9',
		sparkles: 'M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9L12 3zM19 15l.8 1.9 1.9.8-1.9.8-.8 1.9-.8-1.9-1.9-.8 1.9-.8.8-1.9z',
		chart: 'M4 20V10M10 20V4M16 20v-7M22 20H2',
		key: 'M15 7a4 4 0 1 1-3.9 4.9L4 19v2h3v-2h2v-2h2l2.1-2.1A4 4 0 0 1 15 7zM16 9h.01',
		external: 'M14 4h6v6M20 4l-9 9M18 14v6H4V6h6',
		bookmark: 'M6 3h12v18l-6-4-6 4z',
		edit: 'M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z',
		pause: 'M8 5v14M16 5v14',
		zap: 'M13 2L4 14h7l-1 8 9-12h-7l1-8z',
		play: 'M7 4l13 8-13 8z',
	};

	/**
	 * Inline SVG icon.
	 *
	 * @param {string} name Icon name.
	 * @param {number} size Pixel size.
	 * @return {SVGElement} Icon.
	 */
	function icon( name, size = 16 ) {
		const ns = 'http://www.w3.org/2000/svg';
		const svg = document.createElementNS( ns, 'svg' );
		svg.setAttribute( 'viewBox', '0 0 24 24' );
		svg.setAttribute( 'width', size );
		svg.setAttribute( 'height', size );
		svg.setAttribute( 'aria-hidden', 'true' );
		svg.setAttribute( 'focusable', 'false' );
		svg.classList.add( 'sdst-icon' );
		const path = document.createElementNS( ns, 'path' );
		path.setAttribute( 'd', ICONS[ name ] || ICONS.sparkles );
		path.setAttribute( 'fill', 'none' );
		path.setAttribute( 'stroke', 'currentColor' );
		path.setAttribute( 'stroke-width', '1.8' );
		path.setAttribute( 'stroke-linecap', 'round' );
		path.setAttribute( 'stroke-linejoin', 'round' );
		svg.appendChild( path );
		return svg;
	}

	/**
	 * Element builder. Strings become text nodes (safe against XSS).
	 *
	 * @param {string} tag      Tag name.
	 * @param {Object} attrs    Attributes; on* keys add listeners; "class", "style", "dataset" supported.
	 * @param {...any} children Children.
	 * @return {HTMLElement} Element.
	 */
	function h( tag, attrs, ...children ) {
		const el = document.createElement( tag );
		if ( attrs ) {
			Object.keys( attrs ).forEach( ( key ) => {
				const value = attrs[ key ];
				if ( value === undefined || value === null || value === false ) {
					return;
				}
				if ( key.startsWith( 'on' ) && typeof value === 'function' ) {
					el.addEventListener( key.slice( 2 ).toLowerCase(), value );
				} else if ( key === 'class' ) {
					el.className = value;
				} else if ( key === 'style' && typeof value === 'object' ) {
					Object.assign( el.style, value );
				} else if ( key === 'dataset' ) {
					Object.assign( el.dataset, value );
				} else if ( key in el && typeof value !== 'string' ) {
					el[ key ] = value;
				} else {
					el.setAttribute( key, value === true ? '' : String( value ) );
				}
			} );
		}
		append( el, children );
		return el;
	}

	/**
	 * Appends children recursively.
	 *
	 * @param {Node}  el       Parent.
	 * @param {Array} children Children.
	 */
	function append( el, children ) {
		children.forEach( ( child ) => {
			if ( child === null || child === undefined || child === false ) {
				return;
			}
			if ( Array.isArray( child ) ) {
				append( el, child );
			} else if ( child instanceof Node ) {
				el.appendChild( child );
			} else {
				el.appendChild( document.createTextNode( String( child ) ) );
			}
		} );
	}

	/**
	 * Replaces the content of an element.
	 *
	 * @param {HTMLElement} el       Element.
	 * @param {...any}      children Children.
	 */
	function mount( el, ...children ) {
		while ( el.firstChild ) {
			el.removeChild( el.firstChild );
		}
		append( el, children );
	}

	/**
	 * Button with optional icon.
	 *
	 * @param {string}   label   Label.
	 * @param {Function} onClick Handler.
	 * @param {Object}   opts    { icon, variant, small, title, disabled, large }.
	 * @return {HTMLButtonElement} Button.
	 */
	function button( label, onClick, opts = {} ) {
		const cls = [ 'sdst-btn' ];
		if ( opts.variant ) {
			cls.push( 'is-' + opts.variant );
		}
		if ( opts.small ) {
			cls.push( 'is-small' );
		}
		if ( opts.large ) {
			cls.push( 'is-large' );
		}
		return h(
			'button',
			{ type: 'button', class: cls.join( ' ' ), onClick, title: opts.title, disabled: !! opts.disabled, 'aria-pressed': opts.pressed === undefined ? null : String( !! opts.pressed ) },
			opts.icon ? icon( opts.icon ) : null,
			label
		);
	}

	let toastBox = null;

	/**
	 * Non-blocking notification.
	 *
	 * @param {string} message Message.
	 * @param {string} type    info|success|error.
	 */
	function toast( message, type = 'info' ) {
		if ( ! toastBox ) {
			toastBox = h( 'div', { class: 'sdst-toasts', role: 'status', 'aria-live': 'polite' } );
			document.body.appendChild( toastBox );
		}
		const el = h( 'div', { class: 'sdst-toast is-' + type }, icon( type === 'error' ? 'alert' : 'check' ), h( 'span', null, message ) );
		toastBox.appendChild( el );
		setTimeout( () => el.remove(), type === 'error' ? 8000 : 4500 );
	}

	/**
	 * Modal dialog. Resolves with the value of the clicked action (or null on dismiss).
	 *
	 * @param {Object} opts { title, body (Node|string), actions: [{label, value, variant}] }.
	 * @return {Promise<any>} Result.
	 */
	function modal( opts ) {
		return new Promise( ( resolve ) => {
			const previous = document.activeElement;
			let overlay = null;
			const close = ( value ) => {
				document.removeEventListener( 'keydown', onKey );
				overlay.remove();
				if ( previous && previous.focus ) {
					previous.focus();
				}
				resolve( value );
			};
			const onKey = ( e ) => {
				if ( e.key === 'Escape' ) {
					close( null );
				}
			};
			const actions = ( opts.actions || [ { label: __( 'Close', 'seedream-studio-for-woocommerce' ), value: null } ] ).map( ( a ) =>
				button( a.label, () => close( a.value ), { variant: a.variant } )
			);
			const titleId = 'sdst-modal-' + Date.now();
			overlay = h(
				'div',
				{ class: 'sdst-overlay', onClick: ( e ) => e.target === overlay && close( null ) },
				h(
					'div',
					{ class: 'sdst-modal', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': titleId },
					h( 'h2', { id: titleId }, opts.title || '' ),
					h( 'div', { class: 'sdst-modal-body' }, opts.body || '' ),
					h( 'div', { class: 'sdst-modal-actions' }, actions )
				)
			);
			document.body.appendChild( overlay );
			document.addEventListener( 'keydown', onKey );
			const focusTarget = actions[ actions.length - 1 ];
			if ( focusTarget ) {
				focusTarget.focus();
			}
		} );
	}

	/**
	 * Confirmation dialog.
	 *
	 * @param {string}      title   Title.
	 * @param {string|Node} body    Body.
	 * @param {string}      okLabel Confirm label.
	 * @param {string}      variant Button variant.
	 * @return {Promise<boolean>} Confirmed.
	 */
	function confirmDialog( title, body, okLabel, variant = 'primary' ) {
		return modal( {
			title,
			body,
			actions: [
				{ label: __( 'Cancel', 'seedream-studio-for-woocommerce' ), value: false },
				{ label: okLabel || __( 'Confirm', 'seedream-studio-for-woocommerce' ), value: true, variant },
			],
		} ).then( ( v ) => v === true );
	}

	/**
	 * Full-size image viewer.
	 *
	 * @param {string} url     Image URL.
	 * @param {string} caption Caption.
	 * @param {string} bg      CSS background for transparency preview (optional).
	 */
	function lightbox( url, caption = '', bg = '' ) {
		const img = h( 'img', { src: url, alt: caption } );
		const stage = h( 'div', { class: 'sdst-lightbox-img', style: bg ? { background: bg } : null }, img );
		modalRaw(
			h(
				'div',
				{ class: 'sdst-lightbox', role: 'dialog', 'aria-modal': 'true', 'aria-label': caption || __( 'Image preview', 'seedream-studio-for-woocommerce' ) },
				h(
					'div',
					{ class: 'sdst-lightbox-bar' },
					h( 'span', null, caption ),
					h(
						'span',
						{ class: 'sdst-row' },
						h( 'a', { class: 'sdst-btn is-small', href: url, target: '_blank', rel: 'noopener noreferrer' }, icon( 'external' ), __( 'Open original', 'seedream-studio-for-woocommerce' ) ),
						h( 'button', { type: 'button', class: 'sdst-btn is-small', 'data-close': '1' }, icon( 'x' ), __( 'Close', 'seedream-studio-for-woocommerce' ) )
					)
				),
				stage
			)
		);
	}

	/**
	 * Shows arbitrary content in an overlay (closes on Esc, backdrop or [data-close]).
	 *
	 * @param {HTMLElement} content Content.
	 */
	function modalRaw( content ) {
		const previous = document.activeElement;
		const overlay = h( 'div', { class: 'sdst-overlay' }, content );
		const close = () => {
			document.removeEventListener( 'keydown', onKey );
			overlay.remove();
			if ( previous && previous.focus ) {
				previous.focus();
			}
		};
		const onKey = ( e ) => e.key === 'Escape' && close();
		overlay.addEventListener( 'click', ( e ) => {
			if ( e.target === overlay || ( e.target.closest && e.target.closest( '[data-close]' ) ) ) {
				close();
			}
		} );
		document.body.appendChild( overlay );
		document.addEventListener( 'keydown', onKey );
		const btn = overlay.querySelector( '[data-close]' );
		if ( btn ) {
			btn.focus();
		}
	}

	/**
	 * Extracts a readable message from an apiFetch error.
	 *
	 * @param {Object} err Error.
	 * @return {string} Message.
	 */
	function errText( err ) {
		if ( ! err ) {
			return __( 'Unknown error.', 'seedream-studio-for-woocommerce' );
		}
		if ( err.code === 'fetch_error' ) {
			return __( 'Network error: the connection to your site was interrupted.', 'seedream-studio-for-woocommerce' );
		}
		return err.message || __( 'Unknown error.', 'seedream-studio-for-woocommerce' );
	}

	/**
	 * Callout with error message and optional technical detail.
	 *
	 * @param {Object|string} err    Error or message.
	 * @param {string}        detail Detail.
	 * @return {HTMLElement} Callout.
	 */
	function errorCallout( err, detail ) {
		const message = typeof err === 'string' ? err : errText( err );
		const tech = detail || ( err && err.data && err.data.detail ) || '';
		return h(
			'div',
			{ class: 'sdst-callout is-error', role: 'alert' },
			h( 'strong', null, __( 'Error:', 'seedream-studio-for-woocommerce' ) ),
			message,
			tech ? h( 'details', null, h( 'summary', null, __( 'Technical details', 'seedream-studio-for-woocommerce' ) ), h( 'pre', null, tech ) ) : null
		);
	}

	/**
	 * Translated status label.
	 *
	 * @param {string} status Status.
	 * @return {string} Label.
	 */
	function statusLabel( status ) {
		const map = {
			pending: __( 'Pending', 'seedream-studio-for-woocommerce' ),
			queued: __( 'Queued', 'seedream-studio-for-woocommerce' ),
			processing: __( 'Processing', 'seedream-studio-for-woocommerce' ),
			completed: __( 'Completed', 'seedream-studio-for-woocommerce' ),
			failed: __( 'Error', 'seedream-studio-for-woocommerce' ),
			cancelled: __( 'Cancelled', 'seedream-studio-for-woocommerce' ),
			cancelling: __( 'Cancelling', 'seedream-studio-for-woocommerce' ),
			interrupted: __( 'Interrupted', 'seedream-studio-for-woocommerce' ),
			paused: __( 'Paused', 'seedream-studio-for-woocommerce' ),
			approved: __( 'Usable', 'seedream-studio-for-woocommerce' ),
			needs_review: __( 'Needs review', 'seedream-studio-for-woocommerce' ),
			discarded: __( 'Discarded', 'seedream-studio-for-woocommerce' ),
		};
		return map[ status ] || status;
	}

	/**
	 * Status badge.
	 *
	 * @param {string} status Status.
	 * @return {HTMLElement} Badge.
	 */
	function badge( status ) {
		return h( 'span', { class: 'sdst-badge is-' + status }, statusLabel( status ) );
	}

	/**
	 * Formats money from the configured currency.
	 *
	 * @param {number} value Value.
	 * @return {string} Formatted.
	 */
	function money( value ) {
		const currency = ( data.cost && data.cost.currency ) || 'USD';
		try {
			return new Intl.NumberFormat( document.documentElement.lang || undefined, { style: 'currency', currency, maximumFractionDigits: 4 } ).format( value );
		} catch ( e ) {
			return value.toFixed( 4 ) + ' ' + currency;
		}
	}

	/**
	 * Formats a number.
	 *
	 * @param {number} value Value.
	 * @return {string} Formatted.
	 */
	function num( value ) {
		return new Intl.NumberFormat( document.documentElement.lang || undefined ).format( value || 0 );
	}

	/**
	 * Formats an ISO date.
	 *
	 * @param {string} iso ISO date.
	 * @return {string} Formatted.
	 */
	function date( iso ) {
		if ( ! iso ) {
			return '';
		}
		const d = new Date( iso );
		return isNaN( d.getTime() ) ? iso : d.toLocaleString( document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' } );
	}

	/**
	 * Estimated cost text for a number of images.
	 *
	 * @param {number} images Images.
	 * @return {string} Text.
	 */
	function estimateText( images ) {
		if ( data.cost && data.cost.perImage !== null && data.cost.perImage !== undefined ) {
			/* translators: %s: estimated cost. */
			return sprintf( __( '≈ %s (local estimate, not billed amount)', 'seedream-studio-for-woocommerce' ), money( images * data.cost.perImage ) );
		}
		return __( 'Set a price per image in Settings to see cost estimates.', 'seedream-studio-for-woocommerce' );
	}

	/**
	 * Debounce.
	 *
	 * @param {Function} fn   Function.
	 * @param {number}   wait Delay.
	 * @return {Function} Debounced.
	 */
	function debounce( fn, wait ) {
		let t = null;
		return function ( ...args ) {
			clearTimeout( t );
			t = setTimeout( () => fn.apply( this, args ), wait );
		};
	}

	/**
	 * Empty state block.
	 *
	 * @param {string} iconName Icon.
	 * @param {string} title    Title.
	 * @param {string} text     Text.
	 * @param {Node}   action   Optional action.
	 * @return {HTMLElement} Element.
	 */
	function empty( iconName, title, text, action ) {
		return h( 'div', { class: 'sdst-empty' }, h( 'div', { class: 'sdst-empty-icon' }, icon( iconName, 30 ) ), h( 'h3', null, title ), text ? h( 'p', null, text ) : null, action || null );
	}

	/**
	 * Onboarding card shown when the API key is missing.
	 *
	 * @return {HTMLElement} Element.
	 */
	function onboarding() {
		const canSettings = data.caps && data.caps.settings;
		return h(
			'div',
			{ class: 'sdst-onboarding' },
			h(
				'div',
				null,
				h( 'span', { class: 'sdst-badge is-accent' }, __( 'Setup required', 'seedream-studio-for-woocommerce' ) ),
				h( 'h2', null, __( 'Connect your BytePlus account to start creating', 'seedream-studio-for-woocommerce' ) ),
				h( 'p', { class: 'sdst-muted' }, __( 'Seedream Studio uses your own BytePlus ModelArk API key. Images are generated and billed by BytePlus; the plugin itself is free.', 'seedream-studio-for-woocommerce' ) ),
				h(
					'ol',
					null,
					h( 'li', null, __( 'Open the BytePlus console and activate Seedream 5.5 in ModelArk.', 'seedream-studio-for-woocommerce' ) ),
					h( 'li', null, __( 'Create an API key in ModelArk → API Key Management.', 'seedream-studio-for-woocommerce' ) ),
					h( 'li', null, __( 'Paste it in Seedream Studio → Settings and click “Test connection”.', 'seedream-studio-for-woocommerce' ) )
				),
				h(
					'div',
					{ class: 'sdst-row' },
					canSettings
						? h( 'a', { class: 'sdst-btn is-primary is-large', href: data.urls.settings }, icon( 'key' ), __( 'Go to Settings', 'seedream-studio-for-woocommerce' ) )
						: h( 'p', { class: 'sdst-callout is-warn' }, __( 'Ask a site administrator to configure the API key.', 'seedream-studio-for-woocommerce' ) ),
					h( 'a', { class: 'sdst-btn', href: data.urls.console, target: '_blank', rel: 'noopener noreferrer' }, icon( 'external' ), __( 'BytePlus console', 'seedream-studio-for-woocommerce' ) )
				)
			),
			h( 'div', { class: 'sdst-onboarding-art', 'aria-hidden': 'true' }, icon( 'sparkles', 120 ) )
		);
	}

	/**
	 * Background CSS for transparency previews.
	 *
	 * @param {string} mode  checker|white|black|custom.
	 * @param {string} color Custom color.
	 * @return {string} CSS background.
	 */
	function previewBg( mode, color ) {
		if ( mode === 'white' ) {
			return '#ffffff';
		}
		if ( mode === 'black' ) {
			return '#000000';
		}
		if ( mode === 'custom' ) {
			return color || '#ffffff';
		}
		return 'repeating-conic-gradient(#e5e7eb 0% 25%, #ffffff 0% 50%) 50% / 18px 18px';
	}

	window.SDST = {
		data,
		api,
		qs,
		h,
		mount,
		icon,
		button,
		toast,
		modal,
		confirmDialog,
		lightbox,
		errText,
		errorCallout,
		statusLabel,
		badge,
		money,
		num,
		date,
		estimateText,
		debounce,
		empty,
		onboarding,
		previewBg,
	};
}() );
