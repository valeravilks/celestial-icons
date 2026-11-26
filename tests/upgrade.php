<?php
/**
 * Проверка реального WordPress Upgrader в одноразовой CLI-установке.
 * wp eval-file tests/upgrade.php /absolute/plugin-VERSION.zip
 * Требует CELESTIAL_RELEASE_FIXTURE=true и WP_ENVIRONMENT_TYPE=local.
 * Меняет файлы и базу только одноразовой установки, не запускайте на рабочем сайте.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! defined( 'CELESTIAL_RELEASE_FIXTURE' ) || true !== CELESTIAL_RELEASE_FIXTURE || 'local' !== wp_get_environment_type() ) {
	throw new RuntimeException( 'Only a disposable local release fixture is permitted.' );
}
$slug = 'celestial-icons';
$zip = $args[0] ?? '';
$archive = new ZipArchive();
if ( true !== $archive->open( $zip ) ) {
	throw new RuntimeException( 'ZIP is not readable.' );
}
$main = $archive->getFromName( $slug . '/' . $slug . '.php' );
$archive->close();
if ( ! is_string( $main ) || ! preg_match( '/\* Version:\s*(\S+)/', $main, $match ) ) {
	throw new RuntimeException( 'Missing plugin version in ZIP.' );
}
$version = $match[1];
$file = $slug . '/' . $slug . '.php';
$installed = WP_PLUGIN_DIR . '/' . $file;
$wp_root = realpath( ABSPATH );
$plugin_root = realpath( WP_PLUGIN_DIR );
$plugin_path = realpath( $installed );
$source_root = realpath( dirname( __DIR__ ) );
if ( ! $wp_root || $plugin_root !== $wp_root . '/wp-content/plugins' ||
	$plugin_path !== $plugin_root . '/' . $file || is_link( dirname( $installed ) ) || is_link( $installed ) ||
	( $source_root && 0 === strpos( $plugin_path, $source_root . '/' ) ) ) {
	throw new RuntimeException( 'Refusing to replace files outside the disposable physical WordPress installation.' );
}
$repo = 'https://github.com/valeravilks/' . $slug;
$package = $repo . '/releases/download/v' . $version . '/' . $slug . '-' . $version . '.zip';
add_filter( 'pre_http_request', static function( $pre, $request, $url ) use ( $repo, $slug, $version, $package ) {
	$body = null;
	if ( false !== strpos( $url, 'api.wordpress.org/core/version-check/' ) ) { $body = array( 'offers' => array() ); }
	if ( false !== strpos( $url, 'api.wordpress.org/themes/update-check/' ) ) { $body = array( 'themes' => array(), 'translations' => array(), 'no_update' => array() ); }
	if ( false !== strpos( $url, 'api.wordpress.org/plugins/update-check/' ) ) {
		$body = array( 'plugins' => array(), 'translations' => array(), 'no_update' => array() );
	} elseif ( 'https://api.github.com/repos/valeravilks/' . $slug . '/releases/latest' === $url ) {
		$body = array( 'draft' => false, 'prerelease' => false, 'tag_name' => 'v' . $version, 'assets' => array(
			array( 'name' => $slug . '-' . $version . '.zip', 'state' => 'uploaded', 'browser_download_url' => $package ),
		) );
	}
	return null === $body ? new WP_Error( 'offline_fixture', 'No external requests in this test.' ) : array(
		'headers' => array(), 'body' => wp_json_encode( $body ), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(),
	);
}, 99, 3 );
wp_set_current_user( 1 );
if ( ! is_plugin_active( $file ) ) {
	$activated = activate_plugin( $file, '', false, true );
	if ( is_wp_error( $activated ) ) { throw new RuntimeException( $activated->get_error_message() ); }
}
file_put_contents( $installed, preg_replace( '/(\* Version:\s*)\S+/', '${1}0.0.0', file_get_contents( $installed ), 1 ) );
wp_clean_plugins_cache();
delete_site_transient( 'update_plugins' );
wp_update_plugins();
$updates = get_site_transient( 'update_plugins' );
if ( ! isset( $updates->response[ $file ] ) || $version !== $updates->response[ $file ]->new_version || $package !== $updates->response[ $file ]->package || 1 !== count( $updates->response ) ) {
	throw new RuntimeException( 'WordPress update detection or plugin isolation failed.' );
}
add_filter( 'upgrader_pre_download', static function( $pre, $url ) use ( $package, $zip ) {
	if ( $url !== $package ) {
		return new WP_Error( 'unexpected_package', 'Unexpected ZIP URL.' );
	}
	$temp = wp_tempnam( 'celestial-release.zip' );
	if ( ! copy( $zip, $temp ) ) {
		return new WP_Error( 'copy_failed', 'Could not stage ZIP.' );
	}
	return $temp;
}, 10, 2 );
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
wp_set_current_user( 1 );
update_option( $slug . '_release_check', 'preserved' );
$upgrader = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
$result = $upgrader->upgrade( $file );
wp_clean_plugins_cache();
// Ручное обновление WordPress деактивирует плагин; интерфейс активирует его следующим шагом.
$reactivated = activate_plugin( $file, '', false, true );
if ( is_wp_error( $reactivated ) ) { throw new RuntimeException( $reactivated->get_error_message() ); }
$data = get_plugin_data( $installed, false, false );
if ( true !== $result || $version !== $data['Version'] || 'preserved' !== get_option( $slug . '_release_check' ) || ! is_plugin_active( $file ) ) {
	throw new RuntimeException( 'Actual ZIP replacement, activation or option preservation failed: ' . print_r( $result, true ) );
}
delete_option( $slug . '_release_check' );
echo 'PASS: ' . $slug . ' WordPress update detection, isolated ZIP upgrade, activation and preserved options. GitHub HTTP mocked.' . "\n";
