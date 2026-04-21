<?php
/**
 * Plugin Name:  Magellan Hub
 * Plugin URI:   https://magellan-solutions.com
 * Description:  Centralized hub for managing Magellan front-end projects.
 *               Upload a pre-built project ZIP, assign a shortcode or full-page override,
 *               configure reCAPTCHA and lead email settings — all from one admin interface.
 *               No Node.js or server build tools required.
 * Version:      2.0.1
 * Author:       Magellan Solutions
 * License:      GPL-2.0+
 * Text Domain:  magellan-hub
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'MHUB_VERSION',    '2.0.1' );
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

// Auto-run schema upgrade if DB version is behind.
add_action( 'plugins_loaded', function () {
    if ( get_option( 'mhub_db_version' ) !== '2.1' ) {
        mhub_create_tables();
    }
} );

add_action( 'init', function () {
    if ( session_status() === PHP_SESSION_NONE ) session_start();
}, 1 );

/* ═══════════════════════════════════════════════════════════════
   LOAD ALL ACTIVE PROJECT PHP DIRS EARLY
   ─────────────────────────────────────────────────────────────
   FIX (Issue 2 & 3 — rest_no_route):

   Previously, mhub_load_php_dir() was only called inside
   mhub_maybe_full_page_override() which hooks into template_redirect.

   WordPress REST API requests use a completely separate bootstrap path:
     wp-json/* → rest_api_loaded() → do_action('rest_api_init')
   They NEVER reach template_redirect, so any REST routes registered
   inside a project's php/ directory (e.g. otg/v1/submit,
   outsourcing-scorecard/v1/submit) were never loaded, causing the
   404 "No route was found" error.

   Fix: load every active project's php/ directory on the 'plugins_loaded'
   hook (priority 20, after all plugins have registered). This fires on
   EVERY WordPress request — page loads, REST API, AJAX, cron — ensuring
   route registration always happens.

   'plugins_loaded' is the correct hook because:
     - It fires before 'init' (where rest_api_init fires)
     - It fires before template_redirect
     - It is safe to call require_once multiple times (idempotent)
═══════════════════════════════════════════════════════════════ */
add_action( 'plugins_loaded', 'mhub_load_all_project_php_dirs', 20 );

function mhub_load_all_project_php_dirs(): void {
    // mhub_get_projects() requires the DB functions from includes/db.php
    // which is already required above, so this is safe.
    foreach ( mhub_get_projects() as $project ) {
        if ( $project->status !== 'active' ) continue;
        mhub_load_php_dir( $project );
    }
}