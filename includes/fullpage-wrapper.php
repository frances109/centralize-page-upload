<?php
/**
 * includes/fullpage-wrapper.php
 *
 * Full-page override template.
 *
 * KEY CHANGE vs original:
 * The template is now included BEFORE wp_head() fires, using ob_start() to
 * capture its HTML output. This is necessary because templates call
 * wp_enqueue_style() for CDN dependencies (Bootstrap, Bootstrap Icons, etc.)
 * inside their PHP — and those calls must happen before wp_head() outputs
 * the <link> tags, so they can be declared as dependencies on the dist CSS
 * that the hub enqueues via mhub_enqueue_project_assets().
 *
 * Sequence:
 *   1. ob_start() — start capturing template HTML
 *   2. include $template — template PHP runs:
 *        - registers CDN CSS via wp_enqueue_style() (OTG)
 *        - registers/enqueues JS via wp_enqueue_script() (OTG, OSC)
 *        - outputs its HTML body into the buffer
 *   3. $body = ob_get_clean() — capture HTML, stop buffering
 *   4. mhub_enqueue_project_assets() — enqueue dist CSS with CDN deps now available
 *   5. Output DOCTYPE + <head> + wp_head() — all CSS correct order
 *   6. Output <body> + $body (captured template HTML)
 *   7. wp_footer() — all JS in correct order
 */

if ( ! defined( 'ABSPATH' ) ) exit;

global $mhub_current_project, $mhub_current_template,
       $mhub_current_slug, $mhub_dist_url, $mhub_assets_url;

$project      = $mhub_current_project;
$template     = $mhub_current_template;
$current_slug = $mhub_current_slug ?? '';

if ( ! $project || ! $template || ! file_exists( $template ) ) {
    wp_die( 'Magellan Hub: template not found.' );
}

// Ensure URL vars are set (fallback in case globals weren't populated)
if ( empty( $mhub_dist_url ) )   $mhub_dist_url   = $project->dist_url;
if ( empty( $mhub_assets_url ) ) $mhub_assets_url = mhub_assets_url( $project );

// ── Step 1-3: Capture template HTML ─────────────────────────────────────────
// Running the template now (before wp_head) allows its wp_enqueue_style() and
// wp_enqueue_script() calls to register their handles. These handles are then
// available when mhub_enqueue_project_assets() runs in step 4.
ob_start();
include $template;
$mhub_body = ob_get_clean();

// ── Step 4: Enqueue dist CSS with correct dependencies ──────────────────────
// CDN CSS handles registered by the template above (e.g. "otg-bootstrap-css")
// are now in wp_styles()->registered and will be picked up as $external_css_deps
// inside mhub_enqueue_project_assets().
mhub_enqueue_project_assets( $project, $current_slug );

// ── Steps 5-7: Output the full page ─────────────────────────────────────────
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex">
<?php wp_head(); ?>
</head>
<body class="mhub-fullpage mhub-project-<?php echo esc_attr( $project->slug ); ?>">
<?php echo $mhub_body; ?>
<?php wp_footer(); ?>
</body>
</html>