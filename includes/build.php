<?php
/**
 * includes/build.php
 *
 * Standard Magellan Hub ZIP structure:
 *
 *   project-slug/
 *   ├── dist/           REQUIRED — built CSS + JS (from npm run build)
 *   ├── assets/         images, fonts, PDFs, other media
 *   ├── templates/      PHP page templates — named after their page slug
 *   │   ├── {page_slug}.php          main page template
 *   │   └── {redirect_slug}.php      redirect page template (dynamic type only)
 *   ├── php/            backend PHP — endpoints, email builders, helpers
 *   └── mhub.json       optional: auto-configure on upload
 *
 * The plugin:
 *   1. Extracts ZIP → wp-uploads/magellan-hub/projects/{slug}/
 *   2. Scans dist/ for CSS + JS
 *   3. Registers templates/ PHP files for full-page override
 *   4. Injects window.magellanHub into every template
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
    $assets['html'] = ''; // templates are handled via PHP, not index.html

    // Read mhub.json config
    $config = mhub_read_project_config( $paths['project_path'] );

    // Apply mhub.json values only if the project fields aren't already set by the form
    $existing = mhub_get_project( $project_id );
    $update   = [
        'status'      => 'active',
        'dist_path'   => $dist_path,
        'dist_url'    => $paths['dist_url'],
        'assets_json' => wp_json_encode( $assets ),
    ];
    // Only overwrite slug fields from mhub.json if the form left them blank
    if ( ! empty( $config['entry_mode'] )         && empty( $existing->entry_mode ) )         $update['entry_mode']         = sanitize_text_field( $config['entry_mode'] );
    if ( ! empty( $config['project_type'] )        && empty( $existing->project_type ) )        $update['project_type']       = sanitize_text_field( $config['project_type'] );
    if ( ! empty( $config['page_slug'] )           && empty( $existing->page_slug ) )           $update['page_slug']          = sanitize_text_field( $config['page_slug'] );
    if ( ! empty( $config['redirect_page_slug'] )  && empty( $existing->redirect_page_slug ) )  $update['redirect_page_slug'] = sanitize_text_field( $config['redirect_page_slug'] );

    mhub_update_project( $project_id, $update );

    return true;
}

/**
 * Extract ZIP, skip .git / __MACOSX / node_modules, strip single top-level prefix.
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
 * Scan dist/ — returns only CSS and JS files (assets like images stay in assets/).
 *
 * FIX #4 — DEDUPLICATION OF BUNDLED VENDOR CSS
 * The OSC plugin bundles Bootstrap, Bootstrap Icons, and intlTelInput inside
 * dist/css/vendor/. The OTG plugin loads these same libraries from CDN via
 * wp_enqueue_style() inside its template. When the hub scans and enqueues
 * every file in dist/ indiscriminately, the bundled vendor CSS and the CDN
 * CSS both load on the same page — Bootstrap loads twice, causing specificity
 * collisions and style breakage.
 *
 * Fix: when the dist/css/vendor/ directory contains files whose basenames
 * match well-known CDN library patterns (bootstrap, bootstrap-icons,
 * intlTelInput / intl-tel-input), record them in the assets JSON under a
 * 'bundled_vendor_css' key. The shortcode.php enqueue function then skips
 * enqueueing these files if a handle registered by the template already
 * serves the same library (detected by handle-name prefix matching).
 *
 * For projects that DO bundle their own vendor CSS with no CDN equivalent
 * (i.e. the template does NOT register a matching external handle), the
 * bundled file is enqueued normally — nothing is lost.
 */
function mhub_scan_dist_assets( $dist_path, $dist_url ) {
    $assets = [ 'css' => [], 'js' => [], 'html' => '', 'bundled_vendor_css' => [] ];
    if ( ! is_dir( $dist_path ) ) return $assets;

    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator( $dist_path, FilesystemIterator::SKIP_DOTS )
    );

    // Patterns used to detect well-known vendor libraries bundled in dist/css/vendor/.
    // Key = fragment that appears in the filename (lowercased), value = handle prefix
    // used by templates when they enqueue the same library from CDN.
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

        // Skip non CSS/JS files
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
            // Check if this is a known vendor library file inside dist/css/vendor/
            if ( strpos( $rel, 'css/vendor/' ) !== false ) {
                $basename_lower = strtolower( basename( $rel, '.css' ) );
                foreach ( $known_vendor_patterns as $fragment => $handle_suffix ) {
                    if ( strpos( $basename_lower, $fragment ) !== false ) {
                        // Record as a bundled vendor CSS entry so shortcode.php
                        // can conditionally skip it if the CDN version is loaded.
                        $assets['bundled_vendor_css'][] = [
                            'url'           => $url,
                            'handle_suffix' => $handle_suffix,
                        ];
                        // Still add to the main css list — shortcode.php decides
                        // at enqueue-time whether to skip it.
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
    // Detect PHP limit silent failure (POST/FILES both empty)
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

    // For single type, clear redirect slug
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
        // Validate by magic bytes (PK signature) — works across all OS/browsers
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

    // Auto-create WordPress pages for this project's slugs (if they don't exist yet)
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

/**
 * Auto-create WordPress pages for a project if they don't exist.
 * Called after a project is saved with page slugs.
 *
 * @param object $project  The saved project DB row.
 */
function mhub_maybe_create_pages( $project ): void {
    $slugs = [];
    if ( ! empty( $project->page_slug ) )          $slugs[] = $project->page_slug;
    if ( ! empty( $project->redirect_page_slug ) ) $slugs[] = $project->redirect_page_slug;

    foreach ( $slugs as $slug ) {
        $slug = sanitize_title( $slug );
        if ( empty( $slug ) ) continue;

        // Check if a page with this slug already exists
        $existing = get_page_by_path( $slug, OBJECT, 'page' );
        if ( $existing ) continue; // Page already exists — don't touch it

        // Create the page
        $page_id = wp_insert_post( [
            'post_title'   => ucwords( str_replace( [ '-', '_' ], ' ', $slug ) ),
            'post_name'    => $slug,
            'post_status'  => 'publish',
            'post_type'    => 'page',
            'post_content' => '', // Content is served via fullpage-wrapper, not page content
            'meta_input'   => [
                '_mhub_project_slug' => $project->slug, // Track which project owns this page
            ],
        ] );

        if ( $page_id && ! is_wp_error( $page_id ) ) {
            error_log( "Magellan Hub: Auto-created page '{$slug}' (ID {$page_id}) for project '{$project->slug}'" );
        }
    }
}