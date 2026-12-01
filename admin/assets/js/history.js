/**
 * Seedream Studio — History & statistics.
 */
( function () {
	'use strict';

	const { __, sprintf } = wp.i18n;
	const { data, api, qs, h, mount, icon, button, toast, errorCallout, badge, statusLabel, debounce, empty, date, num, money, lightbox } = window.SDST;

	const root = document.getElementById( 'sdst-history' );
	if ( ! root ) {
		return;
	}

	const S = {
		filters: { product_id: 0, from: '', to: '', mode: '', review_status: '', status: '', marketing: false },
		tab: 'results',
		page: 1,
		stats: null,
		list: null,
		productMatches: [],
	};
	const els = {};

	function boot() {
		els.stats = h( 'div', { class: 'sdst-stats' } );
		els.legend = h( 'div' );
		els.filters = h( 'section', { class: 'sdst-card' } );
		els.list = h( 'section', { class: 'sdst-card' } );
		mount( root, els.stats, els.legend, els.filters, els.list );
		renderFilters();
		refresh();
	}

	function refresh() {
		S.page = 1;
		loadStats();
		loadList();
	}

	function statFilters() {
		const f = S.filters;
		return { product_id: f.product_id, from: f.from, to: f.to, mode: f.mode };
	}

	/* -------------------------------------------------------------- Stats */

	async function loadStats() {
		try {
			S.stats = await api( '/stats' + qs( statFilters() ) );
		} catch ( e ) {
			mount( els.stats, errorCallout( e ) );
			return;
		}
		renderStats();
	}

	function card( iconName, label, value, note, tag ) {
		return h(
			'div',
			{ class: 'sdst-stat' },
			h( 'div', { class: 'sdst-stat-label' }, icon( iconName, 14 ), label, tag || null ),
			h( 'div', { class: 'sdst-stat-value' }, value ),
			note ? h( 'div', { class: 'sdst-stat-note' }, note ) : null
		);
	}

	function renderStats() {
		const s = S.stats;
		// Factories: a DOM node can only live in one place.
		const reported = () => h( 'span', { class: 'sdst-badge is-completed' }, __( 'BytePlus', 'seedream-studio-for-woocommerce' ) );
		const local = () => h( 'span', { class: 'sdst-badge' }, __( 'Local', 'seedream-studio-for-woocommerce' ) );
		const estimate = () => h( 'span', { class: 'sdst-badge is-needs_review' }, __( 'Estimate', 'seedream-studio-for-woocommerce' ) );
		const seconds = s.processing_seconds;
		const timeText = seconds >= 3600 ? ( seconds / 3600 ).toFixed( 1 ) + ' h' : seconds >= 60 ? ( seconds / 60 ).toFixed( 1 ) + ' min' : seconds + ' s';

		mount(
			els.stats,
			card( 'box', __( 'Products processed', 'seedream-studio-for-woocommerce' ), num( s.products_processed ), null, local() ),
			card( 'zap', __( 'API requests', 'seedream-studio-for-woocommerce' ), num( s.api_requests ), sprintf( /* translators: 1: ok, 2: failed. */ __( '%1$s successful · %2$s failed', 'seedream-studio-for-woocommerce' ), num( s.requests_succeeded ), num( s.requests_failed ) ), local() ),
			card( 'sparkles', __( 'Images generated', 'seedream-studio-for-woocommerce' ), num( s.images_generated ), __( 'usage.generated_images reported by the API', 'seedream-studio-for-woocommerce' ), reported() ),
			card( 'download', __( 'Images saved', 'seedream-studio-for-woocommerce' ), num( s.images_saved ), sprintf( /* translators: %s: transparent images. */ __( '%s with alpha channel', 'seedream-studio-for-woocommerce' ), num( s.transparent_images ) ), local() ),
			card( 'layers', __( 'Layers generated', 'seedream-studio-for-woocommerce' ), num( s.layers_generated ), null, local() ),
			card( 'clock', __( 'Processing time', 'seedream-studio-for-woocommerce' ), timeText, s.jobs_interrupted ? sprintf( /* translators: %d: interrupted jobs. */ __( '%d interrupted (uncertain result)', 'seedream-studio-for-woocommerce' ), s.jobs_interrupted ) : null, local() ),
			card( 'chart', __( 'Reported usage', 'seedream-studio-for-woocommerce' ), num( s.reported_usage.output_tokens ), __( 'output tokens reported by BytePlus', 'seedream-studio-for-woocommerce' ), reported() ),
			card(
				'chart',
				__( 'Estimated cost', 'seedream-studio-for-woocommerce' ),
				s.estimate.configured ? money( s.estimate.total ) : '—',
				s.estimate.configured
					? ( s.estimate.per_approved_image !== null ? sprintf( /* translators: %s: cost. */ __( '%s per usable image', 'seedream-studio-for-woocommerce' ), money( s.estimate.per_approved_image ) ) : __( 'Mark results as usable to see cost per usable image', 'seedream-studio-for-woocommerce' ) )
					: __( 'Configure the price per image in Settings', 'seedream-studio-for-woocommerce' ),
				estimate()
			),
			card( 'check', __( 'Usable', 'seedream-studio-for-woocommerce' ), num( s.review.approved ), null, local() ),
			card( 'alert', __( 'Pending review', 'seedream-studio-for-woocommerce' ), num( s.review.pending ), sprintf( /* translators: %s: count. */ __( '%s marked “needs review”', 'seedream-studio-for-woocommerce' ), num( s.review.needs_review ) ), local() ),
			card( 'trash', __( 'Discarded', 'seedream-studio-for-woocommerce' ), num( s.review.discarded ), null, local() )
		);
		mount(
			els.legend,
			h(
				'div',
				{ class: 'sdst-callout' },
				h( 'strong', null, __( 'How to read these numbers:', 'seedream-studio-for-woocommerce' ) ),
				__( '“BytePlus” values come from the usage block of each API response. “Estimate” uses the price per image you configured and is not a billed amount. Real billing and your remaining balance are only available in the BytePlus Billing Center; the API does not expose them.', 'seedream-studio-for-woocommerce' ),
				' ',
				h( 'a', { href: data.urls.console, target: '_blank', rel: 'noopener noreferrer' }, __( 'Open BytePlus console', 'seedream-studio-for-woocommerce' ) )
			)
		);
	}

	/* -------------------------------------------------------------- Filters */

	function renderFilters() {
		const f = S.filters;
		const productSelect = h(
			'select',
			{ class: 'sdst-input', 'aria-label': __( 'Product', 'seedream-studio-for-woocommerce' ), onChange: ( e ) => {
				f.product_id = parseInt( e.target.value, 10 ) || 0;
				refresh();
			} },
			h( 'option', { value: '0' }, __( 'All products', 'seedream-studio-for-woocommerce' ) ),
			S.productMatches.map( ( p ) => h( 'option', { value: String( p.id ), selected: f.product_id === p.id }, p.name + ( p.sku ? ' (' + p.sku + ')' : '' ) ) )
		);
		const productSearch = h( 'input', {
			type: 'search',
			class: 'sdst-input',
			placeholder: __( 'Find product…', 'seedream-studio-for-woocommerce' ),
			'aria-label': __( 'Find product', 'seedream-studio-for-woocommerce' ),
			onInput: debounce( async ( e ) => {
				const term = e.target.value.trim();
				if ( ! term ) {
					return;
				}
				try {
					const res = await api( '/products' + qs( { search: term, per_page: 20 } ) );
					S.productMatches = res.items;
					mount( productSelect, h( 'option', { value: '0' }, __( 'All products', 'seedream-studio-for-woocommerce' ) ), res.items.map( ( p ) => h( 'option', { value: String( p.id ) }, p.name + ( p.sku ? ' (' + p.sku + ')' : '' ) ) ) );
				} catch ( err ) {}
			}, 350 ),
		} );
		const modeSelect = h( 'select', { class: 'sdst-input', onChange: ( e ) => {
			f.mode = e.target.value;
			refresh();
		} }, h( 'option', { value: '' }, __( 'All modes', 'seedream-studio-for-woocommerce' ) ), Object.keys( data.modes ).map( ( m ) => h( 'option', { value: m, selected: f.mode === m }, data.modes[ m ] ) ) );
		const dateInput = ( key ) => h( 'input', { type: 'date', class: 'sdst-input', value: f[ key ], onChange: ( e ) => {
			f[ key ] = e.target.value;
			refresh();
		} } );
		const statusSelect =
			S.tab === 'results'
				? h( 'select', { class: 'sdst-input', onChange: ( e ) => {
						f.review_status = e.target.value;
						loadList();
				  } }, h( 'option', { value: '' }, __( 'Any review status', 'seedream-studio-for-woocommerce' ) ), [ 'pending', 'approved', 'needs_review', 'discarded' ].map( ( st ) => h( 'option', { value: st, selected: f.review_status === st }, st === 'pending' ? __( 'Not reviewed', 'seedream-studio-for-woocommerce' ) : statusLabel( st ) ) ) )
				: h( 'select', { class: 'sdst-input', onChange: ( e ) => {
						f.status = e.target.value;
						loadList();
				  } }, h( 'option', { value: '' }, __( 'Any job status', 'seedream-studio-for-woocommerce' ) ), [ 'completed', 'failed', 'interrupted', 'cancelled', 'pending', 'processing' ].map( ( st ) => h( 'option', { value: st, selected: f.status === st }, statusLabel( st ) ) ) );

		const field = ( label, control ) => h( 'div', { class: 'sdst-field' }, h( 'label', null, label, control ) );
		mount(
			els.filters,
			h(
				'div',
				{ class: 'sdst-card-head' },
				h(
					'div',
					{ class: 'sdst-segment', role: 'tablist' },
					[
						[ 'results', __( 'Results', 'seedream-studio-for-woocommerce' ) ],
						[ 'jobs', __( 'Jobs log', 'seedream-studio-for-woocommerce' ) ],
					].map( ( [ key, label ] ) => h( 'button', { type: 'button', role: 'tab', 'aria-selected': String( S.tab === key ), 'aria-pressed': String( S.tab === key ), onClick: () => {
						S.tab = key;
						S.page = 1;
						renderFilters();
						loadList();
					} }, label ) )
				),
				data.caps.export ? h( 'a', { class: 'sdst-btn is-small', href: exportUrl() }, icon( 'download' ), __( 'Export CSV', 'seedream-studio-for-woocommerce' ) ) : null
			),
			h(
				'div',
				{ class: 'sdst-filters' },
				field( __( 'Search product', 'seedream-studio-for-woocommerce' ), productSearch ),
				field( __( 'Product', 'seedream-studio-for-woocommerce' ), productSelect ),
				field( __( 'Mode', 'seedream-studio-for-woocommerce' ), modeSelect ),
				field( __( 'From', 'seedream-studio-for-woocommerce' ), dateInput( 'from' ) ),
				field( __( 'To', 'seedream-studio-for-woocommerce' ), dateInput( 'to' ) ),
				field( __( 'Status', 'seedream-studio-for-woocommerce' ), statusSelect ),
				S.tab === 'results'
					? h( 'label', { class: 'sdst-check' }, h( 'input', { type: 'checkbox', checked: f.marketing, onChange: ( e ) => {
							f.marketing = e.target.checked;
							loadList();
					  } } ), __( 'Marketing assets only', 'seedream-studio-for-woocommerce' ) )
					: null
			)
		);
	}

	function exportUrl() {
		const f = S.filters;
		const params = new URLSearchParams( { product_id: String( f.product_id || '' ), mode: f.mode, from: f.from, to: f.to, status: f.status } );
		return data.urls.exportCsv + '&' + params.toString();
	}

	/* -------------------------------------------------------------- Lists */

	async function loadList() {
		mount( els.list, h( 'div', { class: 'sdst-loading-screen' }, h( 'span', { class: 'sdst-spinner' } ), __( 'Loading…', 'seedream-studio-for-woocommerce' ) ) );
		const f = S.filters;
		try {
			if ( S.tab === 'results' ) {
				S.list = await api( '/results' + qs( { product_id: f.product_id, from: f.from, to: f.to, mode: f.mode, review_status: f.review_status, marketing: f.marketing, page: S.page } ) );
				renderResults();
			} else {
				S.list = await api( '/jobs' + qs( { product_id: f.product_id, from: f.from, to: f.to, mode: f.mode, status: f.status, page: S.page } ) );
				renderJobs();
			}
		} catch ( e ) {
			mount( els.list, errorCallout( e ) );
		}
		const link = els.filters.querySelector( 'a.sdst-btn' );
		if ( link ) {
			link.href = exportUrl();
		}
	}

	function pager() {
		if ( ! S.list || S.list.pages <= 1 ) {
			return null;
		}
		return h(
			'div',
			{ class: 'sdst-pager' },
			button( __( 'Previous', 'seedream-studio-for-woocommerce' ), () => {
				S.page--;
				loadList();
			}, { small: true, disabled: S.page <= 1 } ),
			h( 'span', { class: 'sdst-muted' }, sprintf( /* translators: 1: page, 2: pages. */ __( 'Page %1$d of %2$d', 'seedream-studio-for-woocommerce' ), S.page, S.list.pages ) ),
			button( __( 'Next', 'seedream-studio-for-woocommerce' ), () => {
				S.page++;
				loadList();
			}, { small: true, disabled: S.page >= S.list.pages } )
		);
	}

	function renderResults() {
		const items = S.list.items;
		if ( ! items.length ) {
			mount( els.list, empty( 'image', __( 'No results yet', 'seedream-studio-for-woocommerce' ), __( 'Generated images will appear here with their review status.', 'seedream-studio-for-woocommerce' ), h( 'a', { class: 'sdst-btn is-primary', href: data.urls.studio }, icon( 'sparkles' ), __( 'Open Creative Studio', 'seedream-studio-for-woocommerce' ) ) ) );
			return;
		}
		const cards = items.map( ( r ) => {
			const review = h(
				'div',
				{ class: 'sdst-segment', role: 'group', 'aria-label': __( 'Review status', 'seedream-studio-for-woocommerce' ) },
				[ 'approved', 'needs_review', 'discarded' ].map( ( st ) =>
					h( 'button', { type: 'button', 'aria-pressed': String( r.review_status === st ), onClick: async () => {
						try {
							const updated = await api( '/results/' + r.id + '/review', { method: 'POST', data: { status: st } } );
							Object.assign( r, updated );
							renderResults();
							loadStats();
						} catch ( e ) {
							toast( window.SDST.errText( e ), 'error' );
						}
					} }, statusLabel( st ) )
				)
			);
			return h(
				'article',
				{ class: 'sdst-result-card' },
				h( 'button', { type: 'button', class: 'sdst-result-img', 'aria-label': __( 'View full size', 'seedream-studio-for-woocommerce' ), onClick: () => r.image && lightbox( r.image.full, r.product_name ) }, r.image ? h( 'img', { src: r.image.medium || r.image.full, alt: '', loading: 'lazy' } ) : null ),
				h(
					'div',
					{ class: 'sdst-result-body' },
					h( 'div', { class: 'sdst-result-title' }, r.product_name || '#' + r.product_id ),
					h( 'div', { class: 'sdst-result-sub' }, r.mode_label + ' · ' + date( r.created_at ) ),
					h(
						'div',
						{ class: 'sdst-row', style: { gap: '4px' } },
						r.is_featured ? h( 'span', { class: 'sdst-badge is-completed' }, __( 'Main image', 'seedream-studio-for-woocommerce' ) ) : null,
						r.in_gallery ? h( 'span', { class: 'sdst-badge is-accent' }, __( 'Gallery', 'seedream-studio-for-woocommerce' ) ) : null,
						r.is_marketing ? h( 'span', { class: 'sdst-badge is-accent' }, __( 'Marketing', 'seedream-studio-for-woocommerce' ) ) : null,
						r.has_alpha ? h( 'span', { class: 'sdst-badge' }, 'RGBA' ) : null,
						r.review_status === 'pending' ? h( 'span', { class: 'sdst-badge is-pending' }, __( 'Not reviewed', 'seedream-studio-for-woocommerce' ) ) : badge( r.review_status )
					),
					review,
					h(
						'div',
						{ class: 'sdst-row' },
						h( 'a', { class: 'sdst-btn is-small', href: r.download_url, download: '' }, icon( 'download' ), __( 'Download', 'seedream-studio-for-woocommerce' ) ),
						h( 'a', { class: 'sdst-btn is-small is-ghost', href: data.urls.studio + '&product=' + r.product_id + '&result=' + r.id }, icon( 'wand' ), __( 'Open in studio', 'seedream-studio-for-woocommerce' ) )
					)
				)
			);
		} );
		mount( els.list, h( 'div', { class: 'sdst-results-grid' }, cards ), pager() );
	}

	function renderJobs() {
		const items = S.list.items;
		if ( ! items.length ) {
			mount( els.list, empty( 'clock', __( 'No jobs found', 'seedream-studio-for-woocommerce' ), __( 'Every request sent to BytePlus is logged here.', 'seedream-studio-for-woocommerce' ) ) );
			return;
		}
		const rows = items.map( ( j ) =>
			h(
				'tr',
				null,
				h( 'td', null, h( 'strong', null, '#' + j.id ), h( 'div', { class: 'sdst-small sdst-muted' }, date( j.created_at ) ) ),
				h( 'td', null, j.product_name ),
				h( 'td', null, j.mode_label, j.batch_id ? h( 'div', { class: 'sdst-small sdst-muted' }, sprintf( /* translators: %d: batch id. */ __( 'Batch #%d', 'seedream-studio-for-woocommerce' ), j.batch_id ) ) : null ),
				h( 'td', null, badge( j.status ) ),
				h( 'td', null, j.usage_reported ? String( j.generated_images ) : '—', ' / ', String( j.saved_images ) ),
				h( 'td', null, j.usage_reported ? num( j.output_tokens ) : '—' ),
				h( 'td', null, j.estimated_cost ? money( j.estimated_cost ) : '—' ),
				h( 'td', null, ( j.duration_ms / 1000 ).toFixed( 1 ) + ' s' ),
				h(
					'td',
					null,
					j.error_message ? h( 'div', { class: 'sdst-error-text' }, j.error_message.split( '\n' )[ 0 ] ) : null,
					j.can_retry_download
						? button( __( 'Retry download', 'seedream-studio-for-woocommerce' ), async () => {
								try {
									await api( '/jobs/' + j.id + '/retry-downloads', { method: 'POST' } );
									toast( __( 'Download retried.', 'seedream-studio-for-woocommerce' ), 'success' );
									loadList();
									loadStats();
								} catch ( e ) {
									toast( window.SDST.errText( e ), 'error' );
								}
						  }, { small: true, icon: 'refresh' } )
						: null,
					j.mode === 'layers' && j.zip_url ? h( 'a', { class: 'sdst-btn is-small is-ghost', href: data.urls.studio + '&product=' + j.product_id + '&job=' + j.id }, icon( 'layers' ), __( 'Open layers', 'seedream-studio-for-woocommerce' ) ) : null
				)
			)
		);
		mount(
			els.list,
			h(
				'div',
				{ class: 'sdst-table-wrap' },
				h(
					'table',
					{ class: 'sdst-table' },
					h(
						'thead',
						null,
						h(
							'tr',
							null,
							[
								__( 'Job', 'seedream-studio-for-woocommerce' ),
								__( 'Product', 'seedream-studio-for-woocommerce' ),
								__( 'Mode', 'seedream-studio-for-woocommerce' ),
								__( 'Status', 'seedream-studio-for-woocommerce' ),
								__( 'Generated / saved', 'seedream-studio-for-woocommerce' ),
								__( 'Tokens (reported)', 'seedream-studio-for-woocommerce' ),
								__( 'Est. cost', 'seedream-studio-for-woocommerce' ),
								__( 'Time', 'seedream-studio-for-woocommerce' ),
								'',
							].map( ( t ) => h( 'th', null, t ) )
						)
					),
					h( 'tbody', null, rows )
				)
			),
			pager()
		);
	}

	boot();
}() );
