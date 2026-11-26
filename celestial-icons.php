<?php
/**
 * Plugin Name: Celestial Icons
 * Description: Добавляет локальную коллекцию иконок Lucide в стандартный блок Icon WordPress.
 * Author: Valera Vilks
 * Author URI: https://valeravilks.ru
 * Version: 1.0.1
 * Requires at least: 7.1
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * Update URI: https://github.com/valeravilks/celestial-icons
 * Domain Path: /languages
 * Text Domain: celestial-icons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
require_once __DIR__ . '/includes/updates.php';


function celestial_icons_register() {
	if ( ! function_exists( 'wp_register_icon_collection' ) || ! function_exists( 'wp_register_icon' ) ) {
		return;
	}
	if ( ! wp_register_icon_collection( 'lucide', array(
		'label' => 'Lucide',
		'description' => __( 'Lucide outline icons.', 'celestial-icons' ),
	) ) ) {
		return;
	}
	$icons = require __DIR__ . '/assets/manifest.php';
	foreach ( $icons as $name => $label ) {
		wp_register_icon( 'lucide/' . $name, array(
			'label' => $label,
			'file_path' => __DIR__ . '/assets/icons/' . $name . '.svg',
		) );
	}
}
add_action( 'init', 'celestial_icons_register' );

function celestial_icons_compatibility_notice() {
	if ( current_user_can( 'activate_plugins' ) && ( ! function_exists( 'wp_register_icon_collection' ) || ! function_exists( 'wp_register_icon' ) ) ) {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Celestial Icons requires WordPress 7.1 or newer with the Icon Registration API.', 'celestial-icons' ) . '</p></div>';
	}
}
add_action( 'admin_notices', 'celestial_icons_compatibility_notice' );
