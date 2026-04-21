<?php
/**
 * admin/menu.php
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'admin_menu', 'mhub_register_admin_menu' );

// Ensure the DB table always exists and is up to date.
// dbDelta is safe to run on every load — it only adds missing columns, never drops.
add_action( 'admin_init', function () {
    $db_version = get_option( 'mhub_db_version', '0' );
    if ( $db_version !== MHUB_VERSION ) {
        mhub_create_tables();
        update_option( 'mhub_db_version', MHUB_VERSION );
    }
} );

function mhub_register_admin_menu() {
    add_menu_page( 'Magellan Hub', 'Magellan Hub', 'manage_options', 'magellan-hub',
        'mhub_render_projects_page', 'dashicons-layout', 30 );
    add_submenu_page( 'magellan-hub', 'Projects', 'Projects', 'manage_options',
        'magellan-hub', 'mhub_render_projects_page' );
    add_submenu_page( 'magellan-hub', 'Add New Project', 'Add New Project', 'manage_options',
        'magellan-hub-new', 'mhub_render_project_editor' );
    add_submenu_page( 'magellan-hub', 'Settings', 'Settings', 'manage_options',
        'magellan-hub-settings', 'mhub_render_settings_page' );
}

add_action( 'admin_enqueue_scripts', 'mhub_admin_assets' );

function mhub_admin_assets( $hook ) {
    if ( strpos( $hook, 'magellan-hub' ) === false ) return;
    wp_enqueue_style(  'mhub-admin', MHUB_PLUGIN_URL . 'assets/admin.css', [], MHUB_VERSION );
    wp_enqueue_script( 'mhub-admin', MHUB_PLUGIN_URL . 'assets/admin.js', [ 'jquery' ], MHUB_VERSION, true );
    wp_localize_script( 'mhub-admin', 'mhubAdmin', [
        'ajaxUrl' => admin_url( 'admin-ajax.php' ),
        'nonce'   => wp_create_nonce( 'mhub_admin_nonce' ),
    ] );
}

add_action( 'wp_ajax_mhub_delete_project', 'mhub_ajax_delete_project' );

function mhub_ajax_delete_project() {
    check_ajax_referer( 'mhub_admin_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized', 403 );
    mhub_delete_project( intval( $_POST['project_id'] ?? 0 ) );
    wp_send_json_success( 'Deleted.' );
}
