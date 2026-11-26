<?php
/** Автономная проверка ответа фильтра обновлений. Запуск: php tests/updates.php. */
if ( 'cli' !== PHP_SAPI || defined( 'ABSPATH' ) ) {
	exit;
}
define( 'ABSPATH', __DIR__ );

function check_result( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

function add_filter( $hook, $callback, $priority, $accepted_args ) {
	check_result( 'update_plugins_github.com' === $hook && 3 === $accepted_args, 'Регистрация фильтра' );
	$GLOBALS['callback'] = $callback;
}

function plugin_basename( $file ) {
	return basename( dirname( $file ) ) . '/' . basename( $file );
}

function wp_remote_get( $url, $args ) {
	global $expected_url, $requests, $response;
	check_result( $url === $expected_url, 'Адрес API релизов' );
	++$requests;
	return $response;
}

function is_wp_error( $response ) {
	return $response instanceof Exception;
}

function wp_remote_retrieve_response_code( $response ) {
	return $response[0];
}

function wp_remote_retrieve_body( $response ) {
	return $response[1];
}

require dirname( __DIR__ ) . '/includes/updates.php';

$slug         = 'celestial-icons';
$repo         = 'https://github.com/valeravilks/' . $slug;
$expected_url = 'https://api.github.com/repos/valeravilks/' . $slug . '/releases/latest';
$plugin_file  = $slug . '/' . $slug . '.php';
$requests     = 0;
$existing     = (object) array( 'version' => '2.0.0' );
check_result( $callback( $existing, array(), 'other/plugin.php' ) === $existing && 0 === $requests, 'Изоляция чужого плагина' );

$asset = array(
	'name'                 => $slug . '-3.2.1.zip',
	'state'                => 'uploaded',
	'browser_download_url' => $repo . '/releases/download/v3.2.1/' . $slug . '-3.2.1.zip',
);
$stable = array( 'draft' => false, 'prerelease' => false, 'tag_name' => 'v3.2.1', 'assets' => array( $asset ) );
$response = array( 200, json_encode( $stable ) );
$update = $callback( false, array(), $plugin_file );
check_result(
	$slug === $update['slug'] && '3.2.1' === $update['version'] && $asset['browser_download_url'] === $update['package']
	&& $repo . '/releases/tag/v3.2.1' === $update['url'] && '7.1' === $update['requires'] && '7.4' === $update['requires_php'],
	'Метаданные стабильного обновления'
);

$invalid_responses = array( new Exception(), array( 404, '{}' ), array( 200, '{' ) );
foreach ( array(
	array( 'draft' => true ), array( 'prerelease' => true ), array( 'draft' => null ),
	array( 'tag_name' => 'v3.2.1-beta' ), array( 'assets' => array() ),
) as $changes ) {
	$invalid_responses[] = array( 200, json_encode( array_merge( $stable, $changes ) ) );
}
foreach ( array( 'browser_download_url' => 'https://example.org/archive.zip', 'state' => 'new', 'name' => 'source.zip' ) as $field => $value ) {
	$release = $stable;
	$release['assets'][0][ $field ] = $value;
	$invalid_responses[] = array( 200, json_encode( $release ) );
}
foreach ( $invalid_responses as $response ) {
	check_result( $callback( $existing, array(), $plugin_file ) === $existing, 'Отклонение некорректного обновления' );
}
echo "OK $slug\n";
