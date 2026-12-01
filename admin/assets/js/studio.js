/**
 * Seedream Studio — Creative Studio.
 */
( function () {
	'use strict';

	const { __, _n, sprintf } = wp.i18n;
	const { data, api, qs, h, mount, icon, button, toast, confirmDialog, lightbox, errorCallout, badge, statusLabel, estimateText, debounce, empty, onboarding, previewBg, date } = window.SDST;

	const root = document.getElementById( 'sdst-studio' );
	if ( ! root ) {
		return;
	}

	const P = data.prompts;
	const MODE_ICONS = { commercial: 'camera', lifestyle: 'sun', edit: 'wand', transparent: 'grid', layers: 'layers', ad: 'megaphone', free: 'pen' };
	const MODES = Object.keys( data.modes );
	const ASPECTS = [ '1:1', '4:3', '3:4', '16:9', '9:16', '3:2', '2:3', '21:9' ];
	const REQUIRES_REF = [ 'commercial', 'lifestyle', 'edit', 'ad', 'layers' ];

	const S = {
		products: { search: '', category: 0, page: 1, pages: 1, items: [], loading: false },
		categories: [],
		product: null,
		reference: null,
		referenceJobId: 0,
		mode: 'commercial',
		form: {
			commercial: { prompt: P.commercial },
			lifestyle: { prompt: P.lifestyle.desk.prompt, scene: 'desk' },
			edit: { prompt: P.quick_edits.dark_studio.prompt, quick: 'dark_studio', aspect: '' },
			transparent: { prompt: P.transparent, useRef: true },
			layers: { prompt: P.layers, maxImages: data.defaults.layerMax, ocr: false, size: 'auto', format: 'png' },
			ad: { headline: '', subtitle: '', cta: '', style: 'clean', format: 'square', extra: '', prompt: '', dirty: false },
			free: { prompt: '', useRef: true },
		},
		common: { size: data.defaults.size, aspect: '', format: data.defaults.outputFormat, background: '', count: data.defaults.count },
		selected: null,
		jobError: null,
		running: null,
		bg: 'checker',
		bgColor: '#ffffff',
		compare: false,
		comparePos: 50,
		layersJob: null,
		hiddenLayers: {},
	};

	const els = {};
	let timer = null;

	/* ================================================================ Boot */

	function boot() {
		if ( ! data.configured ) {
			mount( root, onboarding() );
			return;
		}
		els.list = h( 'div', { class: 'sdst-product-list', role: 'listbox', 'aria-label': __( 'Products', 'seedream-studio-for-woocommerce' ) } );
		els.more = h( 'div', { class: 'sdst-mt' } );
		els.main = h( 'main', { class: 'sdst-main' } );
		mount( root, h( 'div', { class: 'sdst-studio' }, renderSidebar(), els.main ) );
		renderEmptyMain();
		loadCategories();
		loadProducts( true );

		const params = new URLSearchParams( window.location.search );
		const productId = parseInt( params.get( 'product' ) || '0', 10 );
		if ( productId ) {
			selectProduct( productId, parseInt( params.get( 'result' ) || '0', 10 ), parseInt( params.get( 'job' ) || '0', 10 ) );
		}
	}

	/* ================================================================ Sidebar */

	function renderSidebar() {
		const search = h( 'input', {
			type: 'search',
			class: 'sdst-input',
			placeholder: __( 'Search name, SKU or #ID', 'seedream-studio-for-woocommerce' ),
			'aria-label': __( 'Search products', 'seedream-studio-for-woocommerce' ),
			onInput: debounce( ( e ) => {
				S.products.search = e.target.value;
				loadProducts( true );
			}, 350 ),
		} );
		els.category = h(
			'select',
			{
				class: 'sdst-input sdst-mt',
				'aria-label': __( 'Category', 'seedream-studio-for-woocommerce' ),
				onChange: ( e ) => {
					S.products.category = parseInt( e.target.value, 10 ) || 0;
					loadProducts( true );
				},
			},
			h( 'option', { value: '0' }, __( 'All categories', 'seedream-studio-for-woocommerce' ) )
		);
		return h(
			'aside',
			{ class: 'sdst-sidebar' },
			h( 'h2', { class: 'sdst-h3' }, __( 'Products', 'seedream-studio-for-woocommerce' ) ),
			h( 'div', { class: 'sdst-search' }, icon( 'search' ), search ),
			els.category,
			els.list,
			els.more
		);
	}

	function loadCategories() {
		api( '/categories' )
			.then( ( cats ) => {
				S.categories = cats;
				cats.forEach( ( c ) => els.category.appendChild( h( 'option', { value: String( c.id ) }, c.name + ' (' + c.count + ')' ) ) );
			} )
			.catch( () => {} );
	}

	function loadProducts( reset ) {
		if ( reset ) {
			S.products.page = 1;
			S.products.items = [];
		}
		S.products.loading = true;
		renderProductList();
		api( '/products' + qs( { search: S.products.search, category: S.products.category, page: S.products.page, per_page: 20 } ) )
			.then( ( res ) => {
				S.products.items = S.products.items.concat( res.items );
				S.products.pages = res.pages;
			} )
			.catch( ( e ) => toast( window.SDST.errText( e ), 'error' ) )
			.finally( () => {
				S.products.loading = false;
				renderProductList();
			} );
	}

	function renderProductList() {
		const items = S.products.items.map( ( p ) =>
			h(
				'button',
				{
					type: 'button',
					role: 'option',
					'aria-selected': String( !! ( S.product && S.product.id === p.id ) ),
					class: 'sdst-product-item' + ( S.product && S.product.id === p.id ? ' is-selected' : '' ),
					onClick: () => selectProduct( p.id ),
				},
				p.thumb ? h( 'img', { class: 'sdst-thumb', src: p.thumb, alt: '', loading: 'lazy' } ) : h( 'span', { class: 'sdst-thumb is-placeholder' }, icon( 'box' ) ),
				h( 'span', { class: 'sdst-product-meta' }, h( 'span', { class: 'sdst-product-name' }, p.name ), h( 'span', { class: 'sdst-product-sku' }, p.sku ? 'SKU ' + p.sku : '#' + p.id ) )
			)
		);
		if ( ! items.length && ! S.products.loading ) {
			items.push( h( 'p', { class: 'sdst-help' }, __( 'No products found.', 'seedream-studio-for-woocommerce' ) ) );
		}
		mount( els.list, items );
		mount(
			els.more,
			S.products.loading
				? h( 'div', { class: 'sdst-row sdst-muted' }, h( 'span', { class: 'sdst-spinner' } ), __( 'Loading…', 'seedream-studio-for-woocommerce' ) )
				: S.products.page < S.products.pages
				? button( __( 'Load more', 'seedream-studio-for-woocommerce' ), () => {
						S.products.page++;
						loadProducts( false );
				  }, { small: true } )
				: null
		);
	}

	/* ================================================================ Product */

	function renderEmptyMain() {
		mount(
			els.main,
			h(
				'div',
				{ class: 'sdst-card' },
				empty( 'box', __( 'Choose a product to start', 'seedream-studio-for-woocommerce' ), __( 'Select a WooCommerce product on the left. Its photos are used as references for every generation, and the results are saved to the media library linked to the product.', 'seedream-studio-for-woocommerce' ) )
			)
		);
	}

	async function selectProduct( id, resultId = 0, jobId = 0 ) {
		if ( S.running ) {
			toast( __( 'Wait until the current generation finishes.', 'seedream-studio-for-woocommerce' ), 'error' );
			return;
		}
		mount( els.main, h( 'div', { class: 'sdst-card sdst-loading-screen' }, h( 'span', { class: 'sdst-spinner' } ), __( 'Loading product…', 'seedream-studio-for-woocommerce' ) ) );
		try {
			S.product = await api( '/products/' + id );
		} catch ( e ) {
			mount( els.main, errorCallout( e ) );
			return;
		}
		S.reference = S.product.images[ 0 ] || null;
		S.referenceJobId = 0;
		S.jobError = null;
		S.layersJob = null;
		S.hiddenLayers = {};
		S.selected = S.product.versions.find( ( v ) => v.id === resultId ) || S.product.versions[ 0 ] || null;
		renderProductList();
		renderMain();
		if ( jobId ) {
			try {
				const job = await api( '/jobs/' + jobId );
				if ( job.mode === 'layers' && job.layers ) {
					S.mode = 'layers';
					S.layersJob = job;
					renderMain();
				}
			} catch ( e ) {}
		}
	}

	async function refreshProduct() {
		if ( ! S.product ) {
			return;
		}
		try {
			const fresh = await api( '/products/' + S.product.id );
			S.product = fresh;
			if ( S.selected ) {
				S.selected = fresh.versions.find( ( v ) => v.id === S.selected.id ) || S.selected;
			}
		} catch ( e ) {}
		renderProductBar();
		renderRefs();
		renderVersions();
		renderActions();
	}

	function renderMain() {
		els.productBar = h( 'section', { class: 'sdst-card' } );
		els.modes = h( 'div', { class: 'sdst-modes', role: 'tablist', 'aria-label': __( 'Generation modes', 'seedream-studio-for-woocommerce' ) } );
		els.workspace = h( 'div' );
		els.actions = h( 'div' );
		els.layers = h( 'div' );
		els.controls = h( 'section', { class: 'sdst-card' } );
		els.versions = h( 'section', { class: 'sdst-card' } );
		mount( els.main, els.productBar, els.modes, els.workspace, els.actions, els.layers, els.controls, els.versions );
		renderProductBar();
		renderModes();
		renderWorkspace();
		renderActions();
		renderLayers();
		renderControls();
		renderVersions();
	}

	function renderProductBar() {
		const p = S.product;
		els.refs = h( 'div', { class: 'sdst-refs', role: 'radiogroup', 'aria-label': __( 'Reference image', 'seedream-studio-for-woocommerce' ) } );
		mount(
			els.productBar,
			h(
				'div',
				{ class: 'sdst-product-bar' },
				p.images[ 0 ] ? h( 'img', { class: 'sdst-thumb', src: p.images[ 0 ].thumb, alt: '' } ) : h( 'span', { class: 'sdst-thumb is-placeholder' }, icon( 'box' ) ),
				h(
					'div',
					null,
					h( 'h2', null, p.name ),
					h( 'div', { class: 'sdst-row sdst-small sdst-muted' }, p.sku ? h( 'span', null, 'SKU ' + p.sku ) : null, h( 'span', null, '#' + p.id ), p.categories.length ? h( 'span', null, p.categories.join( ', ' ) ) : null )
				),
				h( 'span', { class: 'sdst-spacer' } ),
				p.has_saved_original ? button( __( 'Restore original', 'seedream-studio-for-woocommerce' ), restoreOriginal, { icon: 'undo', small: true } ) : null,
				h( 'a', { class: 'sdst-btn is-small', href: p.edit_link }, icon( 'edit' ), __( 'Edit product', 'seedream-studio-for-woocommerce' ) )
			),
			h( 'h3', { class: 'sdst-h3 sdst-mt' }, __( 'Reference image', 'seedream-studio-for-woocommerce' ) ),
			els.refs
		);
		renderRefs();
	}

	function renderRefs() {
		if ( ! els.refs ) {
			return;
		}
		const p = S.product;
		const items = p.images.slice();
		if ( p.has_saved_original && p.original_image && ! items.some( ( i ) => i.id === p.original_image.id ) ) {
			items.unshift( p.original_image );
		}
		if ( S.reference && ! items.some( ( i ) => i.id === S.reference.id ) ) {
			items.push( Object.assign( {}, S.reference, { role: 'generated' } ) );
		}
		const roleLabel = ( img ) => {
			if ( p.original_image && img.id === p.original_image.id && p.has_saved_original ) {
				return __( 'Original', 'seedream-studio-for-woocommerce' );
			}
			if ( img.role === 'featured' ) {
				return __( 'Main', 'seedream-studio-for-woocommerce' );
			}
			if ( img.role === 'generated' || img.generated ) {
				return __( 'Generated', 'seedream-studio-for-woocommerce' );
			}
			return __( 'Gallery', 'seedream-studio-for-woocommerce' );
		};
		if ( ! items.length ) {
			mount( els.refs, h( 'p', { class: 'sdst-callout is-warn' }, __( 'This product has no images. Add a main image to the product, or use the Free prompt / Transparent modes without a reference.', 'seedream-studio-for-woocommerce' ) ) );
			return;
		}
		mount(
			els.refs,
			items.map( ( img ) =>
				h(
					'button',
					{
						type: 'button',
						role: 'radio',
						'aria-checked': String( !! ( S.reference && S.reference.id === img.id ) ),
						'aria-label': roleLabel( img ) + ' — ' + img.title,
						class: 'sdst-ref' + ( S.reference && S.reference.id === img.id ? ' is-selected' : '' ),
						onClick: () => {
							S.reference = img;
							S.referenceJobId = img.generated ? jobIdForAttachment( img.id ) : 0;
							renderRefs();
							renderWorkspace();
							renderVersions();
						},
					},
					h( 'img', { src: img.thumb || img.full, alt: '' } ),
					h( 'span', { class: 'sdst-ref-tag' }, roleLabel( img ) )
				)
			)
		);
	}

	function jobIdForAttachment( attachmentId ) {
		const v = ( S.product.versions || [] ).find( ( x ) => x.attachment_id === attachmentId );
		return v ? v.job_id : 0;
	}

	async function restoreOriginal() {
		const ok = await confirmDialog(
			__( 'Restore original images?', 'seedream-studio-for-woocommerce' ),
			__( 'The product main image and gallery will be restored to how they were before Seedream Studio changed them. Generated images stay in the media library.', 'seedream-studio-for-woocommerce' ),
			__( 'Restore', 'seedream-studio-for-woocommerce' )
		);
		if ( ! ok ) {
			return;
		}
		try {
			await api( '/products/' + S.product.id + '/restore', { method: 'POST' } );
			toast( __( 'Original images restored.', 'seedream-studio-for-woocommerce' ), 'success' );
			await refreshProduct();
		} catch ( e ) {
			toast( window.SDST.errText( e ), 'error' );
		}
	}

	/* ================================================================ Modes */

	function renderModes() {
		const buttons = MODES.map( ( mode ) =>
			h(
				'button',
				{
					type: 'button',
					role: 'tab',
					id: 'sdst-tab-' + mode,
					'aria-selected': String( S.mode === mode ),
					tabindex: S.mode === mode ? '0' : '-1',
					class: 'sdst-mode',
					onClick: () => setMode( mode ),
					onKeydown: ( e ) => {
						const idx = MODES.indexOf( mode );
						if ( e.key === 'ArrowRight' || e.key === 'ArrowLeft' ) {
							e.preventDefault();
							const next = MODES[ ( idx + ( e.key === 'ArrowRight' ? 1 : -1 ) + MODES.length ) % MODES.length ];
							setMode( next );
							document.getElementById( 'sdst-tab-' + next ).focus();
						}
					},
				},
				h( 'span', { class: 'sdst-mode-icon' }, icon( MODE_ICONS[ mode ], 18 ) ),
				h( 'span', { class: 'sdst-mode-label' }, data.modes[ mode ] )
			)
		);
		mount( els.modes, buttons );
	}

	function setMode( mode ) {
		if ( S.mode === mode ) {
			return;
		}
		S.mode = mode;
		S.jobError = null;
		renderModes();
		renderWorkspace();
		renderLayers();
		renderControls();
		if ( mode === 'ad' && ! S.form.ad.prompt ) {
			buildAdPrompt();
		}
	}

	/* ================================================================ Workspace */

	function resultImage() {
		return S.selected && S.selected.image ? S.selected.image : null;
	}

	function renderWorkspace() {
		const ref = S.reference;
		const res = resultImage();
		const bgClass = S.bg === 'custom' ? '' : ' bg-' + S.bg;
		const bgStyle = S.bg === 'custom' ? { background: S.bgColor } : null;

		const bgControls = h(
			'div',
			{ class: 'sdst-toolbar' },
			h(
				'div',
				{ class: 'sdst-segment', role: 'group', 'aria-label': __( 'Preview background', 'seedream-studio-for-woocommerce' ) },
				[
					[ 'checker', __( 'Grid', 'seedream-studio-for-woocommerce' ) ],
					[ 'white', __( 'White', 'seedream-studio-for-woocommerce' ) ],
					[ 'black', __( 'Black', 'seedream-studio-for-woocommerce' ) ],
					[ 'custom', __( 'Color', 'seedream-studio-for-woocommerce' ) ],
				].map( ( [ key, label ] ) =>
					h(
						'button',
						{
							type: 'button',
							'aria-pressed': String( S.bg === key ),
							onClick: () => {
								S.bg = key;
								renderWorkspace();
							},
						},
						label
					)
				)
			),
			S.bg === 'custom'
				? h( 'input', {
						type: 'color',
						class: 'sdst-color',
						value: S.bgColor,
						'aria-label': __( 'Custom background color', 'seedream-studio-for-woocommerce' ),
						onInput: ( e ) => {
							S.bgColor = e.target.value;
							renderWorkspace();
						},
				  } )
				: null,
			h( 'span', { class: 'sdst-spacer' } ),
			res && ref
				? button( S.compare ? __( 'Side by side', 'seedream-studio-for-woocommerce' ) : __( 'Before / after', 'seedream-studio-for-woocommerce' ), () => {
						S.compare = ! S.compare;
						renderWorkspace();
				  }, { icon: 'compare', small: true, pressed: S.compare } )
				: null,
			res
				? h(
						'button',
						{ type: 'button', class: 'sdst-icon-btn', title: __( 'View full size', 'seedream-studio-for-woocommerce' ), 'aria-label': __( 'View full size', 'seedream-studio-for-woocommerce' ), onClick: () => lightbox( res.full, res.title, previewBg( S.bg, S.bgColor ) ) },
						icon( 'zoom' )
				  )
				: null
		);

		let resultStage;
		if ( S.running ) {
			resultStage = h(
				'div',
				{ class: 'sdst-stage' + bgClass, style: bgStyle },
				res ? h( 'img', { src: res.medium || res.full, alt: '' } ) : null,
				h(
					'div',
					{ class: 'sdst-generating' },
					h( 'span', { class: 'sdst-spinner' } ),
					h( 'div', null, S.mode === 'layers' ? __( 'Decomposing into layers…', 'seedream-studio-for-woocommerce' ) : sprintf( /* translators: %s: model name. */ __( 'Generating with %s…', 'seedream-studio-for-woocommerce' ), data.modelLabel ) ),
					( els.elapsed = h( 'small', null, elapsedText() ) ),
					h( 'small', null, __( 'Results are saved automatically, even if you close this tab.', 'seedream-studio-for-woocommerce' ) )
				)
			);
		} else if ( S.jobError ) {
			resultStage = h(
				'div',
				{ class: 'sdst-stage' },
				h(
					'div',
					{ class: 'sdst-stage-empty' },
					errorCallout( S.jobError.error_message || __( 'The generation failed.', 'seedream-studio-for-woocommerce' ) ),
					S.jobError.status === 'interrupted'
						? h( 'p', { class: 'sdst-help' }, __( 'The result is uncertain: check History before retrying to avoid paying twice.', 'seedream-studio-for-woocommerce' ) )
						: null,
					S.jobError.can_retry_download
						? h( 'p', { class: 'sdst-help' }, __( 'The image was generated by BytePlus but not saved. Retry the download: it does not send a new request.', 'seedream-studio-for-woocommerce' ) )
						: null,
					h( 'div', { class: 'sdst-row' }, S.jobError.can_retry_download ? button( __( 'Retry download', 'seedream-studio-for-woocommerce' ), () => retryDownload( S.jobError.id ), { icon: 'download', variant: 'primary' } ) : null, button( __( 'Retry', 'seedream-studio-for-woocommerce' ), () => retryJob( S.jobError.id ), { icon: 'refresh' } ), button( __( 'Dismiss', 'seedream-studio-for-woocommerce' ), () => {
						S.jobError = null;
						renderWorkspace();
					}, { variant: 'ghost' } ) )
				)
			);
		} else if ( res ) {
			resultStage = h( 'div', { class: 'sdst-stage' + bgClass, style: bgStyle }, h( 'img', { src: res.medium || res.full, alt: res.title, onClick: () => lightbox( res.full, res.title, previewBg( S.bg, S.bgColor ) ) } ) );
		} else {
			resultStage = h(
				'div',
				{ class: 'sdst-stage' },
				h( 'div', { class: 'sdst-stage-empty' }, icon( 'sparkles' ), h( 'strong', null, __( 'Your result will appear here', 'seedream-studio-for-woocommerce' ) ), __( 'Pick a mode, review the prompt and click Generate.', 'seedream-studio-for-woocommerce' ) )
			);
		}

		const refStage = ref
			? h( 'div', { class: 'sdst-stage' }, h( 'img', { src: ref.medium || ref.full, alt: ref.title, onClick: () => lightbox( ref.full, ref.title ) } ) )
			: h( 'div', { class: 'sdst-stage' }, h( 'div', { class: 'sdst-stage-empty' }, icon( 'image' ), __( 'No reference image selected', 'seedream-studio-for-woocommerce' ) ) );

		if ( S.compare && res && ref && ! S.running ) {
			const wrap = h(
				'div',
				{ class: 'sdst-compare', style: { '--pos': S.comparePos + '%', background: previewBg( S.bg, S.bgColor ) } },
				h( 'img', { src: ref.medium || ref.full, alt: '' } ),
				h( 'img', { class: 'sdst-compare-top', src: res.medium || res.full, alt: '' } ),
				h( 'span', { class: 'sdst-compare-handle' } ),
				h( 'span', { class: 'sdst-compare-label is-left' }, __( 'Before', 'seedream-studio-for-woocommerce' ) ),
				h( 'span', { class: 'sdst-compare-label is-right' }, __( 'After', 'seedream-studio-for-woocommerce' ) )
			);
			wrap.style.setProperty( '--pos', S.comparePos + '%' );
			const range = h( 'input', {
				type: 'range',
				min: '0',
				max: '100',
				value: String( S.comparePos ),
				'aria-label': __( 'Before / after position', 'seedream-studio-for-woocommerce' ),
				onInput: ( e ) => {
					S.comparePos = parseInt( e.target.value, 10 );
					wrap.style.setProperty( '--pos', S.comparePos + '%' );
				},
			} );
			wrap.appendChild( range );
			mount( els.workspace, h( 'div', { class: 'sdst-panel' }, h( 'div', { class: 'sdst-panel-head' }, __( 'Before / after', 'seedream-studio-for-woocommerce' ), h( 'span', { class: 'sdst-spacer' } ), bgControls ), wrap ) );
			return;
		}

		mount(
			els.workspace,
			h(
				'div',
				{ class: 'sdst-workspace' },
				h(
					'div',
					{ class: 'sdst-panel' },
					h( 'div', { class: 'sdst-panel-head' }, icon( 'image' ), __( 'Reference', 'seedream-studio-for-woocommerce' ), ref && ref.generated ? h( 'span', { class: 'sdst-badge is-accent' }, __( 'Generated version', 'seedream-studio-for-woocommerce' ) ) : null ),
					refStage
				),
				h(
					'div',
					{ class: 'sdst-panel' },
					h(
						'div',
						{ class: 'sdst-panel-head' },
						icon( 'sparkles' ),
						__( 'Result', 'seedream-studio-for-woocommerce' ),
						S.selected && S.selected.has_alpha ? h( 'span', { class: 'sdst-badge is-accent' }, __( 'Alpha channel', 'seedream-studio-for-woocommerce' ) ) : null,
						S.selected ? h( 'span', { class: 'sdst-badge' }, S.selected.width + '×' + S.selected.height ) : null
					),
					h( 'div', { style: { padding: '8px 12px', borderBottom: '1px solid var(--sdst-border)' } }, bgControls ),
					resultStage
				)
			)
		);
	}

	function elapsedText() {
		if ( ! S.running ) {
			return '';
		}
		const secs = Math.round( ( Date.now() - S.running.started ) / 1000 );
		const step = S.running.total > 1 ? sprintf( /* translators: 1: current request, 2: total requests. */ __( 'Request %1$d of %2$d', 'seedream-studio-for-woocommerce' ), S.running.index + 1, S.running.total ) + ' · ' : '';
		/* translators: %d: seconds. */
		return step + sprintf( __( '%d s elapsed', 'seedream-studio-for-woocommerce' ), secs );
	}

	/* ================================================================ Result actions */

	function renderActions() {
		const r = S.selected;
		if ( ! r || S.running ) {
			mount( els.actions );
			return;
		}
		const isLayerPart = r.kind === 'layer' || r.kind === 'layer_base';
		const review = h(
			'div',
			{ class: 'sdst-segment', role: 'group', 'aria-label': __( 'Review status', 'seedream-studio-for-woocommerce' ) },
			[ 'approved', 'needs_review', 'discarded' ].map( ( st ) =>
				h( 'button', { type: 'button', 'aria-pressed': String( r.review_status === st ), onClick: () => setReview( r, st ) }, statusLabel( st ) )
			)
		);
		mount(
			els.actions,
			h(
				'section',
				{ class: 'sdst-card' },
				h(
					'div',
					{ class: 'sdst-result-actions' },
					h( 'a', { class: 'sdst-btn is-small', href: r.download_url, download: '' }, icon( 'download' ), __( 'Download', 'seedream-studio-for-woocommerce' ) ),
					button( __( 'Full size', 'seedream-studio-for-woocommerce' ), () => lightbox( r.image.full, r.image.title, previewBg( S.bg, S.bgColor ) ), { icon: 'zoom', small: true } ),
					button( __( 'Edit this image', 'seedream-studio-for-woocommerce' ), () => editThis( r ), { icon: 'wand', small: true, variant: 'secondary' } ),
					button( r.is_marketing ? __( 'Marketing asset ✓', 'seedream-studio-for-woocommerce' ) : __( 'Save as marketing asset', 'seedream-studio-for-woocommerce' ), () => toggleMarketing( r ), { icon: 'bookmark', small: true, pressed: r.is_marketing } ),
					h( 'span', { class: 'sdst-divider' } ),
					isLayerPart ? null : button( r.is_featured ? __( 'Main image ✓', 'seedream-studio-for-woocommerce' ) : __( 'Set as main image', 'seedream-studio-for-woocommerce' ), () => setFeatured( r ), { icon: 'star', small: true, disabled: r.is_featured } ),
					isLayerPart ? null : button( r.in_gallery ? __( 'Remove from gallery', 'seedream-studio-for-woocommerce' ) : __( 'Add to gallery', 'seedream-studio-for-woocommerce' ), () => toggleGallery( r ), { icon: 'plus', small: true } ),
					h( 'span', { class: 'sdst-spacer' } ),
					review,
					button( __( 'Delete', 'seedream-studio-for-woocommerce' ), () => deleteResult( r ), { icon: 'trash', small: true, variant: 'danger' } )
				),
				h( 'p', { class: 'sdst-help sdst-mt' }, __( 'Review every result before using it: the model is asked to keep the product unchanged, but exact fidelity is not guaranteed.', 'seedream-studio-for-woocommerce' ) )
			)
		);
	}

	function editThis( r ) {
		S.reference = r.image;
		S.referenceJobId = r.job_id;
		if ( S.mode !== 'edit' ) {
			setMode( 'edit' );
		}
		renderRefs();
		renderWorkspace();
		renderVersions();
		toast( __( 'This version is now the reference for the next edit.', 'seedream-studio-for-woocommerce' ) );
		els.controls.scrollIntoView( { behavior: 'smooth', block: 'start' } );
	}

	async function resultCall( r, path, opts, message ) {
		try {
			const updated = await api( '/results/' + r.id + path, opts );
			if ( updated && updated.id ) {
				S.selected = Object.assign( {}, S.selected, updated );
			}
			if ( message ) {
				toast( message, 'success' );
			}
			await refreshProduct();
		} catch ( e ) {
			toast( window.SDST.errText( e ), 'error' );
		}
	}

	function setReview( r, status ) {
		resultCall( r, '/review', { method: 'POST', data: { status } } );
	}

	function toggleMarketing( r ) {
		resultCall( r, '/marketing', { method: 'POST', data: { value: ! r.is_marketing } }, r.is_marketing ? __( 'Removed from marketing assets.', 'seedream-studio-for-woocommerce' ) : __( 'Saved as marketing asset.', 'seedream-studio-for-woocommerce' ) );
	}

	async function setFeatured( r ) {
		const ok = await confirmDialog(
			__( 'Set as main product image?', 'seedream-studio-for-woocommerce' ),
			__( 'The current main image is remembered, so you can restore the original at any time. Nothing is deleted.', 'seedream-studio-for-woocommerce' ),
			__( 'Set as main image', 'seedream-studio-for-woocommerce' )
		);
		if ( ok ) {
			resultCall( r, '/featured', { method: 'POST' }, __( 'Main product image updated.', 'seedream-studio-for-woocommerce' ) );
		}
	}

	function toggleGallery( r ) {
		resultCall( r, '/gallery', { method: 'POST', data: { action: r.in_gallery ? 'remove' : 'add' } }, r.in_gallery ? __( 'Removed from the product gallery.', 'seedream-studio-for-woocommerce' ) : __( 'Added to the product gallery.', 'seedream-studio-for-woocommerce' ) );
	}

	async function deleteResult( r ) {
		const ok = await confirmDialog(
			__( 'Delete this generated image?', 'seedream-studio-for-woocommerce' ),
			__( 'The image file is permanently deleted from the media library. Original product photos are never affected.', 'seedream-studio-for-woocommerce' ),
			__( 'Delete', 'seedream-studio-for-woocommerce' ),
			'danger'
		);
		if ( ! ok ) {
			return;
		}
		try {
			await api( '/results/' + r.id, { method: 'DELETE' } );
			toast( __( 'Image deleted.', 'seedream-studio-for-woocommerce' ), 'success' );
			if ( S.reference && S.reference.id === r.attachment_id ) {
				S.reference = S.product.images[ 0 ] || null;
				S.referenceJobId = 0;
			}
			S.selected = null;
			await refreshProduct();
			S.selected = S.product.versions[ 0 ] || null;
			renderWorkspace();
			renderActions();
			renderVersions();
		} catch ( e ) {
			toast( window.SDST.errText( e ), 'error' );
		}
	}

	/* ================================================================ Layers */

	function renderLayers() {
		const job = S.layersJob;
		if ( S.mode !== 'layers' || ! job || ! job.layers ) {
			mount( els.layers );
			return;
		}
		const { base, layers } = job.layers;
		const canvas = h( 'canvas', { 'aria-label': __( 'Layer reconstruction', 'seedream-studio-for-woocommerce' ) } );
		const list = h( 'div', { class: 'sdst-layer-list' } );

		const all = ( base ? [ Object.assign( { isBase: true }, base ) ] : [] ).concat( layers );
		const rows = all.map( ( layer ) => {
			const key = String( layer.attachment_id );
			const visible = ! S.hiddenLayers[ key ];
			const ocr = layer.text_recognition && layer.text_recognition.text ? layer.text_recognition.text : '';
			const bbox = layer.bounding_box && layer.bounding_box.absolute ? '[' + layer.bounding_box.absolute.join( ', ' ) + ']' : '';
			return h(
				'div',
				{ class: 'sdst-layer' + ( visible ? '' : ' is-hidden' ) },
				h( 'input', {
					type: 'checkbox',
					checked: visible,
					'aria-label': sprintf( /* translators: %s: layer name. */ __( 'Show layer %s', 'seedream-studio-for-woocommerce' ), layer.isBase ? __( 'Base image', 'seedream-studio-for-woocommerce' ) : layer.name ),
					onChange: ( e ) => {
						S.hiddenLayers[ key ] = ! e.target.checked;
						renderLayers();
					},
				} ),
				h( 'img', { src: layer.thumb || layer.url, alt: '', loading: 'lazy' } ),
				h(
					'div',
					null,
					h( 'div', { class: 'sdst-layer-name' }, layer.isBase ? __( 'Base image', 'seedream-studio-for-woocommerce' ) : '#' + layer.z_index + ' · ' + ( layer.name || __( 'Layer', 'seedream-studio-for-woocommerce' ) ) ),
					layer.description ? h( 'div', { class: 'sdst-layer-desc' }, layer.description ) : null,
					h( 'div', { class: 'sdst-layer-desc' }, layer.width + '×' + layer.height + ( bbox ? ' · bbox ' + bbox : '' ) ),
					ocr ? h( 'div', { class: 'sdst-layer-ocr' }, 'OCR: ' + ocr ) : null
				)
			);
		} );
		mount( list, rows );

		mount(
			els.layers,
			h(
				'section',
				{ class: 'sdst-card' },
				h(
					'header',
					{ class: 'sdst-card-head' },
					h( 'h2', null, sprintf( /* translators: %d: number of layers. */ _n( 'Layer decomposition · %d layer', 'Layer decomposition · %d layers', layers.length, 'seedream-studio-for-woocommerce' ), layers.length ) ),
					h(
						'div',
						{ class: 'sdst-row' },
						job.zip_url ? h( 'a', { class: 'sdst-btn is-small is-secondary', href: job.zip_url }, icon( 'download' ), __( 'Download ZIP (PNG + JSON)', 'seedream-studio-for-woocommerce' ) ) : null,
						button( __( 'Download composition', 'seedream-studio-for-woocommerce' ), () => downloadCanvas( canvas ), { icon: 'image', small: true } )
					)
				),
				h(
					'div',
					{ class: 'sdst-layers' },
					h( 'div', { class: 'sdst-canvas-wrap' }, canvas ),
					h( 'div', null, h( 'p', { class: 'sdst-help' }, __( 'Toggle layers to rebuild the composition with the real coordinates (bounding_box) and order (z_index) returned by the API.', 'seedream-studio-for-woocommerce' ) ), list )
				)
			)
		);
		drawLayers( canvas, base, layers );
	}

	const imageCache = {};

	function loadImage( url ) {
		if ( ! imageCache[ url ] ) {
			imageCache[ url ] = new Promise( ( resolve, reject ) => {
				const img = new Image();
				img.onload = () => resolve( img );
				img.onerror = reject;
				img.src = url;
			} );
		}
		return imageCache[ url ];
	}

	async function drawLayers( canvas, base, layers ) {
		try {
			const baseImg = base ? await loadImage( base.url ) : null;
			const width = base ? base.width || baseImg.naturalWidth : 1024;
			const height = base ? base.height || baseImg.naturalHeight : 1024;
			canvas.width = width;
			canvas.height = height;
			const ctx = canvas.getContext( '2d' );
			ctx.clearRect( 0, 0, width, height );
			if ( baseImg && ! S.hiddenLayers[ String( base.attachment_id ) ] ) {
				ctx.drawImage( baseImg, 0, 0, width, height );
			}
			const sorted = layers.slice().sort( ( a, b ) => a.z_index - b.z_index );
			for ( const layer of sorted ) {
				if ( S.hiddenLayers[ String( layer.attachment_id ) ] ) {
					continue;
				}
				const img = await loadImage( layer.url );
				const abs = layer.bounding_box && layer.bounding_box.absolute;
				const norm = layer.bounding_box && layer.bounding_box.normalized;
				if ( abs ) {
					ctx.drawImage( img, abs[ 0 ], abs[ 1 ], abs[ 2 ] - abs[ 0 ], abs[ 3 ] - abs[ 1 ] );
				} else if ( norm ) {
					ctx.drawImage( img, ( norm[ 0 ] / 1000 ) * width, ( norm[ 1 ] / 1000 ) * height, ( ( norm[ 2 ] - norm[ 0 ] ) / 1000 ) * width, ( ( norm[ 3 ] - norm[ 1 ] ) / 1000 ) * height );
				} else {
					ctx.drawImage( img, 0, 0, width, height );
				}
			}
		} catch ( e ) {
			toast( __( 'Some layers could not be loaded for the preview.', 'seedream-studio-for-woocommerce' ), 'error' );
		}
	}

	function downloadCanvas( canvas ) {
		try {
			canvas.toBlob( ( blob ) => {
				if ( ! blob ) {
					return;
				}
				const a = h( 'a', { href: URL.createObjectURL( blob ), download: 'seedream-composition.png' } );
				document.body.appendChild( a );
				a.click();
				setTimeout( () => {
					URL.revokeObjectURL( a.href );
					a.remove();
				}, 1000 );
			}, 'image/png' );
		} catch ( e ) {
			toast( __( 'The browser blocked exporting the composition (images served from another domain). Use the ZIP download instead.', 'seedream-studio-for-woocommerce' ), 'error' );
		}
	}

	/* ================================================================ Controls */

	function field( label, control, help, full ) {
		return h( 'div', { class: 'sdst-field' + ( full ? ' is-full' : '' ) }, h( 'label', null, label, control ), help ? h( 'p', { class: 'sdst-help' }, help ) : null );
	}

	function select( value, options, onChange, ariaLabel, disabled ) {
		return h(
			'select',
			{ class: 'sdst-input', 'aria-label': ariaLabel, disabled: !! disabled, onChange: ( e ) => onChange( e.target.value ) },
			options.map( ( [ v, l ] ) => h( 'option', { value: v, selected: String( v ) === String( value ) }, l ) )
		);
	}

	function renderControls() {
		if ( ! els.controls ) {
			return;
		}
		const m = S.mode;
		const f = S.form[ m ];

		els.prompt = h( 'textarea', {
			class: 'sdst-input sdst-prompt',
			id: 'sdst-prompt',
			rows: '5',
			maxlength: '4000',
			placeholder: m === 'layers' ? __( 'Optional: describe which elements to separate. Leave empty to separate all main elements.', 'seedream-studio-for-woocommerce' ) : __( 'Describe the image you want…', 'seedream-studio-for-woocommerce' ),
			onInput: ( e ) => {
				f.prompt = e.target.value;
				if ( m === 'ad' ) {
					f.dirty = true;
				}
			},
		} );
		els.prompt.value = f.prompt || '';

		const pre = [];
		if ( m === 'lifestyle' ) {
			pre.push(
				h(
					'div',
					{ class: 'sdst-chips', role: 'group', 'aria-label': __( 'Scenes', 'seedream-studio-for-woocommerce' ) },
					Object.keys( P.lifestyle ).map( ( key ) =>
						h( 'button', { type: 'button', class: 'sdst-chip', 'aria-pressed': String( f.scene === key ), onClick: () => {
							f.scene = key;
							f.prompt = P.lifestyle[ key ].prompt;
							renderControls();
						} }, P.lifestyle[ key ].label )
					)
				)
			);
		}
		if ( m === 'edit' ) {
			pre.push(
				h( 'div', { class: 'sdst-callout' }, icon( 'wand' ), ' ', __( 'Consecutive editing: each edit uses the selected version as reference. After every edit the new result becomes the reference automatically, so you can chain changes. Pick any version below to branch from it.', 'seedream-studio-for-woocommerce' ) ),
				h(
					'div',
					{ class: 'sdst-chips', role: 'group', 'aria-label': __( 'Quick edits', 'seedream-studio-for-woocommerce' ) },
					Object.keys( P.quick_edits ).map( ( key, i ) =>
						h( 'button', { type: 'button', class: 'sdst-chip', 'aria-pressed': String( f.quick === key ), onClick: () => {
							f.quick = key;
							f.prompt = P.quick_edits[ key ].prompt;
							f.aspect = P.quick_edits[ key ].aspect || '';
							renderControls();
						} }, h( 'span', { class: 'sdst-chip-num' }, String( i + 1 ) ), P.quick_edits[ key ].label )
					)
				)
			);
		}
		if ( m === 'transparent' || m === 'free' ) {
			pre.push(
				h(
					'label',
					{ class: 'sdst-check' },
					h( 'input', { type: 'checkbox', checked: f.useRef, onChange: ( e ) => {
						f.useRef = e.target.checked;
						if ( m === 'transparent' ) {
							f.prompt = f.useRef ? P.transparent : P.transparent_text;
						}
						renderControls();
					} } ),
					__( 'Use the selected reference image', 'seedream-studio-for-woocommerce' )
				)
			);
			if ( m === 'transparent' ) {
				pre.push( h( 'p', { class: 'sdst-help' }, __( 'Native RGBA output: the request uses background “transparent” and PNG format, and the saved file is checked for a real alpha channel. Preview it on grid, white, black or a custom color.', 'seedream-studio-for-woocommerce' ) ) );
			}
		}
		if ( m === 'ad' ) {
			const adInput = ( key, label, placeholder ) =>
				field( label, h( 'input', { type: 'text', class: 'sdst-input', value: f[ key ], placeholder, maxlength: '120', onInput: ( e ) => {
					f[ key ] = e.target.value;
					if ( ! f.dirty ) {
						debouncedAd();
					}
				} } ) );
			pre.push(
				h(
					'div',
					{ class: 'sdst-grid-3' },
					adInput( 'headline', __( 'Headline', 'seedream-studio-for-woocommerce' ), __( 'SPECIAL OFFER', 'seedream-studio-for-woocommerce' ) ),
					adInput( 'subtitle', __( 'Subtitle', 'seedream-studio-for-woocommerce' ), __( 'Free shipping this week', 'seedream-studio-for-woocommerce' ) ),
					adInput( 'cta', __( 'Call to action', 'seedream-studio-for-woocommerce' ), __( 'SHOP NOW', 'seedream-studio-for-woocommerce' ) )
				),
				h(
					'div',
					{ class: 'sdst-grid-2 sdst-mt' },
					field( __( 'Visual style', 'seedream-studio-for-woocommerce' ), select( f.style, Object.keys( P.ad_styles ).map( ( k ) => [ k, P.ad_styles[ k ] ] ), ( v ) => {
						f.style = v;
						if ( ! f.dirty ) {
							buildAdPrompt();
						}
					} ) ),
					field(
						__( 'Format', 'seedream-studio-for-woocommerce' ),
						h(
							'div',
							{ class: 'sdst-segment' },
							Object.keys( P.ad_formats ).map( ( k ) =>
								h( 'button', { type: 'button', 'aria-pressed': String( f.format === k ), onClick: () => {
									f.format = k;
									if ( ! f.dirty ) {
										buildAdPrompt();
									}
									renderControls();
								} }, P.ad_formats[ k ].label )
							)
						)
					)
				),
				field( __( 'Additional instructions', 'seedream-studio-for-woocommerce' ), h( 'input', { type: 'text', class: 'sdst-input', value: f.extra, onInput: ( e ) => {
					f.extra = e.target.value;
					if ( ! f.dirty ) {
						debouncedAd();
					}
				} } ) ),
				h( 'div', { class: 'sdst-row' }, button( __( 'Rebuild prompt from fields', 'seedream-studio-for-woocommerce' ), () => {
					f.dirty = false;
					buildAdPrompt();
				}, { icon: 'refresh', small: true } ), h( 'span', { class: 'sdst-help' }, __( 'The text is rendered by the AI inside the image; check spelling before publishing.', 'seedream-studio-for-woocommerce' ) ) )
			);
		}

		const left = h(
			'div',
			{ class: 'sdst-field' },
			pre,
			h( 'label', { for: 'sdst-prompt', class: 'sdst-label sdst-mt' }, m === 'layers' ? __( 'Decomposition instructions', 'seedream-studio-for-woocommerce' ) : __( 'Prompt', 'seedream-studio-for-woocommerce' ) ),
			els.prompt,
			h( 'p', { class: 'sdst-help' }, __( 'Every default prompt is editable. Prompts and the reference image are sent to BytePlus.', 'seedream-studio-for-woocommerce' ) )
		);

		mount(
			els.controls,
			h( 'header', { class: 'sdst-card-head' }, h( 'h2', null, data.modes[ m ] ), h( 'span', { class: 'sdst-badge is-accent' }, data.modelLabel ) ),
			h( 'div', { class: 'sdst-controls' }, left, renderParams() )
		);
	}

	const debouncedAd = debounce( () => buildAdPrompt(), 450 );

	function buildAdPrompt() {
		const f = S.form.ad;
		api( '/prompts/ad', { method: 'POST', data: { headline: f.headline, subtitle: f.subtitle, cta: f.cta, style: f.style, format: f.format, extra: f.extra } } )
			.then( ( res ) => {
				f.prompt = res.prompt;
				if ( S.mode === 'ad' && els.prompt ) {
					els.prompt.value = res.prompt;
				}
			} )
			.catch( () => {} );
	}

	function renderParams() {
		const m = S.mode;
		const f = S.form[ m ];
		const c = S.common;
		const items = [];

		if ( m === 'layers' ) {
			const hard = data.defaults.layerHardLimit;
			const supportsMax = !! data.profile.layer_max_images;
			if ( supportsMax ) {
				items.push(
					field(
						__( 'Max images (base + layers)', 'seedream-studio-for-woocommerce' ),
						h( 'input', { type: 'number', class: 'sdst-input', min: '2', max: String( hard ), value: String( f.maxImages ), onInput: ( e ) => {
							f.maxImages = Math.max( 2, Math.min( hard, parseInt( e.target.value, 10 ) || 2 ) );
							updateEstimate();
						} } ),
						/* translators: %d: maximum images allowed in settings. */
						sprintf( __( 'Conservative default. Settings allow up to %d. BytePlus reserves rate limit for this number.', 'seedream-studio-for-woocommerce' ), hard )
					)
				);
			}
			items.push(
				field( __( 'Resolution', 'seedream-studio-for-woocommerce' ), select( f.size, [ [ 'auto', __( 'Auto (from input)', 'seedream-studio-for-woocommerce' ) ], [ '1K', '1K' ], [ '1.5K', '1.5K' ], [ '2K', '2K' ] ], ( v ) => ( f.size = v ) ) ),
				field( __( 'Base image format', 'seedream-studio-for-woocommerce' ), select( f.format, [ [ 'png', 'PNG' ], [ 'jpeg', 'JPEG' ] ], ( v ) => ( f.format = v ) ), __( 'Layers are always transparent PNG.', 'seedream-studio-for-woocommerce' ) )
			);
			if ( data.profile.text_recognition ) {
				items.push( h( 'label', { class: 'sdst-check is-full' }, h( 'input', { type: 'checkbox', checked: f.ocr, onChange: ( e ) => ( f.ocr = e.target.checked ) } ), __( 'Recognize text layers (rich-text OCR)', 'seedream-studio-for-woocommerce' ) ) );
			}
		} else {
			const aspect = m === 'edit' ? f.aspect : c.aspect;
			items.push(
				field( __( 'Resolution', 'seedream-studio-for-woocommerce' ), select( c.size, [ [ '1K', '1K' ], [ '1.5K', '1.5K' ], [ '2K', '2K' ] ], ( v ) => ( c.size = v ) ) )
			);
			if ( m !== 'ad' ) {
				items.push(
					field(
						__( 'Aspect ratio', 'seedream-studio-for-woocommerce' ),
						select( aspect, [ [ '', __( 'Automatic', 'seedream-studio-for-woocommerce' ) ] ].concat( ASPECTS.map( ( a ) => [ a, a + ' · ' + data.sizeTable[ c.size ][ a ] ] ) ), ( v ) => {
							if ( m === 'edit' ) {
								f.aspect = v;
							} else {
								c.aspect = v;
							}
						} )
					)
				);
			}
			items.push(
				field( __( 'Output format', 'seedream-studio-for-woocommerce' ), select( m === 'transparent' ? 'png' : c.format, [ [ 'png', 'PNG' ], [ 'jpeg', 'JPEG' ] ], ( v ) => ( c.format = v ), null, m === 'transparent' ) )
			);
			if ( m !== 'transparent' ) {
				const bgOptions = data.profile.background_values.filter( ( v ) => v !== 'transparent' ).map( ( v ) => [ v, v === 'auto' ? __( 'Automatic', 'seedream-studio-for-woocommerce' ) : __( 'Opaque', 'seedream-studio-for-woocommerce' ) ] );
				items.push( field( __( 'Background', 'seedream-studio-for-woocommerce' ), select( m === 'edit' && ! c.background ? 'opaque' : c.background || bgOptions[ 0 ][ 0 ], bgOptions, ( v ) => ( c.background = v ) ) ) );
			}
			if ( m !== 'edit' ) {
				items.push(
					field(
						__( 'Images', 'seedream-studio-for-woocommerce' ),
						select( c.count, [ [ 1, '1' ], [ 2, '2' ], [ 3, '3' ], [ 4, '4' ] ], ( v ) => {
							c.count = parseInt( v, 10 );
							updateEstimate();
						} ),
						__( 'One request per image.', 'seedream-studio-for-woocommerce' )
					)
				);
			}
		}

		els.estimate = h( 'div', { class: 'sdst-estimate' } );
		els.generate = button( generateLabel(), generate, { variant: 'primary', large: true, icon: MODE_ICONS[ m ] } );
		const wrap = h( 'div', null, h( 'div', { class: 'sdst-params' }, items ), h( 'div', { class: 'sdst-generate-bar' }, els.generate, els.estimate ) );
		updateEstimate();
		updateGenerateButton();
		return wrap;
	}

	function generateLabel() {
		switch ( S.mode ) {
			case 'edit':
				return __( 'Apply edit', 'seedream-studio-for-woocommerce' );
			case 'transparent':
				return __( 'Create transparent PNG', 'seedream-studio-for-woocommerce' );
			case 'layers':
				return __( 'Decompose into layers', 'seedream-studio-for-woocommerce' );
			case 'ad':
				return __( 'Create ad creative', 'seedream-studio-for-woocommerce' );
			default:
				return __( 'Generate', 'seedream-studio-for-woocommerce' );
		}
	}

	function imagesRequested() {
		if ( S.mode === 'layers' ) {
			return data.profile.layer_max_images ? S.form.layers.maxImages : data.profile.layer_max_layers + 1;
		}
		return S.mode === 'edit' ? 1 : S.common.count;
	}

	function updateEstimate() {
		if ( ! els.estimate ) {
			return;
		}
		const images = imagesRequested();
		const requests = S.mode === 'layers' || S.mode === 'edit' ? 1 : S.common.count;
		mount(
			els.estimate,
			h(
				'div',
				null,
				h( 'strong', null, sprintf( /* translators: 1: requests, 2: images. */ __( '%1$d request(s) · up to %2$d image(s)', 'seedream-studio-for-woocommerce' ), requests, images ) ),
				h( 'br' ),
				estimateText( images )
			)
		);
	}

	function updateGenerateButton() {
		if ( ! els.generate ) {
			return;
		}
		const needsRef = REQUIRES_REF.includes( S.mode ) || ( [ 'transparent', 'free' ].includes( S.mode ) && S.form[ S.mode ].useRef );
		const disabled = !! S.running || ( needsRef && ! S.reference );
		els.generate.disabled = disabled;
		els.generate.title = needsRef && ! S.reference ? __( 'Select a reference image first.', 'seedream-studio-for-woocommerce' ) : '';
		if ( S.running ) {
			mount( els.generate, h( 'span', { class: 'sdst-spinner' } ), __( 'Working…', 'seedream-studio-for-woocommerce' ) );
		}
	}

	/* ================================================================ Generation */

	function requestBody() {
		const m = S.mode;
		const f = S.form[ m ];
		const c = S.common;
		const needsRef = REQUIRES_REF.includes( m ) || ( [ 'transparent', 'free' ].includes( m ) && f.useRef );
		const body = {
			mode: m,
			product_id: S.product.id,
			prompt: f.prompt || '',
			use_reference: needsRef,
			source_attachment_id: needsRef && S.reference ? S.reference.id : 0,
			parent_job_id: needsRef ? S.referenceJobId || 0 : 0,
		};
		if ( m === 'layers' ) {
			Object.assign( body, { size: f.size, output_format: f.format, max_images: f.maxImages, text_recognition: f.ocr } );
			return body;
		}
		Object.assign( body, {
			size: c.size,
			aspect: m === 'edit' ? f.aspect : m === 'ad' ? '' : c.aspect,
			output_format: m === 'transparent' ? 'png' : c.format,
			background: m === 'transparent' ? 'transparent' : m === 'edit' && ! c.background ? 'opaque' : c.background,
			count: m === 'edit' ? 1 : c.count,
		} );
		if ( m === 'lifestyle' ) {
			body.scene = f.scene;
		}
		if ( m === 'edit' ) {
			body.quick_edit = f.quick;
		}
		if ( m === 'ad' ) {
			Object.assign( body, { headline: f.headline, subtitle: f.subtitle, cta: f.cta, ad_style: f.style, ad_format: f.format } );
		}
		return body;
	}

	async function generate() {
		if ( S.running || ! S.product ) {
			return;
		}
		const body = requestBody();
		if ( S.mode !== 'layers' && ! body.prompt.trim() ) {
			toast( __( 'Write a prompt first.', 'seedream-studio-for-woocommerce' ), 'error' );
			els.prompt.focus();
			return;
		}
		if ( S.mode === 'layers' && body.max_images > data.defaults.layerWarnAt ) {
			const ok = await confirmDialog(
				__( 'Generate many layers?', 'seedream-studio-for-woocommerce' ),
				sprintf( /* translators: 1: images, 2: estimate text. */ __( 'You are requesting up to %1$d images (base + layers). Each generated layer may be billed by BytePlus and counts against your images-per-minute limit. %2$s', 'seedream-studio-for-woocommerce' ), body.max_images, estimateText( body.max_images ) ),
				__( 'Continue', 'seedream-studio-for-woocommerce' )
			);
			if ( ! ok ) {
				return;
			}
		}

		S.jobError = null;
		S.running = { index: 0, total: body.count || 1, started: Date.now() };
		startTimer();
		renderWorkspace();
		renderActions();
		updateGenerateButton();

		let jobs = [];
		try {
			jobs = ( await api( '/jobs', { method: 'POST', data: body } ) ).jobs;
		} catch ( e ) {
			finishRunning();
			S.jobError = { error_message: window.SDST.errText( e ) + ( e.data && e.data.detail ? '\n' + e.data.detail : '' ) };
			renderWorkspace();
			return;
		}

		for ( let i = 0; i < jobs.length; i++ ) {
			S.running.index = i;
			S.running.total = jobs.length;
			S.running.started = Date.now();
			let job;
			try {
				job = await runJob( jobs[ i ].id );
			} catch ( e ) {
				job = { id: jobs[ i ].id, status: 'failed', error_message: window.SDST.errText( e ) };
			}
			await onJobDone( job );
			if ( job.status !== 'completed' ) {
				break;
			}
		}
		finishRunning();
	}

	function startTimer() {
		clearInterval( timer );
		timer = setInterval( () => {
			if ( els.elapsed ) {
				els.elapsed.textContent = elapsedText();
			}
		}, 1000 );
	}

	function finishRunning() {
		clearInterval( timer );
		S.running = null;
		renderWorkspace();
		renderActions();
		renderLayers();
		renderControls();
	}

	async function runJob( id ) {
		try {
			return await api( '/jobs/' + id + '/run', { method: 'POST' } );
		} catch ( e ) {
			if ( ! e || ! e.code || e.code === 'fetch_error' || e.code === 'invalid_json' ) {
				// The connection dropped (proxy timeout…). PHP keeps working: poll the job.
				return pollJob( id );
			}
			throw e;
		}
	}

	async function pollJob( id ) {
		const sleep = ( ms ) => new Promise( ( r ) => setTimeout( r, ms ) );
		let pendingSeen = 0;
		let rerun = false;
		for ( let i = 0; i < 225; i++ ) {
			await sleep( 4000 );
			let job;
			try {
				job = await api( '/jobs/' + id );
			} catch ( e ) {
				continue;
			}
			if ( job.status === 'pending' ) {
				pendingSeen++;
				if ( pendingSeen >= 2 && ! rerun ) {
					rerun = true;
					return runJob( id );
				}
				continue;
			}
			if ( job.status !== 'processing' ) {
				return job;
			}
		}
		throw { message: __( 'The job is still running. Check the History page in a few minutes.', 'seedream-studio-for-woocommerce' ) };
	}

	async function onJobDone( job ) {
		S.lastJob = job;
		if ( job.status !== 'completed' || ( job.can_retry_download && ! ( job.results || [] ).length ) ) {
			S.jobError = job;
			toast( job.error_message ? job.error_message.split( '\n' )[ 0 ] : __( 'The generation failed.', 'seedream-studio-for-woocommerce' ), 'error' );
			return;
		}
		await refreshProduct();
		const results = job.results || [];
		if ( job.mode === 'layers' ) {
			S.layersJob = job;
			S.hiddenLayers = {};
			const base = results.find( ( r ) => r.kind === 'layer_base' );
			S.selected = base || results[ 0 ] || S.selected;
		} else if ( results.length ) {
			S.selected = S.product.versions.find( ( v ) => v.id === results[ 0 ].id ) || results[ 0 ];
			if ( job.mode === 'edit' ) {
				S.reference = results[ 0 ].image;
				S.referenceJobId = job.id;
				renderRefs();
			}
		}
		if ( job.error_message ) {
			toast( job.error_message, 'error' );
		} else {
			toast(
				job.mode === 'layers'
					? __( 'Layers saved to the media library.', 'seedream-studio-for-woocommerce' )
					: __( 'Image generated and saved to the media library.', 'seedream-studio-for-woocommerce' ),
				'success'
			);
		}
		renderVersions();
	}

	async function retryDownload( id ) {
		S.jobError = null;
		S.running = { index: 0, total: 1, started: Date.now() };
		startTimer();
		renderWorkspace();
		updateGenerateButton();
		try {
			const job = await api( '/jobs/' + id + '/retry-downloads', { method: 'POST' } );
			await onJobDone( job );
		} catch ( e ) {
			S.jobError = { id, error_message: window.SDST.errText( e ) };
		}
		finishRunning();
	}

	async function retryJob( id ) {
		S.jobError = null;
		S.running = { index: 0, total: 1, started: Date.now() };
		startTimer();
		renderWorkspace();
		updateGenerateButton();
		try {
			await api( '/jobs/' + id + '/retry', { method: 'POST' } );
			const job = await runJob( id );
			await onJobDone( job );
		} catch ( e ) {
			S.jobError = { id, error_message: window.SDST.errText( e ) };
		}
		finishRunning();
	}

	/* ================================================================ Versions */

	function renderVersions() {
		if ( ! els.versions ) {
			return;
		}
		const versions = ( S.product.versions || [] ).slice().reverse(); // Chronological.
		if ( ! versions.length ) {
			mount(
				els.versions,
				h( 'header', { class: 'sdst-card-head' }, h( 'h2', null, __( 'Version history', 'seedream-studio-for-woocommerce' ) ) ),
				h( 'p', { class: 'sdst-help' }, __( 'Generated versions of this product will appear here. Click one to view it, compare it or keep editing from it.', 'seedream-studio-for-woocommerce' ) )
			);
			return;
		}
		const nodes = [];
		versions.forEach( ( v, i ) => {
			if ( i > 0 ) {
				const chained = v.parent_job_id && v.parent_job_id === versions[ i - 1 ].job_id;
				nodes.push( h( 'span', { class: 'sdst-version-arrow', 'aria-hidden': 'true' }, chained ? '→' : '·' ) );
			}
			const isRef = S.reference && S.reference.id === v.attachment_id;
			nodes.push(
				h(
					'button',
					{
						type: 'button',
						class: 'sdst-version' + ( S.selected && S.selected.id === v.id ? ' is-selected' : '' ) + ( isRef ? ' is-reference' : '' ),
						'data-ref-label': __( 'REF', 'seedream-studio-for-woocommerce' ),
						'aria-pressed': String( !! ( S.selected && S.selected.id === v.id ) ),
						onClick: () => {
							S.selected = v;
							S.jobError = null;
							renderWorkspace();
							renderActions();
							renderVersions();
						},
						onDblclick: () => editThis( v ),
					},
					v.image ? h( 'img', { class: 'sdst-version-img', src: v.image.thumb || v.image.full, alt: '', loading: 'lazy' } ) : h( 'span', { class: 'sdst-version-img' } ),
					h(
						'span',
						{ class: 'sdst-version-meta' },
						h( 'strong', null, 'v' + ( i + 1 ) + ' · ' + v.mode_label ),
						h( 'span', { class: 'sdst-muted' }, date( v.created_at ) ),
						h(
							'span',
							{ class: 'sdst-row', style: { gap: '4px' } },
							v.is_featured ? h( 'span', { class: 'sdst-badge is-completed' }, __( 'Main', 'seedream-studio-for-woocommerce' ) ) : null,
							v.in_gallery ? h( 'span', { class: 'sdst-badge is-accent' }, __( 'Gallery', 'seedream-studio-for-woocommerce' ) ) : null,
							v.review_status !== 'pending' ? badge( v.review_status ) : null
						)
					)
				)
			);
		} );
		mount(
			els.versions,
			h(
				'header',
				{ class: 'sdst-card-head' },
				h( 'h2', null, __( 'Version history', 'seedream-studio-for-woocommerce' ) ),
				h( 'span', { class: 'sdst-help' }, __( 'Arrows show consecutive edits. Double-click a version to continue editing from it.', 'seedream-studio-for-woocommerce' ) )
			),
			h( 'div', { class: 'sdst-versions' }, nodes )
		);
		const strip = els.versions.querySelector( '.sdst-versions' );
		if ( strip ) {
			strip.scrollLeft = strip.scrollWidth;
		}
	}

	boot();
}() );
