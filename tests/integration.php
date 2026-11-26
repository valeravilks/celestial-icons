<?php
// Run inside WordPress: wp eval-file wp-content/plugins/celestial-icons/tests/integration.php
$manifest = require dirname( __DIR__ ) . '/assets/manifest.php';
$registry = WP_Icons_Registry::get_instance();
foreach ( $manifest as $name => $label ) {
	$icon = $registry->get_registered_icon( 'lucide/' . $name );
	if ( ! $icon || empty( $icon['content'] ) || strpos( $icon['content'], '<path' ) === false || strpos( $icon['content'], 'stroke=' ) !== false ) {
		throw new RuntimeException( 'Invalid icon: ' . $name );
	}
	$source = file_get_contents( dirname( __DIR__ ) . '/assets/icons/' . $name . '.svg' );
	if ( substr_count( $source, '<path' ) !== substr_count( $icon['content'], '<path' ) ) {
		throw new RuntimeException( 'Sanitizer removed geometry: ' . $name );
	}
}
if ( strpos( wp_get_icon( 'lucide/heart', array( 'size' => 32, 'label' => 'Heart' ) ), 'Heart' ) === false ) {
	throw new RuntimeException( 'Accessible rendering failed.' );
}
if ( strpos( do_blocks( '<!-- wp:icon {"icon":"lucide/heart"} /-->' ), '<path' ) === false ) {
	throw new RuntimeException( 'Core block rendering failed.' );
}
wp_set_current_user( 1 );
$request = new WP_REST_Request( 'GET', '/wp/v2/icons/lucide' );
$response = rest_do_request( $request );
if ( 200 !== $response->get_status() || count( $response->get_data() ) !== count( $manifest ) ) {
	throw new RuntimeException( 'Collection REST retrieval failed.' );
}
echo 'PASS: ' . count( $manifest ) . " icons, sanitization, accessible rendering, core block and REST collection.\n";
