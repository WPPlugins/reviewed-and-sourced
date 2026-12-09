/**
 * Adds a new empty row to the sources list in the post editor.
 *
 * @package ReviewedAndSourced
 */

( function () {
	var button = document.getElementById( 'rvsr-src-add' );
	var wrap   = document.getElementById( 'rvsr-src-rows' );
	if ( ! button || ! wrap ) {
		return;
	}
	button.addEventListener(
		'click',
		function () {
			var rows  = wrap.querySelectorAll( '.rvsr-src-row' );
			var clone = rows[ rows.length - 1 ].cloneNode( true );
			var index = rows.length;
			clone.querySelectorAll( 'input' ).forEach(
				function ( input ) {
					input.value = '';
					input.name  = input.name.replace( /rvsr_sources\[\d+\]/, 'rvsr_sources[' + index + ']' );
				}
			);
			wrap.appendChild( clone );
		}
	);
}() );
