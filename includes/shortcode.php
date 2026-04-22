<?php
/**
 * includes/shortcode.php
 *
 * Fixes applied in this version:
 *
 * FIX A — rest_no_route:
 *   mhub_load_php_dir() is no longer called here during template_redirect.
 *   It is now called globally from magellan-hub.php on 'plugins_loaded' p20,
 *   which covers REST API requests that never hit template_redirect.
 *
 * FIX B — CSS not rendering (OTG: Bootstrap overriding custom CSS):
 *   The $external_css_deps collection now searches for CDN handles using the
 *   plugin_prefix stored in the DB (e.g. 'otg' → finds 'otg-bootstrap-css').
 *   The plugin_prefix is now correctly saved from mhub.json by build.php.
 *
 * FIX C — CSS not rendering (OSC: bundled vendor CSS loading after app CSS):
 *   OSC bundles vendor CSS (Bootstrap etc.) inside dist/css/vendor/ and does
 *   NOT register CDN handles in hub mode. So $external_css_deps is always []
 *   for OSC. The vendor/app partition + sequential $prev_handle chaining
 *   ensures vendor loads first — but ONLY if the internal chain is built
 *   correctly. This is already correct when vendor/ files sort before app files.
 *
 * FIX D — plugin_prefix DB fallback:
 *   If plugin_prefix was not stored in the DB (existing installs before the
 *   db.php column was added), fall back to reading mhub.json directly from
 *   the project's extracted path. This means existing projects work correctly
 *   without requiring a re-upload.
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

/* ─────────────────────────────────────────────────────────────────────────────
   ASSET ENQUEUING
   ─────────────────────────────────────────────────────────────────────────────

   CSS load order required for every project:
     1. CDN CSS registered by the template (e.g. otg-bootstrap-css, otg-bi-css)
        → declared via wp_enqueue_style() inside the template's ob_start block
        → already in wp_styles()->registered when this function runs
     2. Bundled vendor CSS from dist/css/vendor/ (OSC pattern)
        → must load AFTER CDN CSS if both exist, BEFORE app CSS always
     3. App CSS (scorecard.css, base.css, technical-guides.css, etc.)
        → must be last so it wins specificity over vendor CSS

   The $external_css_deps array collects handles from group 1.
   The vendor/app partition handles ordering between groups 2 and 3.
   The $prev_handle chain serialises the full sequence.
──────────────────────────────────────────────────────────────────────────── */
function mhub_enqueue_project_assets( $project, $current_slug = null ) {
    if ( ! $project->assets_json ) return;
    $assets = json_decode( $project->assets_json, true );
    if ( ! $assets ) return;

    $prefix  = 'mhub-' . sanitize_key( $project->slug );
    $version = MHUB_VERSION;

    /* ── Resolve plugin_prefix ────────────────────────────────────────────────
     * FIX D: plugin_prefix may be empty for projects uploaded before the
     * db.php column was added. Fall back to reading mhub.json from disk so
     * existing projects work without needing a re-upload.
     */
    $plugin_prefix = ! empty( $project->plugin_prefix )
        ? trim( $project->plugin_prefix )
        : mhub_read_plugin_prefix_from_disk( $project );

    /* ── Collect CDN CSS handles registered by the template ───────────────────
     * The template was included inside ob_start() in fullpage-wrapper.php
     * BEFORE this function runs. Any wp_enqueue_style() calls inside the
     * template (e.g. 'otg-bootstrap-css') are now in wp_styles()->registered.
     *
     * We match handles that start with '{plugin_prefix}-' to find exactly the
     * handles this project's template registered, not handles from other plugins.
     */
    $external_css_deps = [];

    if ( ! empty( $plugin_prefix ) ) {
        foreach ( array_keys( wp_styles()->registered ) as $handle ) {
            if ( strpos( $handle, $plugin_prefix . '-' ) === 0 ) {
                $external_css_deps[] = $handle;
            }
        }
    }

    /* ── Partition CSS into vendor and app ────────────────────────────────────
     * vendor = dist/css/vendor/* (Bootstrap, BI icons, intlTelInput bundled by OSC)
     * app    = everything else (scorecard.css, base.css, technical-guides.css, etc.)
     *
     * Skip assets that belong to a different page in a dynamic project.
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

    // Vendor first, app after — ensures: Bootstrap(vendor) → scorecard.css(app)
    $css_ordered = array_merge( $css_vendor, $css_app );

    /* ── Enqueue CSS with dependency chain ────────────────────────────────────
     * Each file depends on:
     *   - All $external_css_deps (CDN handles registered by the template)
     *   - The previously-enqueued file in this project's chain ($prev_handle)
     *
     * Full guaranteed order:
     *   CDN Bootstrap (external_css_deps)
     *     → vendor/bootstrap.min.css (prev_handle chain, also deps on CDN)
     *     → vendor/bootstrap-icons.min.css
     *     → scorecard.css  ← wins specificity, loads last ✓
     */
    $prev_handle = null;
    foreach ( $css_ordered as $i => $url ) {
        $deps = $external_css_deps; // always depend on ALL CDN handles
        if ( $prev_handle ) {
            $deps[] = $prev_handle;
        }
        $handle = $prefix . '-css-' . $i;
        wp_enqueue_style( $handle, $url, array_unique( $deps ), $version );
        $prev_handle = $handle;
    }

    // ── JS: NOT enqueued by hub ────────────────────────────────────────────────
    // Templates enqueue their own JS via wp_enqueue_script() in hub mode.
    // Hub enqueueing JS here causes double-loading (jQuery, Bootstrap, app bundle
    // all load twice), which breaks initialisation.

    /* ── Inject window.magellanHub runtime config ─────────────────────────────
     * Attach as inline script before the first JS handle this project's
     * template registered (identified by the plugin_prefix pattern).
     */
    $config_json   = wp_json_encode( mhub_runtime_config( $project ) );
    $inject_handle = null;

    if ( ! empty( $plugin_prefix ) ) {
        foreach ( array_keys( wp_scripts()->registered ) as $handle ) {
            if ( strpos( $handle, $plugin_prefix . '-' ) === 0 || $handle === $plugin_prefix ) {
                $inject_handle = $handle;
                break;
            }
        }
    }

    if ( $inject_handle ) {
        wp_add_inline_script( $inject_handle, 'window.magellanHub=' . $config_json . ';', 'before' );
    } else {
        // No matching JS handle yet — fall back to wp_head (priority 5 = very early)
        add_action( 'wp_head', function() use ( $config_json ) {
            echo '<script>window.magellanHub=' . $config_json . ';</script>' . "\n";
        }, 5 );
    }
}

/* ─────────────────────────────────────────────────────────────────────────────
   HELPER: read plugin_prefix from mhub.json on disk
   Used as fallback when the DB column is empty (pre-column installs).
──────────────────────────────────────────────────────────────────────────── */
function mhub_read_plugin_prefix_from_disk( $project ): string {
    if ( empty( $project->dist_path ) ) return '';
    $json_path = dirname( $project->dist_path ) . '/mhub.json';
    if ( ! file_exists( $json_path ) ) return '';
    $config = json_decode( file_get_contents( $json_path ), true ) ?: [];
    return sanitize_text_field( $config['plugin_prefix'] ?? '' );
}

/* ─────────────────────────────────────────────────────────────────────────────
   HELPER: URL → relative path within dist/
──────────────────────────────────────────────────────────────────────────── */
function mhub_url_to_rel( string $url, string $dist_url ): string {
    $dist_url = rtrim( $dist_url, '/' ) . '/';
    if ( strpos( $url, $dist_url ) === 0 ) {
        return substr( $url, strlen( $dist_url ) );
    }
    return basename( $url );
}

/* ─────────────────────────────────────────────────────────────────────────────
   HELPER: should this asset be skipped on the current page?
   For dynamic projects (form + download pages), each page loads only its
   own CSS/JS. Shared assets (base.css) are always loaded.

   Algorithm: extract the filename stem (no directory, no extension).
   If the OTHER page's slug contains that stem → it belongs to the other page.
   e.g. stem='download-guides', other slug='outsourcing-download-guides'
        strpos('outsourcing-download-guides','download-guides') → 14 → skip ✓
   e.g. stem='base', no slug contains 'base' → keep ✓
──────────────────────────────────────────────────────────────────────────── */
function mhub_is_other_page_asset( string $rel, ?string $current_slug, $project ): bool {
    if ( $project->project_type !== 'dynamic' ) return false;
    if ( empty( $current_slug ) ) return false;

    $slugs = mhub_get_all_page_slugs( $project );
    if ( count( $slugs ) < 2 ) return false;

    $normalize       = fn( $s ) => strtolower( str_replace( '_', '-', $s ) );
    $stem            = pathinfo( basename( $rel ), PATHINFO_FILENAME );
    $normalized_stem = $normalize( $stem );
    $normalized_curr = $normalize( $current_slug );

    foreach ( $slugs as $slug ) {
        $normalized_slug = $normalize( $slug );
        if ( $normalized_slug === $normalized_curr ) continue;
        if ( strpos( $normalized_slug, $normalized_stem ) !== false ) {
            return true;
        }
    }

    return false;
}

/* ─────────────────────────────────────────────────────────────────────────────
   RUNTIME CONFIG
──────────────────────────────────────────────────────────────────────────── */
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

/* ─────────────────────────────────────────────────────────────────────────────
   FULL-PAGE OVERRIDE
──────────────────────────────────────────────────────────────────────────── */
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

        // php/ files already loaded by mhub_load_all_project_php_dirs() on
        // plugins_loaded. The call here is kept for safety (require_once = idempotent).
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