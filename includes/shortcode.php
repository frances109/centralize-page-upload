<?php
/**
 * includes/shortcode.php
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

        // Include the template FIRST so its wp_enqueue_style() calls for CDN
        // dependencies (Bootstrap etc.) are registered before mhub_enqueue_project_assets()
        // tries to declare them as deps on the dist CSS.
        include $template;
        $body = ob_get_clean();

        // NOW enqueue dist CSS — CDN handles registered by the template above
        // are available in wp_styles()->registered.
        mhub_enqueue_project_assets( $project, $current_slug );

        return $body;
    }

    mhub_enqueue_project_assets( $project, $current_slug );
    return '<div id="magellan-' . esc_attr( $slug ) . '-app" class="magellan-hub-app"></div>';
}

/* ── Asset enqueueing ─────────────────────────────────── */

/**
 * Enqueue CSS (only) for a project, plus inject window.magellanHub config.
 *
 * WHY JS IS NOT ENQUEUED HERE:
 * Both the OTG and OSC templates already call wp_enqueue_script() in hub mode
 * with a correct dependency chain (vendor → app bundle). If the hub also scans
 * and enqueues the same files under different handles, WordPress outputs every
 * script twice — jQuery loads twice, Bootstrap loads twice, the app initialises
 * twice. The templates own their JS; the hub must not duplicate it.
 *
 * WHY CSS IS ENQUEUED HERE:
 * OSC bundles vendor CSS (Bootstrap etc.) in dist/css/vendor/ and does not call
 * wp_enqueue_style() in hub mode, so the hub must serve it.
 * OTG loads CSS from CDN via wp_enqueue_style() inside the template. The hub
 * must enqueue OTG's dist CSS *after* those CDN handles are registered so it can
 * declare them as $deps and guarantee correct load order.
 *
 * CALL TIMING (critical):
 * This function must be called AFTER the template has been included (even via
 * ob_start / ob_get_clean), so that the template's CDN wp_enqueue_style() calls
 * are already in wp_styles()->registered by the time we collect $external_css_deps.
 * - Shortcode mode: called after include $template in mhub_render_shortcode().
 * - Fullpage mode: called inside fullpage-wrapper.php after ob_start() template capture.
 *
 * @param object      $project      The active project row.
 * @param string|null $current_slug The WP page slug currently being viewed.
 */
function mhub_enqueue_project_assets( $project, $current_slug = null ) {
    if ( ! $project->assets_json ) return;
    $assets = json_decode( $project->assets_json, true );
    if ( ! $assets ) return;

    $prefix        = 'mhub-' . sanitize_key( $project->slug );
    $plugin_prefix = ! empty( $project->plugin_prefix ) ? $project->plugin_prefix : sanitize_key( $project->slug );
    $version       = MHUB_VERSION;

    /* ── CSS ───────────────────────────────────────────────────────────────
     * Partition: vendor/ first, then app CSS.
     * Skip assets that belong to a different page (dynamic projects).
     */
    $css_vendor = [];
    $css_app    = [];

    foreach ( ( $assets['css'] ?? [] ) as $url ) {
        $rel = mhub_url_to_rel( $url, $project->dist_url );
        if ( mhub_is_other_page_asset( $rel, $current_slug, $project ) ) continue;
        if ( strpos( $rel, 'vendor/' ) !== false ) {
            $css_vendor[] = $url;
        } else {
            $css_app[] = $url;
        }
    }

    $css_ordered = array_merge( $css_vendor, $css_app );

    // Collect CDN CSS handles that the template registered (e.g. "otg-bootstrap-css",
    // "otg-bi-css"). Since this function is called AFTER template inclusion, those
    // handles are already registered and can be used as $deps on the dist CSS,
    // ensuring WordPress outputs them before our overriding dist styles.
    $external_css_deps = [];
    foreach ( array_keys( wp_styles()->registered ) as $handle ) {
        if ( strpos( $handle, $plugin_prefix . '-' ) === 0 ) {
            $external_css_deps[] = $handle;
        }
    }

    $prev_handle = null;
    foreach ( $css_ordered as $i => $url ) {
        $deps   = $external_css_deps;
        if ( $prev_handle ) $deps[] = $prev_handle;
        $handle = $prefix . '-css-' . $i;
        wp_enqueue_style( $handle, $url, $deps, $version );
        $prev_handle = $handle;
    }

    // ── JS: NOT enqueued by hub ──────────────────────────────────────────
    // Templates handle their own JS enqueuing in hub mode (see comments above).

    // Inject window.magellanHub runtime config before the app bundle runs.
    // Find a JS handle registered by the template to attach the inline script to.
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
        // No matching JS handle found — inject via wp_head as a fallback.
        add_action( 'wp_head', function() use ( $config_json ) {
            echo '<script>window.magellanHub=' . $config_json . ';</script>' . "\n";
        }, 5 );
    }
}

/**
 * Convert an absolute dist URL to a path relative to dist/.
 * e.g. ".../dist/css/vendor/bootstrap.min.css" → "css/vendor/bootstrap.min.css"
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
 * currently being viewed (so it should be skipped when enqueuing).
 *
 * FIX — comparison direction was reversed in the original code.
 *
 * The original checked: strpos($asset_basename, $other_slug)
 * e.g. strpos("download-guides", "outsourcing-download-guides") → always false
 * because the slug is longer than the filename — it can never be a substring of it.
 *
 * Correct check: strpos($other_slug, $asset_basename)
 * e.g. strpos("outsourcing-download-guides", "download-guides") → 14 → true → skip ✓
 *
 * Also normalises hyphens/underscores so e.g. "download_guides.css" still matches
 * the slug "outsourcing-download-guides".
 */
function mhub_is_other_page_asset( string $rel, ?string $current_slug, $project ): bool {
    if ( $project->project_type !== 'dynamic' ) return false;
    if ( empty( $current_slug ) ) return false;

    $slugs = mhub_get_all_page_slugs( $project );
    if ( count( $slugs ) < 2 ) return false;

    $normalize        = fn( $s ) => strtolower( str_replace( '_', '-', $s ) );
    $basename_no_ext  = pathinfo( basename( $rel ), PATHINFO_FILENAME );
    $normalized_asset = $normalize( $basename_no_ext );
    $normalized_current = $normalize( $current_slug );

    foreach ( $slugs as $slug ) {
        $normalized_slug = $normalize( $slug );
        if ( $normalized_slug === $normalized_current ) continue; // current page's asset → keep

        // The OTHER slug should CONTAIN the asset basename as a substring.
        // e.g. "outsourcing-download-guides" contains "download-guides"
        if ( strpos( $normalized_slug, $normalized_asset ) !== false ) {
            return true; // belongs to the other page → skip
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

/* ══════════════════════════════════════════════════════
   FULL-PAGE OVERRIDE
══════════════════════════════════════════════════════ */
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

        mhub_load_php_dir( $project );

        $template = mhub_find_template( $project, $current_slug );
        if ( ! $template ) {
            error_log( sprintf(
                'Magellan Hub: template not found for slug "%s" in project "%s". Expected: %s/%s.php',
                $current_slug, $project->slug,
                mhub_templates_path( $project ), $current_slug
            ) );
            continue;
        }

        // Store globals for fullpage-wrapper.php.
        // Asset enqueueing is intentionally deferred to fullpage-wrapper.php so
        // it runs AFTER the template body is captured (which fires the template's
        // wp_enqueue_style() CDN calls, making those handles available as deps).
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

function mhub_load_php_dir( $project ): void {
    $php_dir = mhub_php_path( $project );
    if ( ! is_dir( $php_dir ) ) return;
    foreach ( glob( $php_dir . '/*.php' ) ?: [] as $file ) {
        require_once $file;
    }
}