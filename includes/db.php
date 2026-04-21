<?php
/**
 * includes/db.php
 *
 * project_type: 'single' | 'dynamic'
 *   single  — one page, no redirect (e.g. Scorecard)
 *   dynamic — has a redirect page after form submit (e.g. Guides → download page)
 *
 * entry_mode: 'shortcode' | 'fullpage'
 *
 * page_slug        — primary WP page slug (the main/entry page)
 * redirect_page_slug — secondary WP page slug (only for dynamic type)
 */

if ( ! defined( 'ABSPATH' ) ) exit;

function mhub_create_tables() {
    global $wpdb;
    $table   = $wpdb->prefix . 'mhub_projects';
    $charset = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE IF NOT EXISTS {$table} (
        id                 BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        title              VARCHAR(255)        NOT NULL DEFAULT '',
        slug               VARCHAR(100)        NOT NULL DEFAULT '',
        project_type       VARCHAR(20)         NOT NULL DEFAULT 'single',
        status             VARCHAR(20)         NOT NULL DEFAULT 'active',
        shortcode          VARCHAR(150)        NOT NULL DEFAULT '',
        dist_path          VARCHAR(500)        NOT NULL DEFAULT '',
        dist_url           VARCHAR(500)        NOT NULL DEFAULT '',
        assets_json        LONGTEXT,
        entry_mode         VARCHAR(20)         NOT NULL DEFAULT 'fullpage',
        page_slug          VARCHAR(200)        NOT NULL DEFAULT '',
        redirect_page_slug VARCHAR(200)        NOT NULL DEFAULT '',
        created_at         DATETIME            NOT NULL,
        updated_at         DATETIME            NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY slug (slug)
    ) {$charset};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
}

function mhub_get_projects( $args = [] ) {
    global $wpdb;
    $table   = $wpdb->prefix . 'mhub_projects';
    $orderby = isset( $args['orderby'] ) ? sanitize_sql_orderby( $args['orderby'] ) : 'created_at';
    $order   = strtoupper( $args['order'] ?? 'DESC' ) === 'ASC' ? 'ASC' : 'DESC';
    return $wpdb->get_results( "SELECT * FROM {$table} ORDER BY {$orderby} {$order}" );
}

function mhub_get_project( $id ) {
    global $wpdb;
    $table = $wpdb->prefix . 'mhub_projects';
    return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $id ) );
}

function mhub_get_project_by_slug( $slug ) {
    global $wpdb;
    $table = $wpdb->prefix . 'mhub_projects';
    return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE slug = %s", sanitize_key( $slug ) ) );
}

function mhub_insert_project( $data ) {
    global $wpdb;
    $table = $wpdb->prefix . 'mhub_projects';
    $now   = current_time( 'mysql' );
    $defaults = [
        'title'              => '',
        'slug'               => '',
        'project_type'       => 'single',
        'status'             => 'active',
        'shortcode'          => '',
        'dist_path'          => '',
        'dist_url'           => '',
        'assets_json'        => '',
        'entry_mode'         => 'fullpage',
        'page_slug'          => '',
        'redirect_page_slug' => '',
        'created_at'         => $now,
        'updated_at'         => $now,
    ];
    $row = array_merge( $defaults, $data );
    $row['shortcode'] = '[magellan_' . $row['slug'] . ']';
    $wpdb->insert( $table, $row );
    return $wpdb->insert_id;
}

function mhub_update_project( $id, $data ) {
    global $wpdb;
    $table              = $wpdb->prefix . 'mhub_projects';
    $data['updated_at'] = current_time( 'mysql' );
    return $wpdb->update( $table, $data, [ 'id' => (int) $id ] );
}

function mhub_delete_project( $id ) {
    global $wpdb;
    $table   = $wpdb->prefix . 'mhub_projects';
    $project = mhub_get_project( $id );
    if ( $project && $project->dist_path ) {
        $project_folder = dirname( $project->dist_path );
        if ( is_dir( $project_folder ) ) mhub_rrmdir( $project_folder );
    }
    return $wpdb->delete( $table, [ 'id' => (int) $id ] );
}

function mhub_rrmdir( $dir ) {
    if ( ! is_dir( $dir ) ) return;
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ( $items as $item ) {
        $item->isDir() ? rmdir( $item->getRealPath() ) : unlink( $item->getRealPath() );
    }
    rmdir( $dir );
}

function mhub_project_paths( $slug ) {
    $upload_dir = wp_upload_dir();
    $base_path  = $upload_dir['basedir'] . '/magellan-hub/projects/' . sanitize_key( $slug );
    $base_url   = $upload_dir['baseurl'] . '/magellan-hub/projects/' . sanitize_key( $slug );
    return [
        'project_path' => $base_path,
        'dist_path'    => $base_path . '/dist',
        'dist_url'     => $base_url  . '/dist',
    ];
}

/** Return all page slugs that belong to this project */
function mhub_get_all_page_slugs( $project ): array {
    $slugs = [];
    if ( ! empty( $project->page_slug ) )          $slugs[] = trim( $project->page_slug );
    if ( ! empty( $project->redirect_page_slug ) ) $slugs[] = trim( $project->redirect_page_slug );
    return array_filter( $slugs );
}
