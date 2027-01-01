const Vue = require( 'vue' );
const StudioApp = require( './components/StudioApp.vue' );

const mountEl = document.getElementById( 'wanda-studio-root' );
if ( mountEl ) {
	Vue.createMwApp( StudioApp ).mount( mountEl );
}
