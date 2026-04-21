<?php
/**
 * Plugin Name:  Magellan Hub
 * Plugin URI:   https://magellan-solutions.com
 * Description:  Centralized hub for managing Magellan front-end projects.
 *               Upload a pre-built project ZIP, assign a shortcode or full-page override,
 *               configure reCAPTCHA and lead email settings — all from one admin interface.
 *               No Node.js or server build tools required.
 * Version:      1.0.0
 * Author:       Magellan Solutions
 * License:      GPL-2.0+
 * Text Domain:  magellan-hub
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'MHUB_VERSION',    '2.0.0' );
define( 'MHUB_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MHUB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once MHUB_PLUGIN_DIR . 'includes/db.php';
require_once MHUB_PLUGIN_DIR . 'includes/build.php';
require_once MHUB_PLUGIN_DIR . 'includes/shortcode.php';
require_once MHUB_PLUGIN_DIR . 'includes/rest-api.php';
require_once MHUB_PLUGIN_DIR . 'includes/email.php';

if ( is_admin() ) {
    require_once MHUB_PLUGIN_DIR . 'admin/menu.php';
    require_once MHUB_PLUGIN_DIR . 'admin/settings.php';
    require_once MHUB_PLUGIN_DIR . 'admin/projects-table.php';
    require_once MHUB_PLUGIN_DIR . 'admin/project-editor.php';
}

register_activation_hook( __FILE__, 'mhub_activate' );

function mhub_activate() {
    mhub_create_tables();
    $upload_dir = wp_upload_dir();
    wp_mkdir_p( $upload_dir['basedir'] . '/magellan-hub/projects' );
}

// Auto-run schema upgrade if DB version is behind (handles existing installs
// that are missing columns added in newer versions, e.g. redirect_slugs).
add_action( 'plugins_loaded', function () {
    if ( get_option( 'mhub_db_version' ) !== '2.1' ) {
        mhub_create_tables();
    }
} );

add_action( 'init', function () {
    if ( session_status() === PHP_SESSION_NONE ) session_start();
}, 1 );
