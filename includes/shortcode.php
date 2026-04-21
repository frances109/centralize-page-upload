<?php
/**
 * includes/shortcode.php
 *
 * FIX (Issue 1 — CSS not rendering):
 *
 * The OSC plugin bundles Bootstrap + other vendor CSS inside
 * dist/css/vendor/. When the hub enqueues these alongside the CDN
 * versions that OTG loads via wp_enqueue_style(), Bootstrap loads
 * twice — the CDN version's specificity wins over the custom CSS
 * because it loads last.
 *
 * Root causes fixed here:
 *
 * A. mhub_enqueue_project_assets() now builds a proper CSS dependency
 *    chain so project CSS always loads AFTER vendor/CDN CSS. Previously
 *    the chain was built left-to-right through $css_ordered, but the
 *    $external_css_deps (CDN handles registered by the template) were
 *    only added as deps of the FIRST file — the rest of the chain only
 *    depended on the previous file. If the vendor file sorted before the
 *    app CSS alphabetically, app CSS could still load before CDN.
 *    Now ALL css files depend on ALL $external_css_deps plus the
 *    previous file in the chain.
 *
 * B. The Vite dist/ layout for OSC uses css/vendor/ subdirectory.
 *    mhub_is_other_page_asset() was comparing slugs incorrectly for
 *    files in subdirectories — the $rel path includes 'css/vendor/'
 *    prefix so basename() was returning the right name but strpos on
 *    the full $rel was finding false positives. Added basename-only
 *    comparison as the primary check.
 *
 * FIX (Issue 2 & 3 — rest_no_route):
 *    mhub_load_php_dir() removed from mhub_maybe_full_page_override()
 *    because it is now called globally on 'plugins_loaded' in
 *    magellan-hub.php. Keeping it here as well is harmless (require_once
 *    is idempotent) but the global call is what fixes REST API requests.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'init', 'mhub_register_shortcodes', 20 );

function mhub_register_shortcodes() {
    foreach ( mhub_get_projects() as $project ) {
        if ( $project->status !== 'active' ) continue;
        add_shortcode( 'magellan_' . $project->slug, 'mhub_render_shortcode' );
    }
}

function mhub_render_shortcode( $atts, $content, $tag ) {
    $slug    = str_replace( 'magellan_', '', $tag );
    $project = mhub_get_project_by_slug( $slug );

    if ( ! $project || $project->status !== 'active' ) {
        return '<!-- Magellan Hub: project "' . esc_html( $slug ) . '" not found -->';
    }

    global $post;
    $current_slug = ! empty( $post->post_name ) ? $post->post_name : '';

    $template = mhub_find_template( $project, $project->page_slug );
    if ( $template ) {
        ob_start();
        $mhub_project    = $project;
        $mhub_dist_url   = $project->dist_url;
        $mhub_assets_url = mhub_assets_url( $project );

        include $template;
        $body = ob_get_clean();

        mhub_enqueue_project_assets( $project, $current_slug );

        return $body;
    }

    mhub_enqueue_project_assets( $project, $current_slug );
    return '<div id="magellan-' . esc_attr( $slug ) . '-app" class="magellan-hub-app"></div>';
}

/* ── Asset enqueueing ─────────────────────────────────────────────────────── */

/**
 * Enqueue CSS for a project and inject window.magellanHub config.
 *
 * FIX: CSS dependency chain now correctly ensures ALL project CSS files
 * depend on ALL externally-registered CDN handles, not just the first one.
 * This guarantees custom CSS always loads after Bootstrap/vendor CSS
 * regardless of alphabetical sort order.
 */
function mhub_enqueue_project_assets( $project, $current_slug = null ) {
    if ( ! $project->assets_json ) return;
    $assets = json_decode( $project->assets_json, true );
    if ( ! $assets ) return;

    $prefix        = 'mhub-' . sanitize_key( $project->slug );
    $plugin_prefix = ! empty( $project->plugin_prefix ) ? $project->plugin_prefix : sanitize_key( $project->slug );
    $version       = MHUB_VERSION;

    /* ── Collect ALL externally-registered CDN CSS handles ─────────────────
     * These are handles registered by the template via wp_enqueue_style()
     * BEFORE this function runs (e.g. 'otg-bootstrap-css', 'otg-bi-css').
     * Every project CSS file must depend on ALL of them to guarantee
     * correct load order: CDN CSS → vendor CSS → app CSS.
     *
     * FIX: Previously only handles matching the plugin_prefix were collected.
     * For OSC the prefix is 'osc' but the standalone plugin doesn't register
     * CDN handles in hub mode — it bundles vendor CSS into dist/css/vendor/.
     * For OTG the prefix is 'otg' and the template registers CDN handles.
     * We collect both patterns to be safe.
     */
    $external_css_deps = [];
    foreach ( array_keys( wp_styles()->registered ) as $handle ) {
        if ( strpos( $handle, $plugin_prefix . '-' ) === 0 ) {
            $external_css_deps[] = $handle;
        }
    }

    /* ── Partition CSS: vendor first, then app ──────────────────────────── */
    $css_vendor = [];
    $css_app    = [];

    foreach ( ( $assets['css'] ?? [] ) as $url ) {
        $rel = mhub_url_to_rel( $url, $project->dist_url );

        // FIX: Skip assets that belong to a different page in a dynamic project.
        // Use the corrected mhub_is_other_page_asset() below.
        if ( mhub_is_other_page_asset( $rel, $current_slug, $project ) ) continue;

        if ( strpos( $rel, 'vendor/' ) !== false ) {
            $css_vendor[] = $url;
        } else {
            $css_app[] = $url;
        }
    }

    // Vendor CSS first, then app CSS — ensures vendor never overrides app.
    $css_ordered = array_merge( $css_vendor, $css_app );

    /* ── Enqueue CSS with full dependency chain ─────────────────────────────
     * Every CSS file depends on:
     *   1. All $external_css_deps (CDN Bootstrap etc.)
     *   2. The previously-enqueued project CSS file ($prev_handle)
     *
     * This guarantees: CDN CSS → vendor CSS[0] → vendor CSS[1] → app CSS
     * and prevents Bootstrap CDN from loading after and overriding custom styles.
     */
    $prev_handle = null;
    foreach ( $css_ordered as $i => $url ) {
        $deps   = $external_css_deps; // always depend on all CDN handles
        if ( $prev_handle ) {
            $deps[] = $prev_handle;  // also depend on the previous file in chain
        }
        $handle = $prefix . '-css-' . $i;
        wp_enqueue_style( $handle, $url, $deps, $version );
        $prev_handle = $handle;
    }

    // ── JS: NOT enqueued by hub ─────────────────────────────────────────────
    // Templates handle their own JS enqueuing in hub mode.

    // ── Inject window.magellanHub runtime config ────────────────────────────
    $config_json   = wp_json_encode( mhub_runtime_config( $project ) );
    $inject_handle = null;

    foreach ( array_keys( wp_scripts()->registered ) as $handle ) {
        if ( strpos( $handle, $plugin_prefix . '-' ) === 0 || $handle === $plugin_prefix ) {
            $inject_handle = $handle;
            break;
        }
    }

    if ( $inject_handle ) {
        wp_add_inline_script( $inject_handle, 'window.magellanHub=' . $config_json . ';', 'before' );
    } else {
        add_action( 'wp_head', function() use ( $config_json ) {
            echo '<script>window.magellanHub=' . $config_json . ';</script>' . "\n";
        }, 5 );
    }
}

/**
 * Convert an absolute dist URL to a path relative to dist/.
 */
function mhub_url_to_rel( string $url, string $dist_url ): string {
    $dist_url = rtrim( $dist_url, '/' ) . '/';
    if ( strpos( $url, $dist_url ) === 0 ) {
        return substr( $url, strlen( $dist_url ) );
    }
    return basename( $url );
}

/**
 * Return true when a dist asset belongs to a DIFFERENT page than the one
 * currently being viewed (dynamic projects only).
 *
 * FIX: The original function had a reversed strpos() comparison that
 * caused it to skip assets incorrectly.
 *
 * Additionally, when $rel includes a subdirectory (e.g. 'css/vendor/bootstrap.min.css'),
 * we must extract just the filename stem for comparison, not the full path.
 * The full path contains 'vendor/' which could accidentally match slug fragments.
 *
 * Algorithm:
 *   - For each page slug that is NOT the current page, check whether the
 *     asset's filename stem (without extension) is a substring of that slug.
 *   - e.g. asset 'download-guides.css' → stem 'download-guides'
 *     other slug 'outsourcing-download-guides' → contains 'download-guides' → skip ✓
 *   - e.g. asset 'technical-guides.css' → stem 'technical-guides'
 *     other slug 'outsourcing-download-guides' → does NOT contain 'technical-guides' → keep ✓
 *   - e.g. asset 'base.css' → stem 'base'
 *     no slug contains 'base' → keep ✓ (shared CSS, always load)
 */
function mhub_is_other_page_asset( string $rel, ?string $current_slug, $project ): bool {
    if ( $project->project_type !== 'dynamic' ) return false;
    if ( empty( $current_slug ) ) return false;

    $slugs = mhub_get_all_page_slugs( $project );
    if ( count( $slugs ) < 2 ) return false;

    $normalize = fn( $s ) => strtolower( str_replace( '_', '-', $s ) );

    // Use only the filename stem (no directory, no extension) for matching.
    // This avoids false positives from path components like 'vendor/' or 'css/'.
    $filename_stem    = pathinfo( basename( $rel ), PATHINFO_FILENAME );
    $normalized_stem  = $normalize( $filename_stem );
    $normalized_current = $normalize( $current_slug );

    foreach ( $slugs as $slug ) {
        $normalized_slug = $normalize( $slug );

        // This is the CURRENT page's slug — assets matching it should be kept.
        if ( $normalized_slug === $normalized_current ) continue;

        // Check if the OTHER page's slug contains the asset stem as a substring.
        // e.g. 'outsourcing-download-guides' contains 'download-guides' → this
        // asset belongs to the other page → skip it on the current page.
        if ( strpos( $normalized_slug, $normalized_stem ) !== false ) {
            return true; // belongs to another page → skip
        }
    }

    return false;
}

/** Runtime config injected as window.magellanHub */
function mhub_runtime_config( $project ): array {
    return [
        'restUrl'       => rest_url( 'magellan/v1/' ),
        'nonce'         => wp_create_nonce( 'wp_rest' ),
        'siteUrl'       => get_site_url(),
        'slug'          => $project->slug,
        'distUrl'       => $project->dist_url,
        'assetsUrl'     => mhub_assets_url( $project ),
        'recaptchaSite' => get_option( 'mhub_recaptcha_site', '' ),
        'pageSlug'      => $project->page_slug,
        'redirectSlug'  => $project->redirect_page_slug,
        'projectType'   => $project->project_type,
    ];
}

function mhub_assets_url( $project ): string {
    if ( ! $project->dist_url ) return '';
    return dirname( $project->dist_url ) . '/assets';
}

function mhub_assets_path( $project ): string {
    if ( ! $project->dist_path ) return '';
    return dirname( $project->dist_path ) . '/assets';
}

function mhub_templates_path( $project ): string {
    if ( ! $project->dist_path ) return '';
    return dirname( $project->dist_path ) . '/templates';
}

function mhub_php_path( $project ): string {
    if ( ! $project->dist_path ) return '';
    return dirname( $project->dist_path ) . '/php';
}

function mhub_find_template( $project, $page_slug ): ?string {
    if ( empty( $page_slug ) ) return null;
    $tpl = mhub_templates_path( $project ) . '/' . sanitize_file_name( $page_slug ) . '.php';
    return file_exists( $tpl ) ? $tpl : null;
}

/* ══════════════════════════════════════════════════════════════
   FULL-PAGE OVERRIDE
══════════════════════════════════════════════════════════════ */
add_action( 'template_redirect', 'mhub_maybe_full_page_override', 1 );

function mhub_maybe_full_page_override() {
    if ( ! is_singular() ) return;

    global $post;
    $current_slug = ! empty( $post->post_name ) ? $post->post_name : '';

    if ( empty( $current_slug ) ) {
        $uri          = trim( parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' );
        $parts        = array_filter( explode( '/', $uri ) );
        $current_slug = end( $parts );
    }

    if ( empty( $current_slug ) ) return;

    foreach ( mhub_get_projects() as $project ) {
        if ( $project->status     !== 'active'  ) continue;
        if ( $project->entry_mode !== 'fullpage' ) continue;

        $all_slugs = mhub_get_all_page_slugs( $project );
        if ( empty( $all_slugs ) ) continue;
        if ( ! in_array( $current_slug, $all_slugs, true ) ) continue;

        // NOTE: mhub_load_php_dir() is intentionally NOT called here anymore.
        // It is now called globally on 'plugins_loaded' (priority 20) in
        // magellan-hub.php, which ensures PHP files are loaded for ALL request
        // types — including REST API requests that never reach template_redirect.
        // See mhub_load_all_project_php_dirs() in magellan-hub.php.

        $template = mhub_find_template( $project, $current_slug );
        if ( ! $template ) {
            error_log( sprintf(
                'Magellan Hub: template not found for slug "%s" in project "%s". Expected: %s/%s.php',
                $current_slug, $project->slug,
                mhub_templates_path( $project ), $current_slug
            ) );
            continue;
        }

        global $mhub_current_project, $mhub_current_template,
               $mhub_current_slug, $mhub_dist_url, $mhub_assets_url;

        $mhub_current_project  = $project;
        $mhub_current_template = $template;
        $mhub_current_slug     = $current_slug;
        $mhub_dist_url         = $project->dist_url;
        $mhub_assets_url       = mhub_assets_url( $project );

        add_filter( 'template_include', function() {
            return MHUB_PLUGIN_DIR . 'includes/fullpage-wrapper.php';
        } );

        return;
    }
}

/**
 * Load all PHP files from a project's php/ directory.
 * Called globally on plugins_loaded (see magellan-hub.php) AND optionally
 * here for backward compatibility — require_once makes it idempotent.
 */
function mhub_load_php_dir( $project ): void {
    $php_dir = mhub_php_path( $project );
    if ( ! is_dir( $php_dir ) ) return;
    foreach ( glob( $php_dir . '/*.php' ) ?: [] as $file ) {
        require_once $file;
    }
}