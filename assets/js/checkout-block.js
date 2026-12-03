/**
 * FastSpring in the WooCommerce Checkout block. The customer pays on FastSpring's page after placing the order.
 * Plain script with no build step: it uses the wc and wp globals WooCommerce already loads.
 */
( function () {
	var registry = window.wc && window.wc.wcBlocksRegistry;
	var settingsApi = window.wc && window.wc.wcSettings;
	if ( ! registry || ! settingsApi || ! window.wp || ! window.wp.element ) {
		return;
	}
	var el = window.wp.element.createElement;
	var decode = window.wp.htmlEntities ? window.wp.htmlEntities.decodeEntities : function ( s ) {
		return s;
	};
	var data = settingsApi.getSetting( 'ws_fastspring_data', {} ) || {};
	var title = decode( data.title || 'FastSpring' );
	var Content = function () {
		return el( 'p', null, decode( data.description || '' ) );
	};
	registry.registerPaymentMethod( {
		name: 'ws_fastspring',
		label: el( 'span', null, title ),
		ariaLabel: title,
		content: el( Content ),
		edit: el( Content ),
		canMakePayment: function () {
			return true;
		},
		supports: { features: data.supports || [ 'products' ] }
	} );
}() );
