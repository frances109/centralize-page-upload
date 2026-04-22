<?php
/**
 * includes/fullpage-wrapper.php
 *
 * Full-page override template.
 *
 * Execution order (critical for CSS correctness):
 *   1. ob_start()
 *   2. include $template  → template's wp_enqueue_style() CDN calls fire here
 *                         → template's wp_enqueue_script() calls fire here
 *                         → HTML body buffered
 *   3. $mhub_body = ob_get_clean()
 *   4. mhub_enqueue_project_assets()  → CDN handles now in wp_styles()->registered
 *                                     → dist CSS enqueued with CDN as deps
 *   5. wp_head() outputs all CSS in correct order
 *   6. $mhub_body (template HTML) output
 *   7. wp_footer() outputs all JS
 *
 * FIX: Added null-checks on globals before use to prevent fatal errors when
 * the wrapper is somehow invoked without mhub_maybe_full_page_override having
 * set the globals (e.g. a stale template_include filter from a previous request
 * in an object-cache scenario).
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

// Ensure URL vars are set
if ( empty( $mhub_dist_url ) )   $mhub_dist_url   = $project->dist_url;
if ( empty( $mhub_assets_url ) ) $mhub_assets_url = mhub_assets_url( $project );

// ── Step 1-3: Capture template output ────────────────────────────────────────
// Running the template NOW (before wp_head) allows its wp_enqueue_style() and
// wp_enqueue_script() calls to register handles. These are then available when
// mhub_enqueue_project_assets() runs in step 4 below.
ob_start();
include $template;
$mhub_body = ob_get_clean();

// ── Step 4: Enqueue dist CSS (CDN handles now registered from template) ───────
mhub_enqueue_project_assets( $project, $current_slug );

// ── Steps 5-7: Output full page ──────────────────────────────────────────────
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