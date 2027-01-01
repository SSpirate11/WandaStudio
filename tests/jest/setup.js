'use strict';

global.window = { location: { href: '' } };
global.navigator = {};

global.mw = {
	message: ( key, ...params ) => ( {
		text: () => params.length ? key + ':' + params.join( '|' ) : key
	} ),
	util: {
		getUrl: ( title ) => '/wiki/' + encodeURIComponent( String( title ).replace( / /g, '_' ) )
	},
	config: {
		get: () => []
	}
};
