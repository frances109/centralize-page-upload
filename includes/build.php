<?php
/**
 * includes/build.php
 *
 * FIX (Issue 1 — CSS):
 *   mhub.json supports a "plugin_prefix" field (e.g. "otg" for the OTG plugin,
 *   "osc" for the scorecard plugin). This prefix is used by
 *   mhub_enqueue_project_assets() to find CDN stylesheet handles registered
 *   by the project template (e.g. 'otg-bootstrap-css', 'otg-bi-css') and
 *   declare them as dependencies of the project's dist CSS.
 *
 *   Previously, plugin_prefix was read from mhub.json in mhub_read_project_config()
 *   but was NEVER stored in the database — the $update array in mhub_process_zip()
 *   did not include it. So $project->plugin_prefix was always NULL/empty, causing
 *   mhub_enqueue_project_assets() to fall back to the project slug as the prefix.
 *   For OTG (slug: magellan_otg or similar) this never matched 'otg-bootstrap-css',
 *   so no CDN deps were declared and Bootstrap CDN loaded after the dist CSS,
 *   overriding all custom styles.
 *
 *   Fix: add 'plugin_prefix' to the $update array in mhub_process_zip() so it is
 *   persisted to the DB and available at enqueue time.
 *
 *   Also fix: the DB schema (db.php) needs a plugin_prefix column — added via
 *   dbDelta in mhub_create_tables(). See db.php fix.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Process an uploaded ZIP: extract → register assets + templates.
 */
function mhub_process_zip( $project_id, $zip_tmp, $slug ) {
    $paths = mhub_project_paths( $slug );

    if ( is_dir( $paths['project_path'] ) ) mhub_rrmdir( $paths['project_path'] );
    wp_mkdir_p( $paths['project_path'] );

    $result = mhub_extract_zip( $zip_tmp, $paths['project_path'] );
    if ( is_wp_error( $result ) ) return $result;

    // Flatten if ZIP contains a single top-level folder
    $extracted_root = mhub_find_extracted_root( $paths['project_path'] );
    if ( $extracted_root !== $paths['project_path'] ) {
        mhub_flatten_into( $extracted_root, $paths['project_path'] );
    }

    // Verify dist/ exists
    $dist_path = $paths['project_path'] . '/dist';
    if ( ! is_dir( $dist_path ) ) {
        mhub_rrmdir( $paths['project_path'] );
        return new WP_Error( 'no_dist',
            'No dist/ folder found in your ZIP. ' .
            'Build locally first (npm run build / node build.mjs), then zip the project folder.'
        );
    }

    // Scan dist/ for CSS + JS
    $assets         = mhub_scan_dist_assets( $dist_path, $paths['dist_url'] );
    $assets['html'] = '';

    // Read mhub.json config
    $config = mhub_read_project_config( $paths['project_path'] );

    $existing = mhub_get_project( $project_id );
    $update   = [
        'status'      => 'active',
        'dist_path'   => $dist_path,
        'dist_url'    => $paths['dist_url'],
        'assets_json' => wp_json_encode( $assets ),
    ];

    // Apply mhub.json values only if the form left them blank
    if ( ! empty( $config['entry_mode'] )        && empty( $existing->entry_mode ) )        $update['entry_mode']        = sanitize_text_field( $config['entry_mode'] );
    if ( ! empty( $config['project_type'] )       && empty( $existing->project_type ) )      $update['project_type']      = sanitize_text_field( $config['project_type'] );
    if ( ! empty( $config['page_slug'] )          && empty( $existing->page_slug ) )         $update['page_slug']         = sanitize_text_field( $config['page_slug'] );
    if ( ! empty( $config['redirect_page_slug'] ) && empty( $existing->redirect_page_slug )) $update['redirect_page_slug']= sanitize_text_field( $config['redirect_page_slug'] );

    // FIX: persist plugin_prefix from mhub.json so mhub_enqueue_project_assets()
    // can find the correct CDN handle prefix (e.g. 'otg', 'osc').
    // Without this, $project->plugin_prefix is always NULL and Bootstrap CDN
    // handles are never declared as dependencies of the dist CSS.
    if ( ! empty( $config['plugin_prefix'] ) ) {
        $update['plugin_prefix'] = sanitize_text_field( $config['plugin_prefix'] );
    }

    mhub_update_project( $project_id, $update );

    return true;
}

/**
 * Extract ZIP, skip .git / __MACOSX / node_modules.
 */
function mhub_extract_zip( $zip_tmp_path, $dest_path ) {
    $zip = new ZipArchive();
    if ( $zip->open( $zip_tmp_path ) !== true ) {
        return new WP_Error( 'zip_open_failed', 'Could not open ZIP file.' );
    }

    $prefix = '';
    $first  = $zip->getNameIndex( 0 );
    if ( $first && strpos( $first, '/' ) !== false ) {
        $prefix = explode( '/', $first )[0] . '/';
    }

    for ( $i = 0; $i < $zip->numFiles; $i++ ) {
        $name = $zip->getNameIndex( $i );
        if ( $name === false ) continue;
        if ( strpos( $name, '.git/' )         !== false ) continue;
        if ( strpos( $name, '__MACOSX/' )     !== false ) continue;
        if ( strpos( $name, 'node_modules/' ) !== false ) continue;

        $rel  = $prefix ? ( strpos( $name, $prefix ) === 0 ? substr( $name, strlen( $prefix ) ) : $name ) : $name;
        if ( $rel === '' || $rel === '/' ) continue;

        $dest = $dest_path . '/' . $rel;
        if ( substr( $name, -1 ) === '/' ) {
            wp_mkdir_p( $dest );
        } else {
            wp_mkdir_p( dirname( $dest ) );
            file_put_contents( $dest, $zip->getFromIndex( $i ) );
        }
    }

    $zip->close();
    return true;
}

function mhub_find_extracted_root( $project_path ) {
    $items = array_diff( scandir( $project_path ), [ '.', '..' ] );
    if ( count( $items ) === 1 ) {
        $only = $project_path . '/' . reset( $items );
        if ( is_dir( $only ) ) return $only;
    }
    return $project_path;
}

function mhub_flatten_into( $src, $dest ) {
    foreach ( array_diff( scandir( $src ), [ '.', '..' ] ) as $item ) {
        rename( $src . '/' . $item, $dest . '/' . $item );
    }
    @rmdir( $src );
}

/**
 * Scan dist/ — returns only CSS and JS files.
 */
function mhub_scan_dist_assets( $dist_path, $dist_url ) {
    $assets = [ 'css' => [], 'js' => [], 'html' => '', 'bundled_vendor_css' => [] ];
    if ( ! is_dir( $dist_path ) ) return $assets;

    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator( $dist_path, FilesystemIterator::SKIP_DOTS )
    );

    $known_vendor_patterns = [
        'bootstrap-icons'  => 'bi-css',
        'bootstrap.min'    => 'bootstrap-css',
        'bootstrap-grid'   => 'bootstrap-css',
        'bootstrap-reboot' => 'bootstrap-css',
        'intltelinput'     => 'iti-css',
        'intl-tel-input'   => 'iti-css',
    ];

    foreach ( $it as $file ) {
        if ( ! $file->isFile() ) continue;
        $ext = strtolower( $file->getExtension() );

        if ( $ext !== 'css' && $ext !== 'js' ) continue;

        $real = $file->getRealPath();
        $rel  = ltrim( str_replace( $dist_path, '', $real ), '/\\' );
        $rel  = str_replace( '\\', '/', $rel );
        $url  = $dist_url . '/' . $rel;

        $is_in_assets_subdir = ( strpos( $rel, 'assets/' ) !== false );
        if ( $is_in_assets_subdir && $ext === 'js' ) {
            $filename = basename( $rel );
            if ( strpos( $filename, 'index-' ) === false ) continue;
        }

        if ( $ext === 'css' ) {
            if ( strpos( $rel, 'css/vendor/' ) !== false ) {
                $basename_lower = strtolower( basename( $rel, '.css' ) );
                foreach ( $known_vendor_patterns as $fragment => $handle_suffix ) {
                    if ( strpos( $basename_lower, $fragment ) !== false ) {
                        $assets['bundled_vendor_css'][] = [
                            'url'           => $url,
                            'handle_suffix' => $handle_suffix,
                        ];
                        break;
                    }
                }
            }
            $assets['css'][] = $url;
        }

        if ( $ext === 'js' ) $assets['js'][] = $url;
    }

    sort( $assets['css'] );
    sort( $assets['js'] );
    return $assets;
}

function mhub_read_project_config( $project_path ) {
    $f = $project_path . '/mhub.json';
    if ( ! file_exists( $f ) ) return [];
    return json_decode( file_get_contents( $f ), true ) ?: [];
}

/**
 * Main upload handler.
 */
function mhub_handle_project_upload( $post_data, $files ) {
    if ( empty( $post_data ) && empty( $files ) ) {
        $pm  = ini_get( 'post_max_size' );
        $um  = ini_get( 'upload_max_filesize' );
        return new WP_Error( 'post_too_large',
            "ZIP too large for PHP (post_max_size={$pm}, upload_max_filesize={$um}). See fix below."
        );
    }

    if ( isset( $files['mhub_zip']['error'] ) &&
         in_array( $files['mhub_zip']['error'], [ UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ], true ) ) {
        $um = ini_get( 'upload_max_filesize' );
        return new WP_Error( 'file_too_large',
            "ZIP exceeds PHP upload limit (upload_max_filesize={$um}). See fix below."
        );
    }

    $title              = sanitize_text_field( $post_data['mhub_title']              ?? '' );
    $slug               = sanitize_key(        $post_data['mhub_slug']               ?? '' );
    $project_type       = sanitize_text_field( $post_data['mhub_project_type']       ?? 'single' );
    $entry_mode         = sanitize_text_field( $post_data['mhub_entry_mode']         ?? 'fullpage' );
    $page_slug          = sanitize_text_field( $post_data['mhub_page_slug']          ?? '' );
    $redirect_page_slug = sanitize_text_field( $post_data['mhub_redirect_page_slug'] ?? '' );
    $project_id         = (int) ( $post_data['mhub_project_id'] ?? 0 );

    if ( ! $title || ! $slug ) {
        return new WP_Error( 'missing_fields', 'Title and slug are required.' );
    }

    $existing = mhub_get_project_by_slug( $slug );
    if ( $existing && (int) $existing->id !== $project_id ) {
        return new WP_Error( 'slug_taken', 'A project with this slug already exists.' );
    }

    if ( $project_type === 'single' ) {
        $redirect_page_slug = '';
    }

    $has_zip = isset( $files['mhub_zip'] ) && $files['mhub_zip']['error'] === UPLOAD_ERR_OK;

    if ( $project_id ) {
        mhub_update_project( $project_id, [
            'title'              => $title,
            'project_type'       => $project_type,
            'entry_mode'         => $entry_mode,
            'page_slug'          => $page_slug,
            'redirect_page_slug' => $redirect_page_slug,
        ] );
    } else {
        if ( ! $has_zip ) {
            return new WP_Error( 'no_zip', 'Please upload a project ZIP file.' );
        }
        $project_id = mhub_insert_project( [
            'title'              => $title,
            'slug'               => $slug,
            'project_type'       => $project_type,
            'entry_mode'         => $entry_mode,
            'page_slug'          => $page_slug,
            'redirect_page_slug' => $redirect_page_slug,
        ] );
        if ( ! $project_id ) {
            return new WP_Error( 'db_error', 'Could not create project record.' );
        }
    }

    if ( $has_zip ) {
        $fh    = fopen( $files['mhub_zip']['tmp_name'], 'rb' );
        $magic = fread( $fh, 4 );
        fclose( $fh );
        if ( $magic !== "PK\x03\x04" && $magic !== "PK\x05\x06" && $magic !== "PK\x07\x08" ) {
            return new WP_Error( 'invalid_zip', 'Uploaded file is not a valid ZIP archive.' );
        }

        $result = mhub_process_zip( $project_id, $files['mhub_zip']['tmp_name'], $slug );
        if ( is_wp_error( $result ) ) {
            if ( ! (int)( $post_data['mhub_project_id'] ?? 0 ) ) {
                global $wpdb;
                $wpdb->delete( $wpdb->prefix . 'mhub_projects', [ 'id' => $project_id ] );
            }
            return $result;
        }
    }

    $saved_project = mhub_get_project( $project_id );
    if ( $saved_project ) {
        mhub_maybe_create_pages( $saved_project );
    }

    return $project_id;
}

function mhub_parse_size( string $size ): int {
    $unit  = strtoupper( substr( trim( $size ), -1 ) );
    $value = (int) $size;
    switch ( $unit ) {
        case 'G': return $value * 1073741824;
        case 'M': return $value * 1048576;
        case 'K': return $value * 1024;
        default:  return $value;
    }
}

function mhub_maybe_create_pages( $project ): void {
    $slugs = [];
    if ( ! empty( $project->page_slug ) )          $slugs[] = $project->page_slug;
    if ( ! empty( $project->redirect_page_slug ) ) $slugs[] = $project->redirect_page_slug;

    foreach ( $slugs as $slug ) {
        $slug = sanitize_title( $slug );
        if ( empty( $slug ) ) continue;

        $existing = get_page_by_path( $slug, OBJECT, 'page' );
        if ( $existing ) continue;

        $page_id = wp_insert_post( [
            'post_title'   => ucwords( str_replace( [ '-', '_' ], ' ', $slug ) ),
            'post_name'    => $slug,
            'post_status'  => 'publish',
            'post_type'    => 'page',
            'post_content' => '',
            'meta_input'   => [
                '_mhub_project_slug' => $project->slug,
            ],
        ] );

        if ( $page_id && ! is_wp_error( $page_id ) ) {
            error_log( "Magellan Hub: Auto-created page '{$slug}' (ID {$page_id}) for project '{$project->slug}'" );
        }
    }
}