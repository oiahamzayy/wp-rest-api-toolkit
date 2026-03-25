<?php
/**
 * Plugin Name:       WP REST API Toolkit
 * Plugin URI:        https://github.com/oiahamzayy/wp-rest-api-toolkit
 * Description:       Extensible REST API layer for WordPress — custom namespaced endpoints, JWT authentication, per-route rate limiting, and response transformation.
 * Version:           2.0.0
 * Author:            Hamza
 * Author URI:        https://github.com/oiahamzayy
 * License:           GPL-2.0+
 * Text Domain:       wp-rest-api-toolkit
 * Requires at least: 6.3
 * Requires PHP:      8.1
 */

defined( 'ABSPATH' ) || exit;

define( 'WPRAT_VERSION', '2.0.0' );
define( 'WPRAT_PATH', plugin_dir_path( __FILE__ ) );
define( 'WPRAT_URL', plugin_dir_url( __FILE__ ) );

if ( file_exists( WPRAT_PATH . 'vendor/autoload.php' ) ) {
    require_once WPRAT_PATH . 'vendor/autoload.php';
}

/**
 * @return \WPRestApiToolkit\Plugin
 */
function wprat(): \WPRestApiToolkit\Plugin {
    return \WPRestApiToolkit\Plugin::instance();
}

add_action( 'plugins_loaded', 'wprat' );
