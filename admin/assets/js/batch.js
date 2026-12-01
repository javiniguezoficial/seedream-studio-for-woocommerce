/**
 * Seedream Studio — Batch processing.
 */
( function () {
	'use strict';

	const { __, _n, sprintf } = wp.i18n;
	const { data, api, qs, h, mount, icon, button, toast, confirmDialog, errorCallout, badge, estimateText, debounce, empty, onboarding, date, lightbox } = window.SDST;

	const root = document.getElementById( 'sdst-batch' );
	if ( ! root ) {
		return;
	}

	const P = data.prompts;
	const ASPECTS = [ '1:1', '4:3', '3:4', '16:9', '9:16', '3:2', '2:3', '21:9' ];
	const ACTIVE = [ 'queued', 'processing', 'cancelling' ];

	const S = {
		search: '',
		category: 0,
		page: 1,
		pages: 1,
		items: [],
		loading: false,
		selected: new Map(),
		mode: 'commercial',
		prompts: {
			commercial: P.commercial,
			lifestyle: P.lifestyle.desk.prompt,
			transparent: P.transparent,
			ad: '',
			free: '',
		},
		scene: 'desk',
		useRef: true,
		ad: { headline: '', subtitle: '', cta: '', style: 'clean', format: 'square' },
		size: data.defaults.size,
		aspect: '',
		format: data.defaults.outputFormat,
		perProduct: 1,
		autoFeatured: false,
		batches: [],
		detail: null,
		pollTimer: null,
		submitting: false,
	};

	const els = {};

	function boot() {
		if ( ! data.configured ) {
			mount( root, onboarding() );
			return;
		}
		els.diag = h( 'div' );
		els.grid = h( 'div', { class: 'sdst-pick-grid', role: 'group', 'aria-label': __( 'Products', 'seedream-studio-for-woocommerce' ) } );
		els.more = h( 'div', { class: 'sdst-row sdst-mt' } );
		els.count = h( 'span', { class: 'sdst-badge is-accent' } );
		els.config = h( 'section', { class: 'sdst-card sdst-sticky' } );
		els.batches = h( 'section', { class: 'sdst-card' } );
		els.detail = h( 'div' );
		els.category = h(
			'select',
			{ class: 'sdst-input', 'aria-label': __( 'Category', 'seedream-studio-for-woocommerce' ), onChange: ( e ) => {
				S.category = parseInt( e.target.value, 10 ) || 0;
				load( true );
			} },
			h( 'option', { value: '0' }, __( 'All categories', 'seedream-studio-for-woocommerce' ) )
		);

		mount(
			root,
			els.diag,
			h(
				'div',
				{ class: 'sdst-batch' },
				h(
					'section',
					{ class: 'sdst-card' },
					h( 'header', { class: 'sdst-card-head' }, h( 'h2', null, __( '1. Select products', 'seedream-studio-for-woocommerce' ) ), els.count ),
					h(
						'div',
						{ class: 'sdst-filters' },
						h(
							'div',
							{ class: 'sdst-field', style: { flex: '1' } },
							h( 'div', { class: 'sdst-search' }, icon( 'search' ), h( 'input', {
								type: 'search',
								class: 'sdst-input',
								placeholder: __( 'Search name, SKU or #ID', 'seedream-studio-for-woocommerce' ),
								'aria-label': __( 'Search products', 'seedream-studio-for-woocommerce' ),
								onInput: debounce( ( e ) => {
									S.search = e.target.value;
									load( true );
								}, 350 ),
							} ) )
						),
						h( 'div', { class: 'sdst-field' }, els.category ),
						button( __( 'Select visible', 'seedream-studio-for-woocommerce' ), selectVisible, { small: true, icon: 'check' } ),
						button( __( 'Clear', 'seedream-studio-for-woocommerce' ), () => {
							S.selected.clear();
							renderGrid();
							renderConfig();
						}, { small: true, variant: 'ghost' } )
					),
					els.grid,
					els.more
				),
				els.config
			),
			els.batches,
			els.detail
		);

		api( '/categories' ).then( ( cats ) => cats.forEach( ( c ) => els.category.appendChild( h( 'option', { value: String( c.id ) }, c.name + ' (' + c.count + ')' ) ) ) ).catch( () => {} );
		load( true );
		renderConfig();
		loadBatches();
		loadDiagnostics();
	}

	/* ------------------------------------------------------------ Products */

	function load( reset ) {
		if ( reset ) {
			S.page = 1;
			S.items = [];
		}
		S.loading = true;
		renderGrid();
		api( '/products' + qs( { search: S.search, category: S.category, page: S.page, per_page: 24 } ) )
			.then( ( res ) => {
				S.items = S.items.concat( res.items );
				S.pages = res.pages;
			} )
			.catch( ( e ) => toast( window.SDST.errText( e ), 'error' ) )
			.finally( () => {
				S.loading = false;
				renderGrid();
			} );
	}

	function toggle( p ) {
		if ( S.selected.has( p.id ) ) {
			S.selected.delete( p.id );
		} else {
			if ( S.selected.size >= data.defaults.batchMax ) {
				/* translators: %d: max products. */
				toast( sprintf( __( 'A batch can include at most %d products.', 'seedream-studio-for-woocommerce' ), data.defaults.batchMax ), 'error' );
				return;
			}
			S.selected.set( p.id, p );
		}
		renderGrid();
		renderConfig();
	}

	function selectVisible() {
		for ( const p of S.items ) {
			if ( S.selected.size >= data.defaults.batchMax ) {
				break;
			}
			S.selected.set( p.id, p );
		}
		renderGrid();
		renderConfig();
	}

	function renderGrid() {
		els.count.textContent = sprintf( /* translators: %d: selected products. */ _n( '%d selected', '%d selected', S.selected.size, 'seedream-studio-for-woocommerce' ), S.selected.size );
		const cards = S.items.map( ( p ) =>
			h(
				'button',
				{ type: 'button', class: 'sdst-pick', 'aria-pressed': String( S.selected.has( p.id ) ), onClick: () => toggle( p ) },
				h( 'span', { class: 'sdst-pick-check', 'aria-hidden': 'true' }, S.selected.has( p.id ) ? '✓' : '' ),
				p.thumb ? h( 'img', { src: p.thumb, alt: '', loading: 'lazy' } ) : h( 'span', { class: 'sdst-pick-ph' }, icon( 'box', 26 ) ),
				h( 'span', { class: 'sdst-pick-name' }, p.name ),
				h( 'span', { class: 'sdst-product-sku' }, p.sku ? 'SKU ' + p.sku : '#' + p.id ),
				! p.image_id ? h( 'span', { class: 'sdst-badge is-needs_review' }, __( 'No image', 'seedream-studio-for-woocommerce' ) ) : null
			)
		);
		if ( ! cards.length && ! S.loading ) {
			cards.push( h( 'p', { class: 'sdst-help' }, __( 'No products found.', 'seedream-studio-for-woocommerce' ) ) );
		}
		mount( els.grid, cards );
		mount(
			els.more,
			S.loading ? h( 'span', { class: 'sdst-spinner' } ) : null,
			! S.loading && S.page < S.pages ? button( __( 'Load more', 'seedream-studio-for-woocommerce' ), () => {
				S.page++;
				load( false );
			}, { small: true } ) : null
		);
	}

	/* ------------------------------------------------------------ Config */

	function field( label, control, help ) {
		return h( 'div', { class: 'sdst-field' }, h( 'label', null, label, control ), help ? h( 'p', { class: 'sdst-help' }, help ) : null );
	}

	function select( value, options, onChange ) {
		return h( 'select', { class: 'sdst-input', onChange: ( e ) => onChange( e.target.value ) }, options.map( ( [ v, l ] ) => h( 'option', { value: String( v ), selected: String( v ) === String( value ) }, l ) ) );
	}

	function renderConfig() {
		const mode = S.mode;
		const parts = [];

		parts.push(
			field(
				__( 'Generation mode', 'seedream-studio-for-woocommerce' ),
				select( mode, data.batchModes.map( ( m ) => [ m, data.modes[ m ] ] ), ( v ) => {
					S.mode = v;
					if ( v === 'ad' && ! S.prompts.ad ) {
						buildAd();
					}
					renderConfig();
				} )
			)
		);

		if ( mode === 'lifestyle' ) {
			parts.push(
				h(
					'div',
					{ class: 'sdst-chips' },
					Object.keys( P.lifestyle ).map( ( k ) => h( 'button', { type: 'button', class: 'sdst-chip', 'aria-pressed': String( S.scene === k ), onClick: () => {
						S.scene = k;
						S.prompts.lifestyle = P.lifestyle[ k ].prompt;
						renderConfig();
					} }, P.lifestyle[ k ].label ) )
				)
			);
		}
		if ( mode === 'transparent' || mode === 'free' ) {
			parts.push( h( 'label', { class: 'sdst-check' }, h( 'input', { type: 'checkbox', checked: S.useRef, onChange: ( e ) => {
				S.useRef = e.target.checked;
				renderConfig();
			} } ), __( 'Use each product’s main image as reference', 'seedream-studio-for-woocommerce' ) ) );
		}
		if ( mode === 'ad' ) {
			const adInput = ( key, label ) => field( label, h( 'input', { type: 'text', class: 'sdst-input', value: S.ad[ key ], maxlength: '120', onInput: debounce( ( e ) => {
				S.ad[ key ] = e.target.value;
				buildAd();
			}, 400 ) } ) );
			parts.push(
				h( 'div', { class: 'sdst-grid-3' }, adInput( 'headline', __( 'Headline', 'seedream-studio-for-woocommerce' ) ), adInput( 'subtitle', __( 'Subtitle', 'seedream-studio-for-woocommerce' ) ), adInput( 'cta', __( 'Call to action', 'seedream-studio-for-woocommerce' ) ) ),
				h(
					'div',
					{ class: 'sdst-grid-2' },
					field( __( 'Visual style', 'seedream-studio-for-woocommerce' ), select( S.ad.style, Object.keys( P.ad_styles ).map( ( k ) => [ k, P.ad_styles[ k ] ] ), ( v ) => {
						S.ad.style = v;
						buildAd();
					} ) ),
					field( __( 'Format', 'seedream-studio-for-woocommerce' ), select( S.ad.format, Object.keys( P.ad_formats ).map( ( k ) => [ k, P.ad_formats[ k ].label ] ), ( v ) => {
						S.ad.format = v;
						buildAd();
					} ) )
				)
			);
		}

		els.prompt = h( 'textarea', { class: 'sdst-input sdst-prompt', rows: '5', maxlength: '4000', 'aria-label': __( 'Common prompt', 'seedream-studio-for-woocommerce' ), onInput: ( e ) => ( S.prompts[ mode ] = e.target.value ) } );
		els.prompt.value = S.prompts[ mode ] || '';
		parts.push( h( 'div', { class: 'sdst-field' }, h( 'label', { class: 'sdst-label' }, __( 'Common prompt (applied to every product)', 'seedream-studio-for-woocommerce' ) ), els.prompt ) );

		const perOptions = [];
		for ( let i = 1; i <= data.defaults.batchMaxImages; i++ ) {
			perOptions.push( [ i, String( i ) ] );
		}
		parts.push(
			h(
				'div',
				{ class: 'sdst-grid-2' },
				field( __( 'Resolution', 'seedream-studio-for-woocommerce' ), select( S.size, [ [ '1K', '1K' ], [ '1.5K', '1.5K' ], [ '2K', '2K' ] ], ( v ) => ( S.size = v ) ) ),
				mode !== 'ad'
					? field( __( 'Aspect ratio', 'seedream-studio-for-woocommerce' ), select( S.aspect, [ [ '', __( 'Automatic', 'seedream-studio-for-woocommerce' ) ] ].concat( ASPECTS.map( ( a ) => [ a, a ] ) ), ( v ) => ( S.aspect = v ) ) )
					: h( 'span' ),
				field( __( 'Output format', 'seedream-studio-for-woocommerce' ), mode === 'transparent' ? h( 'input', { class: 'sdst-input', value: 'PNG', disabled: true } ) : select( S.format, [ [ 'png', 'PNG' ], [ 'jpeg', 'JPEG' ] ], ( v ) => ( S.format = v ) ) ),
				field( __( 'Results per product', 'seedream-studio-for-woocommerce' ), select( S.perProduct, perOptions, ( v ) => {
					S.perProduct = parseInt( v, 10 );
					renderEstimate();
				} ) )
			)
		);

		if ( data.defaults.allowAutoFeatured ) {
			parts.push( h( 'label', { class: 'sdst-check' }, h( 'input', { type: 'checkbox', checked: S.autoFeatured, onChange: ( e ) => ( S.autoFeatured = e.target.checked ) } ), __( 'Replace each product’s main image with its result automatically (originals can be restored)', 'seedream-studio-for-woocommerce' ) ) );
		} else {
			parts.push( h( 'p', { class: 'sdst-help' }, __( 'Results are saved to the media library and linked to each product for review. Main images are not replaced.', 'seedream-studio-for-woocommerce' ) ) );
		}

		els.estimate = h( 'div', { class: 'sdst-estimate' } );
		els.start = button( __( 'Review and start batch', 'seedream-studio-for-woocommerce' ), start, { variant: 'primary', large: true, icon: 'play', disabled: ! S.selected.size || S.submitting } );
		parts.push( h( 'div', { class: 'sdst-generate-bar' }, els.start, els.estimate ) );

		mount( els.config, h( 'header', { class: 'sdst-card-head' }, h( 'h2', null, __( '2. Configure', 'seedream-studio-for-woocommerce' ) ) ), h( 'div', { style: { display: 'flex', flexDirection: 'column', gap: '14px' } }, parts ) );
		renderEstimate();
	}

	function renderEstimate() {
		if ( ! els.estimate ) {
			return;
		}
		const requests = S.selected.size * S.perProduct;
		mount( els.estimate, h( 'strong', null, sprintf( /* translators: 1: products, 2: requests. */ __( '%1$d products · %2$d requests', 'seedream-studio-for-woocommerce' ), S.selected.size, requests ) ), h( 'br' ), estimateText( requests ) );
	}

	function buildAd() {
		api( '/prompts/ad', { method: 'POST', data: Object.assign( {}, S.ad ) } )
			.then( ( res ) => {
				S.prompts.ad = res.prompt;
				if ( S.mode === 'ad' && els.prompt ) {
					els.prompt.value = res.prompt;
				}
			} )
			.catch( () => {} );
	}

	async function start() {
		const prompt = S.prompts[ S.mode ] || '';
		if ( ! prompt.trim() ) {
			toast( __( 'Write a prompt first.', 'seedream-studio-for-woocommerce' ), 'error' );
			return;
		}
		const requests = S.selected.size * S.perProduct;
		const ok = await confirmDialog(
			__( 'Start batch?', 'seedream-studio-for-woocommerce' ),
			h(
				'div',
				null,
				h( 'p', null, sprintf( /* translators: 1: mode, 2: products, 3: requests. */ __( 'Mode: %1$s · %2$d products · %3$d requests to BytePlus.', 'seedream-studio-for-woocommerce' ), data.modes[ S.mode ], S.selected.size, requests ) ),
				h( 'p', null, estimateText( requests ) ),
				h( 'p', { class: 'sdst-help' }, __( 'Products are processed one by one in the background with Action Scheduler; you can close this page. Pending items can be cancelled at any time; a request already sent to BytePlus cannot be cancelled.', 'seedream-studio-for-woocommerce' ) )
			),
			__( 'Start batch', 'seedream-studio-for-woocommerce' )
		);
		if ( ! ok ) {
			return;
		}
		S.submitting = true;
		renderConfig();
		const body = {
			mode: S.mode,
			product_ids: Array.from( S.selected.keys() ),
			prompt,
			size: S.size,
			aspect: S.mode === 'ad' ? '' : S.aspect,
			output_format: S.mode === 'transparent' ? 'png' : S.format,
			images_per_product: S.perProduct,
			use_reference: S.useRef,
			scene: S.mode === 'lifestyle' ? S.scene : '',
			auto_featured: S.autoFeatured,
		};
		if ( S.mode === 'ad' ) {
			Object.assign( body, { headline: S.ad.headline, subtitle: S.ad.subtitle, cta: S.ad.cta, ad_style: S.ad.style, ad_format: S.ad.format } );
		}
		try {
			const res = await api( '/batches', { method: 'POST', data: body } );
			toast( __( 'Batch queued. Processing runs in the background.', 'seedream-studio-for-woocommerce' ), 'success' );
			if ( res.skipped && res.skipped.length ) {
				toast( sprintf( /* translators: %d: skipped products. */ _n( '%d product was skipped (see details).', '%d products were skipped (see details).', res.skipped.length, 'seedream-studio-for-woocommerce' ), res.skipped.length ), 'error' );
			}
			S.selected.clear();
			renderGrid();
			await loadBatches();
			openDetail( res.batch.id );
		} catch ( e ) {
			toast( window.SDST.errText( e ), 'error' );
		} finally {
			S.submitting = false;
			renderConfig();
		}
	}

	/* ------------------------------------------------------------ Batches */

	async function loadBatches() {
		try {
			S.batches = await api( '/batches' );
		} catch ( e ) {
			mount( els.batches, errorCallout( e ) );
			return;
		}
		renderBatches();
		schedulePoll();
	}

	function schedulePoll() {
		clearTimeout( S.pollTimer );
		const active = S.batches.some( ( b ) => ACTIVE.includes( b.status ) ) || ( S.detail && ACTIVE.includes( S.detail.status ) );
		if ( active ) {
			S.pollTimer = setTimeout( async () => {
				await loadBatches();
				if ( S.detail ) {
					openDetail( S.detail.id, true );
				}
			}, 5000 );
		}
	}

	function counts( b ) {
		const c = b.counts;
		return h(
			'div',
			{ class: 'sdst-batch-counts' },
			h( 'span', { class: 'sdst-badge is-completed' }, sprintf( /* translators: %d: count. */ __( '%d completed', 'seedream-studio-for-woocommerce' ), c.completed ) ),
			c.processing ? h( 'span', { class: 'sdst-badge is-processing' }, sprintf( /* translators: %d: count. */ __( '%d processing', 'seedream-studio-for-woocommerce' ), c.processing ) ) : null,
			c.pending ? h( 'span', { class: 'sdst-badge is-pending' }, sprintf( /* translators: %d: count. */ __( '%d pending', 'seedream-studio-for-woocommerce' ), c.pending ) ) : null,
			c.failed ? h( 'span', { class: 'sdst-badge is-failed' }, sprintf( /* translators: %d: count. */ __( '%d errors', 'seedream-studio-for-woocommerce' ), c.failed ) ) : null,
			c.interrupted ? h( 'span', { class: 'sdst-badge is-interrupted' }, sprintf( /* translators: %d: count. */ __( '%d interrupted', 'seedream-studio-for-woocommerce' ), c.interrupted ) ) : null,
			c.cancelled ? h( 'span', { class: 'sdst-badge is-cancelled' }, sprintf( /* translators: %d: count. */ __( '%d cancelled', 'seedream-studio-for-woocommerce' ), c.cancelled ) ) : null
		);
	}

	function batchActions( b, small = true ) {
		const retryable = b.counts.failed + b.counts.interrupted + b.counts.cancelled;
		return h(
			'div',
			{ class: 'sdst-row' },
			[ 'queued', 'processing', 'paused' ].includes( b.status ) ? button( __( 'Cancel', 'seedream-studio-for-woocommerce' ), () => cancel( b ), { small, variant: 'danger', icon: 'x' } ) : null,
			b.status === 'paused' ? button( __( 'Resume', 'seedream-studio-for-woocommerce' ), () => resume( b ), { small, icon: 'play' } ) : null,
			retryable && b.status !== 'cancelling' ? button( sprintf( /* translators: %d: items. */ __( 'Retry %d', 'seedream-studio-for-woocommerce' ), retryable ), () => retry( b ), { small, icon: 'refresh' } ) : null
		);
	}

	function renderBatches() {
		if ( ! S.batches.length ) {
			mount( els.batches, h( 'header', { class: 'sdst-card-head' }, h( 'h2', null, __( 'Batches', 'seedream-studio-for-woocommerce' ) ) ), empty( 'layers', __( 'No batches yet', 'seedream-studio-for-woocommerce' ), __( 'Select products above, configure the generation and start your first batch.', 'seedream-studio-for-woocommerce' ) ) );
			return;
		}
		const rows = S.batches.map( ( b ) =>
			h(
				'tr',
				null,
				h( 'td', null, h( 'strong', null, '#' + b.id ), h( 'div', { class: 'sdst-muted sdst-small' }, date( b.created_at ) ) ),
				h( 'td', null, b.mode_label ),
				h( 'td', null, badge( b.status ), b.last_error ? h( 'div', { class: 'sdst-error-text' }, b.last_error ) : null ),
				h( 'td', { style: { minWidth: '220px' } }, h( 'div', { class: 'sdst-progress', role: 'progressbar', 'aria-valuemin': '0', 'aria-valuemax': '100', 'aria-valuenow': String( b.progress ) }, h( 'span', { style: { width: b.progress + '%' } } ) ), h( 'div', { class: 'sdst-small sdst-muted sdst-mt' }, sprintf( /* translators: 1: done, 2: total. */ __( '%1$d of %2$d processed', 'seedream-studio-for-woocommerce' ), b.counts.completed + b.counts.failed + b.counts.cancelled + b.counts.interrupted, b.total ) ) ),
				h( 'td', null, counts( b ) ),
				h( 'td', null, h( 'div', { class: 'sdst-row' }, button( __( 'Details', 'seedream-studio-for-woocommerce' ), () => openDetail( b.id ), { small: true, variant: 'secondary' } ), batchActions( b ) ) )
			)
		);
		mount(
			els.batches,
			h( 'header', { class: 'sdst-card-head' }, h( 'h2', null, __( 'Batches', 'seedream-studio-for-woocommerce' ) ), button( __( 'Refresh', 'seedream-studio-for-woocommerce' ), loadBatches, { small: true, icon: 'refresh', variant: 'ghost' } ) ),
			h(
				'div',
				{ class: 'sdst-table-wrap' },
				h(
					'table',
					{ class: 'sdst-table' },
					h( 'thead', null, h( 'tr', null, [ __( 'Batch', 'seedream-studio-for-woocommerce' ), __( 'Mode', 'seedream-studio-for-woocommerce' ), __( 'Status', 'seedream-studio-for-woocommerce' ), __( 'Progress', 'seedream-studio-for-woocommerce' ), __( 'Items', 'seedream-studio-for-woocommerce' ), '' ].map( ( t ) => h( 'th', null, t ) ) ) ),
					h( 'tbody', null, rows )
				)
			)
		);
	}

	async function openDetail( id, silent ) {
		try {
			S.detail = await api( '/batches/' + id );
		} catch ( e ) {
			if ( ! silent ) {
				toast( window.SDST.errText( e ), 'error' );
			}
			return;
		}
		renderDetail();
		schedulePoll();
		if ( ! silent ) {
			els.detail.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		}
	}

	function renderDetail() {
		const b = S.detail;
		if ( ! b ) {
			mount( els.detail );
			return;
		}
		const rows = ( b.jobs || [] ).map( ( j ) =>
			h(
				'tr',
				null,
				h( 'td', null, j.thumb ? h( 'img', { class: 'sdst-thumb', src: j.thumb, alt: '' } ) : h( 'span', { class: 'sdst-thumb is-placeholder' }, icon( 'box' ) ) ),
				h( 'td', null, h( 'strong', null, j.product_name ), h( 'div', { class: 'sdst-muted sdst-small' }, j.sku ? 'SKU ' + j.sku : '#' + j.product_id ) ),
				h(
					'td',
					null,
					badge( j.status ),
					j.status === 'pending' && j.not_before ? h( 'div', { class: 'sdst-small sdst-muted' }, sprintf( /* translators: %s: time. */ __( 'Waiting for rate limit until %s', 'seedream-studio-for-woocommerce' ), date( j.not_before ) ) ) : null,
					j.attempts > 1 ? h( 'div', { class: 'sdst-small sdst-muted' }, sprintf( /* translators: %d: attempts. */ __( 'Attempts: %d', 'seedream-studio-for-woocommerce' ), j.attempts ) ) : null
				),
				h(
					'td',
					null,
					h(
						'div',
						{ class: 'sdst-row' },
						j.images.map( ( img ) => h( 'button', { type: 'button', class: 'sdst-ref', style: { width: '52px', height: '52px' }, title: __( 'View', 'seedream-studio-for-woocommerce' ), onClick: () => lightbox( img.full, j.product_name ) }, h( 'img', { src: img.thumb || img.full, alt: '' } ) ) ),
						j.images.length ? h( 'a', { class: 'sdst-btn is-small is-ghost', href: data.urls.studio + '&product=' + j.product_id + '&result=' + j.images[ 0 ].result_id }, icon( 'wand' ), __( 'Open in studio', 'seedream-studio-for-woocommerce' ) ) : null
					)
				),
				h( 'td', null, j.error_message ? h( 'div', { class: 'sdst-error-text' }, j.error_message ) : '—' ),
				h(
					'td',
					null,
					[ 'failed', 'interrupted', 'cancelled' ].includes( j.status ) && b.status !== 'cancelling'
						? button( __( 'Retry', 'seedream-studio-for-woocommerce' ), () => retry( b, j ), { small: true, icon: 'refresh' } )
						: null
				)
			)
		);
		mount(
			els.detail,
			h(
				'section',
				{ class: 'sdst-card' },
				h(
					'header',
					{ class: 'sdst-card-head' },
					h( 'h2', null, sprintf( /* translators: %d: batch id. */ __( 'Batch #%d', 'seedream-studio-for-woocommerce' ), b.id ), ' ', badge( b.status ) ),
					h( 'div', { class: 'sdst-row' }, batchActions( b, false ), button( __( 'Close', 'seedream-studio-for-woocommerce' ), () => {
						S.detail = null;
						renderDetail();
					}, { variant: 'ghost', icon: 'x' } ) )
				),
				h( 'div', { class: 'sdst-progress' }, h( 'span', { style: { width: b.progress + '%' } } ) ),
				h( 'p', { class: 'sdst-help sdst-mt' }, b.prompt ),
				b.status === 'cancelling' ? h( 'div', { class: 'sdst-callout is-warn' }, __( 'Cancelling: pending items were cancelled locally (not billed). A request already sent to BytePlus cannot be stopped; its result will still be saved.', 'seedream-studio-for-woocommerce' ) ) : null,
				h(
					'div',
					{ class: 'sdst-table-wrap' },
					h(
						'table',
						{ class: 'sdst-table' },
						h( 'thead', null, h( 'tr', null, [ '', __( 'Product', 'seedream-studio-for-woocommerce' ), __( 'Status', 'seedream-studio-for-woocommerce' ), __( 'Results', 'seedream-studio-for-woocommerce' ), __( 'Error', 'seedream-studio-for-woocommerce' ), '' ].map( ( t ) => h( 'th', null, t ) ) ) ),
						h( 'tbody', null, rows )
					)
				)
			)
		);
	}

	async function cancel( b ) {
		const ok = await confirmDialog(
			__( 'Cancel this batch?', 'seedream-studio-for-woocommerce' ),
			__( 'Pending items will be cancelled locally and never sent to BytePlus. If an item is being processed right now, its request has already been sent and cannot be cancelled; its result will still be saved.', 'seedream-studio-for-woocommerce' ),
			__( 'Cancel batch', 'seedream-studio-for-woocommerce' ),
			'danger'
		);
		if ( ! ok ) {
			return;
		}
		try {
			const res = await api( '/batches/' + b.id + '/cancel', { method: 'POST' } );
			toast(
				res.in_flight
					? __( 'Pending items cancelled. One request already sent to BytePlus will finish first.', 'seedream-studio-for-woocommerce' )
					: __( 'Batch cancelled.', 'seedream-studio-for-woocommerce' ),
				'success'
			);
			S.detail = res.batch;
			renderDetail();
			loadBatches();
		} catch ( e ) {
			toast( window.SDST.errText( e ), 'error' );
		}
	}

	async function resume( b ) {
		try {
			S.detail = await api( '/batches/' + b.id + '/resume', { method: 'POST' } );
			renderDetail();
			loadBatches();
		} catch ( e ) {
			toast( window.SDST.errText( e ), 'error' );
		}
	}

	async function retry( b, job ) {
		const ok = await confirmDialog(
			__( 'Retry manually?', 'seedream-studio-for-woocommerce' ),
			__( 'Failed, interrupted or cancelled items will be sent to BytePlus again. Interrupted items may already have been billed: check their results first to avoid paying twice.', 'seedream-studio-for-woocommerce' ),
			__( 'Retry', 'seedream-studio-for-woocommerce' )
		);
		if ( ! ok ) {
			return;
		}
		try {
			const res = await api( '/batches/' + b.id + '/retry', { method: 'POST', data: job ? { job_id: job.id } : {} } );
			/* translators: %d: items. */
			toast( sprintf( __( '%d item(s) queued again.', 'seedream-studio-for-woocommerce' ), res.requeued ), 'success' );
			S.detail = res.batch;
			renderDetail();
			loadBatches();
		} catch ( e ) {
			toast( window.SDST.errText( e ), 'error' );
		}
	}

	async function loadDiagnostics() {
		try {
			const d = await api( '/diagnostics' );
			if ( d.healthy && ! d.wp_cron_disabled ) {
				mount( els.diag );
				return;
			}
			mount(
				els.diag,
				h(
					'div',
					{ class: 'sdst-callout is-warn' },
					h( 'strong', null, __( 'Background processing check:', 'seedream-studio-for-woocommerce' ) ),
					! d.scheduler_available ? __( 'Action Scheduler is not available.', 'seedream-studio-for-woocommerce' ) + ' ' : '',
					d.past_due_actions ? sprintf( /* translators: %d: overdue tasks. */ __( '%d scheduled task(s) are overdue: WP-Cron or Action Scheduler may not be running on this site.', 'seedream-studio-for-woocommerce' ), d.past_due_actions ) + ' ' : '',
					d.wp_cron_disabled ? __( 'WP-Cron is disabled (DISABLE_WP_CRON); make sure a server cron job calls wp-cron.php every minute.', 'seedream-studio-for-woocommerce' ) + ' ' : '',
					h( 'a', { href: d.scheduled_actions_url }, __( 'View scheduled actions', 'seedream-studio-for-woocommerce' ) )
				)
			);
		} catch ( e ) {}
	}

	boot();
}() );
