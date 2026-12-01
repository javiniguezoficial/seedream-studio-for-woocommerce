/**
 * Seedream Studio — Settings page (connection test).
 */
( function () {
	'use strict';

	const { __ } = wp.i18n;
	const { api, h, mount } = window.SDST;

	const btn = document.getElementById( 'sdst-test-connection' );
	const out = document.getElementById( 'sdst-test-result' );
	if ( ! btn || ! out ) {
		return;
	}

	btn.addEventListener( 'click', async () => {
		btn.disabled = true;
		mount( out, h( 'div', { class: 'sdst-callout' }, h( 'span', { class: 'sdst-spinner' } ), ' ', __( 'Contacting BytePlus…', 'seedream-studio-for-woocommerce' ) ) );
		try {
			const res = await api( '/settings/test-connection', { method: 'POST' } );
			const ok = !! res.ok;
			mount(
				out,
				h(
					'div',
					{ class: 'sdst-callout ' + ( ok ? ( res.model_visible === false ? 'is-warn' : 'is-success' ) : 'is-error' ), role: 'status' },
					h( 'strong', null, ok ? __( 'Connected.', 'seedream-studio-for-woocommerce' ) : __( 'Connection failed.', 'seedream-studio-for-woocommerce' ) ),
					' ',
					res.message || '',
					res.model ? h( 'div', { class: 'sdst-small sdst-mt' }, __( 'Model:', 'seedream-studio-for-woocommerce' ), ' ', h( 'code', null, res.model ) ) : null,
					res.detail ? h( 'details', null, h( 'summary', null, __( 'Technical details', 'seedream-studio-for-woocommerce' ) ), h( 'pre', null, res.detail ) ) : null
				)
			);
		} catch ( e ) {
			mount( out, h( 'div', { class: 'sdst-callout is-error' }, window.SDST.errText( e ) ) );
		} finally {
			btn.disabled = false;
		}
	} );
}() );
