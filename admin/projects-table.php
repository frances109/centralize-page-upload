<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function mhub_render_projects_page() {
    if ( isset( $_GET['action'], $_GET['id'] ) && $_GET['action'] === 'delete' ) {
        check_admin_referer( 'mhub_delete_' . (int) $_GET['id'] );
        mhub_delete_project( (int) $_GET['id'] );
        echo '<div class="notice notice-success is-dismissible"><p>Project deleted.</p></div>';
    }
    $projects = mhub_get_projects();
    ?>
    <div class="wrap mhub-wrap">
        <div class="mhub-header">
            <div><h1 class="wp-heading-inline">Magellan Hub</h1>
            <span class="mhub-subtitle">Front-end Project Manager</span></div>
            <a href="<?php echo esc_url( admin_url('admin.php?page=magellan-hub-new') ); ?>" class="page-title-action mhub-btn-primary">+ Add New Project</a>
        </div>
        <?php if ( empty( $projects ) ) : ?>
        <div class="mhub-empty-state">
            <div class="mhub-empty-icon">📦</div>
            <h2>No Projects Yet</h2>
            <p>Build locally, zip, upload. No Node.js required on the server.</p>
            <a href="<?php echo esc_url( admin_url('admin.php?page=magellan-hub-new') ); ?>" class="mhub-btn-primary">Add Your First Project</a>
        </div>
        <?php else : ?>
        <div class="mhub-stats-row">
            <?php
            $active   = count( array_filter( $projects, fn($p) => $p->status === 'active' ) );
            $single   = count( array_filter( $projects, fn($p) => $p->project_type === 'single' ) );
            $dynamic  = count( array_filter( $projects, fn($p) => $p->project_type === 'dynamic' ) );
            ?>
            <div class="mhub-stat"><span class="mhub-stat-number"><?php echo count($projects); ?></span><span class="mhub-stat-label">Total</span></div>
            <div class="mhub-stat"><span class="mhub-stat-number"><?php echo $active; ?></span><span class="mhub-stat-label">Active</span></div>
            <div class="mhub-stat"><span class="mhub-stat-number"><?php echo $single; ?></span><span class="mhub-stat-label">Single Page</span></div>
            <div class="mhub-stat"><span class="mhub-stat-number"><?php echo $dynamic; ?></span><span class="mhub-stat-label">Dynamic Page</span></div>
        </div>
        <table class="wp-list-table widefat fixed striped mhub-table">
            <thead><tr>
                <th style="width:22%">Title</th>
                <th style="width:20%">Shortcode</th>
                <th style="width:12%">Type</th>
                <th style="width:10%">Mode</th>
                <th style="width:10%">Status</th>
                <th style="width:12%">Created</th>
                <th style="width:14%">Actions</th>
            </tr></thead>
            <tbody>
            <?php foreach ( $projects as $project ) :
                $edit_url   = admin_url( 'admin.php?page=magellan-hub-new&id=' . $project->id );
                $delete_url = wp_nonce_url( admin_url('admin.php?page=magellan-hub&action=delete&id='.$project->id), 'mhub_delete_'.$project->id );
            ?>
            <tr>
                <td>
                    <strong><a href="<?php echo esc_url($edit_url); ?>"><?php echo esc_html($project->title); ?></a></strong>
                    <div class="mhub-row-meta"><?php echo esc_html($project->slug); ?></div>
                    <?php if ( $project->page_slug ) : ?>
                    <div class="mhub-row-meta">📄 <?php echo esc_html( $project->page_slug ); ?>
                        <?php if ( $project->redirect_page_slug ) : ?>
                         → <?php echo esc_html( $project->redirect_page_slug ); ?>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ( $project->shortcode ) : ?>
                    <code class="mhub-shortcode"><?php echo esc_html($project->shortcode); ?></code>
                    <button class="mhub-copy-btn" data-copy="<?php echo esc_attr($project->shortcode); ?>">📋</button>
                    <?php else : ?><span class="mhub-muted">—</span><?php endif; ?>
                </td>
                <td>
                    <span class="mhub-badge" style="background:<?php echo $project->project_type==='dynamic'?'#dbeafe;color:#1d4ed8':'#f3f4f6;color:#374151'; ?>">
                        <?php echo $project->project_type === 'dynamic' ? '🔄 Dynamic' : '📄 Single'; ?>
                    </span>
                </td>
                <td>
                    <span class="mhub-badge" style="background:<?php echo $project->entry_mode==='fullpage'?'#fef3c7;color:#92400e':'#f3f4f6;color:#374151'; ?>">
                        <?php echo $project->entry_mode === 'fullpage' ? '🖥 Full-page' : '📋 Shortcode'; ?>
                    </span>
                </td>
                <td><span class="mhub-badge mhub-status-<?php echo esc_attr($project->status); ?>"><?php echo esc_html(ucfirst($project->status)); ?></span></td>
                <td class="mhub-muted"><?php echo esc_html(date('M j, Y', strtotime($project->created_at))); ?></td>
                <td class="mhub-actions">
                    <a href="<?php echo esc_url($edit_url); ?>" class="button button-small">Edit</a>
                    <a href="<?php echo esc_url($delete_url); ?>" class="button button-small mhub-btn-danger" onclick="return confirm('Delete this project and all files?')">Delete</a>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
    <?php
}
