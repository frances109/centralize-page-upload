<?php
/**
 * Plugin Name:  Magellan Hub
 * Plugin URI:   https://magellan-solutions.com
 * Description:  Centralized hub for managing Magellan front-end projects.
 *               Upload a pre-built project ZIP, assign a shortcode or full-page override,
 *               configure reCAPTCHA and lead email settings — all from one admin interface.
 *               No Node.js or server build tools required.
 * Version:      2.1.0
 * Author:       Magellan Solutions
 * License:      GPL-2.0+
 * Text Domain:  magellan-hub
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'MHUB_VERSION',    '2.1.0' );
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

function mhub_activate(): void {
    mhub_create_tables();
    $upload_dir = wp_upload_dir();
    wp_mkdir_p( $upload_dir['basedir'] . '/magellan-hub/projects' );
}

// Schema migration — dbDelta is safe to run on every load.
add_action( 'plugins_loaded', function (): void {
    if ( get_option( 'mhub_db_version' ) !== '2.1' ) {
        mhub_create_tables();
    }
}, 1 );

// Session bootstrap — must fire before REST API handlers run.
add_action( 'init', function (): void {
    if ( session_status() === PHP_SESSION_NONE ) session_start();
}, 1 );

/* ═══════════════════════════════════════════════════════════════
   LOAD PROJECT PHP FILES FOR REST API

   WHY rest_api_init AND NOT plugins_loaded:

   'plugins_loaded' fires before 'init'. At that point, WordPress
   has not yet run wp_salt() or set constants like COOKIEPATH and
   COOKIE_DOMAIN that otg_start_session() depends on. Loading there
   can cause "Constant not defined" or "headers already sent" notices.

   'rest_api_init' fires inside the REST API bootstrap, after 'init'
   has completed. All WordPress globals and constants are available.
   This is the same hook that standalone plugins use for
   add_action('rest_api_init', ...) — loading here guarantees that
   project routes are registered in exactly the same lifecycle stage
   regardless of whether the standalone plugin is active.

   Priority 5 (before default 10):
   We load project PHP files at priority 5 so their
   add_action('rest_api_init') calls, which fire at priority 10,
   are registered in time. The hub loader fires at 5, the project's
   own rest_api_init callback fires at 10 — correct order.

   Load order within each project's php/ directory:
     1. shared-config.php   — otg_get_setting, osc_get_setting (no deps)
     2. email-*.php         — email builders (depend on get_setting)
     3. rest-routes.php     — REST handlers (depend on email builders + get_setting)

   This order is enforced by mhub_load_php_dir_ordered() below.
═══════════════════════════════════════════════════════════════ */
add_action( 'rest_api_init', 'mhub_load_all_project_php_dirs_for_rest', 5 );

function mhub_load_all_project_php_dirs_for_rest(): void {
    foreach ( mhub_get_projects() as $project ) {
        if ( $project->status !== 'active' ) continue;
        mhub_load_php_dir_ordered( $project );
    }
}

/* ═══════════════════════════════════════════════════════════════
   LOAD PROJECT PHP FILES FOR PAGE REQUESTS
   (template_redirect, admin, shortcodes)

   Page requests don't hit rest_api_init, so we also load on
   plugins_loaded for template rendering and admin pages.
   REST-specific bootstrapping (session params etc.) is safe at
   plugins_loaded because shared-config.php and email builders
   have no side effects — only rest-routes.php registers hooks,
   and its add_action('rest_api_init') calls at plugins_loaded
   time will still fire correctly when rest_api_init runs.
═══════════════════════════════════════════════════════════════ */
add_action( 'plugins_loaded', 'mhub_load_all_project_php_dirs_for_pages', 20 );

function mhub_load_all_project_php_dirs_for_pages(): void {
    foreach ( mhub_get_projects() as $project ) {
        if ( $project->status !== 'active' ) continue;
        mhub_load_php_dir_ordered( $project );
    }
}

/**
 * Load a project's php/ directory in dependency order:
 *   shared-config.php → email builders → rest-routes.php
 *
 * Using require_once throughout ensures each file is loaded at most
 * once per request even if this function is called from both hooks.
 *
 * @param object $project  Active project DB row.
 */
function mhub_load_php_dir_ordered( $project ): void {
    $php_dir = mhub_php_path( $project );
    if ( ! is_dir( $php_dir ) ) return;

    // 1. Shared config first — other files depend on get_setting helpers.
    $shared = $php_dir . '/shared-config.php';
    if ( file_exists( $shared ) ) require_once $shared;

    // 2. Email builders — REST handlers call these.
    //    Support both naming conventions used by OSC and OTG.
    foreach ( [ 'quiz-email-builder.php', 'email-templates.php' ] as $email_file ) {
        $path = $php_dir . '/' . $email_file;
        if ( file_exists( $path ) ) require_once $path;
    }

    // 3. REST routes — last, after all dependencies are defined.
    $routes = $php_dir . '/rest-routes.php';
    if ( file_exists( $routes ) ) require_once $routes;

    // 4. Any remaining PHP files not covered above (future extensibility).
    $loaded = [
        realpath( $shared )  ?: '',
        realpath( $php_dir . '/quiz-email-builder.php' ) ?: '',
        realpath( $php_dir . '/email-templates.php' )    ?: '',
        realpath( $routes )  ?: '',
    ];

    foreach ( glob( $php_dir . '/*.php' ) ?: [] as $file ) {
        if ( ! in_array( realpath( $file ), $loaded, true ) ) {
            require_once $file;
        }
    }
}