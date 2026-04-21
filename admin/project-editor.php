<?php
/**
 * admin/project-editor.php
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function mhub_render_project_editor() {
    $project_id = (int) ( $_GET['id'] ?? 0 );
    $project    = $project_id ? mhub_get_project( $project_id ) : null;
    $is_edit    = (bool) $project;
    $errors     = [];
    $success    = false;

    if ( $_SERVER['REQUEST_METHOD'] === 'POST' && isset( $_POST['mhub_save_project'] ) ) {
        check_admin_referer( 'mhub_save_project' );
        $result = mhub_handle_project_upload( $_POST, $_FILES );
        if ( is_wp_error( $result ) ) {
            $errors[] = $result->get_error_message();
        } else {
            $project_id = $result;
            $project    = mhub_get_project( $project_id );
            $is_edit    = true;
            $success    = true;
        }
    }

    $page_url            = admin_url( 'admin.php?page=magellan-hub' );
    $project_type_val    = $project->project_type  ?? 'single';
    $entry_mode_val      = $project->entry_mode    ?? 'fullpage';
    $page_slug_val       = $project->page_slug     ?? '';
    $redirect_slug_val   = $project->redirect_page_slug ?? '';

    // PHP limit warning
    $post_max_bytes      = mhub_parse_size( ini_get('post_max_size') );
    $upload_max_bytes    = mhub_parse_size( ini_get('upload_max_filesize') );
    $limit_mb            = round( min( $post_max_bytes, $upload_max_bytes ) / 1048576 );
    ?>
    <div class="wrap mhub-wrap">
        <div class="mhub-header">
            <div>
                <h1><?php echo $is_edit ? 'Edit Project' : 'Add New Project'; ?></h1>
                <a href="<?php echo esc_url( $page_url ); ?>" class="mhub-back-link">← Back to Projects</a>
            </div>
        </div>

        <?php if ( $limit_mb < 64 ) : ?>
        <div class="notice notice-warning">
            <p><strong>⚠ PHP upload limit is <?php echo esc_html( $limit_mb ); ?> MB.</strong>
            ZIP files with images/PDFs can exceed this.
            <a href="#mhub-php-fix">See how to fix ↓</a></p>
        </div>
        <?php endif; ?>

        <?php foreach ( $errors as $err ) :
            $is_limit_err = stripos( $err, 'too large' ) !== false || stripos( $err, 'limit' ) !== false;
        ?>
        <div class="notice notice-error is-dismissible">
            <p><?php echo esc_html( $err ); ?></p>
            <?php if ( $is_limit_err ) : ?>
            <div class="mhub-fix-box" id="mhub-php-fix">
                <strong>How to fix PHP upload limits</strong>
                <p>Add these lines to your <code>php.ini</code> and restart your web server:</p>
                <pre>upload_max_filesize = 128M
post_max_size = 128M
memory_limit = 256M</pre>
                <p><strong>OR</strong> add to <code>wp-config.php</code> (before the <code>/* That's all, stop editing! */</code> line):</p>
                <pre>@ini_set( 'upload_max_filesize', '128M' );
@ini_set( 'post_max_size',       '128M' );
@ini_set( 'memory_limit',        '256M' );</pre>
                <p>
                    <strong>WAMP:</strong> Left-click tray → PHP → php.ini &bull;
                    <strong>XAMPP:</strong> C:\xampp\php\php.ini &bull;
                    <strong>cPanel:</strong> MultiPHP INI Editor &bull;
                    <strong>VPS:</strong> /etc/php/8.x/apache2/php.ini
                </p>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>

        <?php if ( $success ) : ?>
        <div class="notice notice-success is-dismissible"><p>✓ Project saved successfully.</p></div>
        <?php endif; ?>

        <div class="mhub-editor-layout">
        <div class="mhub-editor-main">
        <form method="post" enctype="multipart/form-data" id="mhub-project-form">
            <?php wp_nonce_field( 'mhub_save_project' ); ?>
            <input type="hidden" name="mhub_project_id" value="<?php echo esc_attr( $project_id ); ?>">
            <input type="hidden" name="mhub_save_project" value="1">

            <!-- Title -->
            <div class="mhub-field-group">
                <label for="mhub_title">Project Title <span class="required">*</span></label>
                <input type="text" id="mhub_title" name="mhub_title"
                       value="<?php echo esc_attr( $project->title ?? '' ); ?>"
                       placeholder="e.g. Outsourcing Readiness Scorecard"
                       class="mhub-input-full" required
                       <?php echo $is_edit ? 'readonly' : ''; ?>>
            </div>

            <!-- Slug -->
            <div class="mhub-field-group">
                <label for="mhub_slug">Project Slug <span class="required">*</span></label>
                <div class="mhub-slug-row">
                    <span class="mhub-slug-prefix">magellan_</span>
                    <input type="text" id="mhub_slug" name="mhub_slug"
                           value="<?php echo esc_attr( $project->slug ?? '' ); ?>"
                           placeholder="scorecard" class="mhub-input-slug"
                           pattern="[a-z0-9_-]+" required
                           <?php echo $is_edit ? 'readonly' : ''; ?>>
                </div>
                <?php if ( ! $is_edit ) : ?>
                    <p class="mhub-field-hint">Lowercase, numbers, hyphens and underscores only. Becomes shortcode: <code>[magellan_slug]</code></p>
                <?php else : ?>
                    <p class="mhub-field-hint">Shortcode: <code><?php echo esc_html( $project->shortcode ); ?></code></p>
                <?php endif; ?>
            </div>

            <!-- Project Type -->
            <div class="mhub-field-group">
                <label>Project Type <span class="required">*</span></label>
                <div class="mhub-radio-group">
                    <label class="mhub-radio-option <?php echo $project_type_val === 'single' ? 'mhub-radio-selected' : ''; ?>">
                        <input type="radio" name="mhub_project_type" value="single"
                               <?php checked( $project_type_val, 'single' ); ?>>
                        <span class="mhub-radio-icon">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                        </span>
                        <span class="mhub-radio-text">
                            <strong>Single Page</strong>
                            <small>One standalone page — no redirects (e.g. Scorecard)</small>
                        </span>
                    </label>
                    <label class="mhub-radio-option <?php echo $project_type_val === 'dynamic' ? 'mhub-radio-selected' : ''; ?>">
                        <input type="radio" name="mhub_project_type" value="dynamic"
                               <?php checked( $project_type_val, 'dynamic' ); ?>>
                        <span class="mhub-radio-icon">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/></svg>
                        </span>
                        <span class="mhub-radio-text">
                            <strong>Dynamic Page</strong>
                            <small>Has a redirect page after form submit (e.g. Guides → Download page)</small>
                        </span>
                    </label>
                </div>
            </div>

            <!-- Display Mode -->
            <div class="mhub-field-group">
                <label>Display Mode <span class="required">*</span></label>
                <div class="mhub-radio-group">
                    <label class="mhub-radio-option <?php echo $entry_mode_val === 'fullpage' ? 'mhub-radio-selected' : ''; ?>">
                        <input type="radio" name="mhub_entry_mode" value="fullpage"
                               <?php checked( $entry_mode_val, 'fullpage' ); ?>>
                        <span class="mhub-radio-icon">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
                        </span>
                        <span class="mhub-radio-text">
                            <strong>Full Page Override</strong>
                            <small>Bypasses theme — serves project template directly on the WP page</small>
                        </span>
                    </label>
                    <label class="mhub-radio-option <?php echo $entry_mode_val === 'shortcode' ? 'mhub-radio-selected' : ''; ?>">
                        <input type="radio" name="mhub_entry_mode" value="shortcode"
                               <?php checked( $entry_mode_val, 'shortcode' ); ?>>
                        <span class="mhub-radio-icon">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg>
                        </span>
                        <span class="mhub-radio-text">
                            <strong>Shortcode</strong>
                            <small>Embed with <code>[magellan_<?php echo esc_html( $project->slug ?? 'slug' ); ?>]</code> inside any page</small>
                        </span>
                    </label>
                </div>
            </div>

            <!-- Page Slugs — dynamic based on project type -->
            <div class="mhub-field-group" id="mhub-page-slugs-section">
                <label>WordPress Page Slugs</label>

                <!-- Main page slug (always shown) -->
                <div class="mhub-slug-field">
                    <label for="mhub_page_slug" class="mhub-sub-label">
                        <span id="mhub-page-slug-label">Main Page Slug</span>
                    </label>
                    <input type="text" id="mhub_page_slug" name="mhub_page_slug"
                           value="<?php echo esc_attr( $page_slug_val ); ?>"
                           placeholder="e.g. outsourcing-scorecard"
                           class="mhub-input-full">
                    <p class="mhub-field-hint" id="mhub-page-slug-hint">
                        The WP page that displays this project. The template file must be named <code>{slug}.php</code> inside <code>templates/</code>.
                    </p>
                </div>

                <!-- Redirect page slug (dynamic type only) -->
                <div class="mhub-slug-field" id="mhub-redirect-slug-field" style="<?php echo $project_type_val === 'dynamic' ? '' : 'display:none;'; ?> margin-top:12px;">
                    <label for="mhub_redirect_page_slug" class="mhub-sub-label">Redirect Page Slug</label>
                    <input type="text" id="mhub_redirect_page_slug" name="mhub_redirect_page_slug"
                           value="<?php echo esc_attr( $redirect_slug_val ); ?>"
                           placeholder="e.g. outsourcing-download-guides"
                           class="mhub-input-full">
                    <p class="mhub-field-hint">
                        The WP page users are redirected to after form submission.
                        Its template must be named <code>{redirect-slug}.php</code> inside <code>templates/</code>.
                    </p>
                </div>
            </div>

            <!-- ZIP Upload -->
            <div class="mhub-field-group">
                <label for="mhub_zip">
                    <?php echo $is_edit
                        ? 'Upload New ZIP <span class="mhub-optional">(leave blank to keep current)</span>'
                        : 'Pre-built Project ZIP <span class="required">*</span>'; ?>
                </label>
                <div class="mhub-upload-area" id="mhub-upload-area">
                    <input type="file" id="mhub_zip" name="mhub_zip" accept=".zip"
                           class="mhub-file-input" <?php echo ! $is_edit ? 'required' : ''; ?>>
                    <div class="mhub-upload-prompt">
                        <div class="mhub-upload-icon">📦</div>
                        <p><strong>Click to browse</strong> or drag &amp; drop your pre-built ZIP</p>
                        <p class="mhub-field-hint">
                            Build locally first, then zip and upload.<br>
                            ZIP must contain <code>dist/</code>, <code>assets/</code>, <code>templates/</code>.
                            <a href="#mhub-upload-guide" class="mhub-guide-link">See structure guide ↓</a>
                        </p>
                    </div>
                    <div class="mhub-upload-selected" id="mhub-upload-selected" style="display:none;">
                        <span style="color:var(--mhub-green);font-size:18px;">✓</span>
                        <span id="mhub-upload-filename"></span>
                        <button type="button" id="mhub-upload-clear" class="mhub-btn-link">Remove</button>
                    </div>
                </div>
                <?php if ( $is_edit && $project->status === 'active' ) : ?>
                <p class="mhub-field-hint mhub-hint-success">✓ Assets active. Upload a new ZIP to replace.</p>
                <?php endif; ?>
            </div>

            <div class="mhub-form-actions">
                <button type="submit" class="mhub-btn-primary mhub-btn-lg">
                    <?php echo $is_edit ? '💾 Save Project' : '🚀 Create Project'; ?>
                </button>
                <a href="<?php echo esc_url( $page_url ); ?>" class="button mhub-btn-cancel">Cancel</a>
            </div>
        </form>

        <!-- Upload Guide -->
        <div class="mhub-card mhub-upload-guide" id="mhub-upload-guide">
            <h3 class="mhub-card-title">📖 ZIP Structure Guide</h3>
            <p>Build locally, zip the output, and upload. The plugin reads your pre-built files — no Node.js on the server.</p>

            <div class="mhub-guide-tabs">
                <button class="mhub-tab active" data-tab="single">Single Page</button>
                <button class="mhub-tab" data-tab="dynamic">Dynamic Page</button>
                <button class="mhub-tab" data-tab="mhub">mhub.json</button>
            </div>

            <div class="mhub-tab-content active" id="mhub-tab-single">
                <pre class="mhub-dir-tree">scorecard.zip
└── scorecard/
    ├── dist/                      ← REQUIRED: CSS + JS directly here
    │   ├── index-abc123.js        ← main bundle
    │   ├── index-abc123.css       ← main stylesheet
    │   └── assets/                ← Vite: keep this subfolder as-is
    │       ├── logo-xyz.webp      ← hashed images (auto-referenced by JS)
    │       └── *.js               ← Vite chunk files (do NOT enqueue manually)
    ├── assets/                    ← source images for templates
    │   ├── logo.webp
    │   └── background.webp
    ├── templates/                 ← PHP page templates
    │   └── outsourcing-scorecard.php   ← named after Main Page Slug
    ├── php/                       ← backend PHP (auto-loaded)
    │   ├── quiz-endpoint.php
    │   └── quiz-email-builder.php
    └── mhub.json</pre>
                <p class="mhub-field-hint">
                    Template filename must <strong>exactly match</strong> the Main Page Slug.<br>
                    <strong>Vite note:</strong> Keep <code>dist/assets/</code> intact — Vite uses dynamic imports that require it.
                    The plugin auto-detects and only enqueues <code>index-*.js</code> and <code>index-*.css</code>.
                </p>
            </div>

            <div class="mhub-tab-content" id="mhub-tab-dynamic">
                <pre class="mhub-dir-tree">outsourcing-technical-guides.zip
└── outsourcing-technical-guides/
    ├── dist/                      ← REQUIRED: CSS + JS directly here (no subdirs)
    │   ├── base.css
    │   ├── technical-guides.css
    │   ├── download-guides.css
    │   ├── technical-guides.js
    │   └── download-guides.js
    ├── assets/                    ← images, logos
    │   ├── logo.webp
    │   ├── logo-email.png
    │   └── background.webp
    ├── templates/                 ← PHP page templates
    │   ├── outsourcing-technical-guides.php   ← Main Page Slug
    │   └── outsourcing-download-guides.php    ← Redirect Page Slug
    ├── php/                       ← backend PHP (auto-loaded)
    │   └── email-templates.php
    ├── pdf/                       ← optional extra folders
    │   └── *.pdf
    └── mhub.json</pre>
                <p class="mhub-field-hint">
                    Both template filenames must <strong>exactly match</strong> their page slugs.<br>
                    For manually-built projects (esbuild / clean-css): put CSS + JS <strong>directly in <code>dist/</code></strong> — no <code>css/</code> or <code>js/</code> subfolders.
                </p>
            </div>

            <div class="mhub-tab-content" id="mhub-tab-mhub">
                <p>Add <code>mhub.json</code> to your project root to auto-fill the form on upload:</p>
                <pre class="mhub-dir-tree">{
  "entry_mode":         "fullpage",
  "project_type":       "dynamic",
  "page_slug":          "outsourcing-technical-guides",
  "redirect_page_slug": "outsourcing-download-guides"
}</pre>
                <table style="width:100%;font-size:13px;border-collapse:collapse;margin-top:8px;">
                    <tr style="background:#f3f4f6;"><th style="padding:6px 10px;text-align:left;">Field</th><th style="padding:6px 10px;text-align:left;">Values</th><th style="padding:6px 10px;text-align:left;">Description</th></tr>
                    <tr><td style="padding:6px 10px;border-bottom:1px solid #e5e7eb;"><code>entry_mode</code></td><td style="padding:6px 10px;border-bottom:1px solid #e5e7eb;"><code>fullpage</code> / <code>shortcode</code></td><td style="padding:6px 10px;border-bottom:1px solid #e5e7eb;">Display mode</td></tr>
                    <tr><td style="padding:6px 10px;border-bottom:1px solid #e5e7eb;"><code>project_type</code></td><td style="padding:6px 10px;border-bottom:1px solid #e5e7eb;"><code>single</code> / <code>dynamic</code></td><td style="padding:6px 10px;border-bottom:1px solid #e5e7eb;">Single or multi-page</td></tr>
                    <tr><td style="padding:6px 10px;border-bottom:1px solid #e5e7eb;"><code>page_slug</code></td><td style="padding:6px 10px;border-bottom:1px solid #e5e7eb;">WP page slug</td><td style="padding:6px 10px;border-bottom:1px solid #e5e7eb;">Main page (auto-created if missing)</td></tr>
                    <tr><td style="padding:6px 10px;"><code>redirect_page_slug</code></td><td style="padding:6px 10px;">WP page slug</td><td style="padding:6px 10px;">Redirect page — dynamic type only (auto-created if missing)</td></tr>
                </table>
            </div>

            <div class="mhub-guide-rules">
                <h4>Rules</h4>
                <ul>
                    <li>✅ Build locally first (<code>npm run build</code> or <code>node build.mjs</code>)</li>
                    <li>✅ CSS + JS must be directly in <code>dist/</code> (no <code>css/</code> or <code>js/</code> subdirs)</li>
                    <li>✅ Vite projects: <code>dist/assets/</code> subfolder is fine — plugin handles it automatically</li>
                    <li>✅ Template filename must exactly match the page slug (e.g. <code>my-slug.php</code>)</li>
                    <li>✅ Pages are auto-created in WordPress when you save the project</li>
                    <li>✅ PHP files in <code>php/</code> are auto-loaded — REST endpoints register automatically</li>
                    <li>❌ Do NOT include <code>node_modules/</code> in the ZIP</li>
                    <li>❌ Do NOT use hardcoded URLs — use <code>$mhub_dist_url</code> and <code>$mhub_assets_url</code></li>
                </ul>
            </div>
        </div>

        </div><!-- /.mhub-editor-main -->

        <!-- Sidebar -->
        <?php if ( $is_edit && $project ) : ?>
        <div class="mhub-editor-sidebar">
            <div class="mhub-card">
                <h3 class="mhub-card-title">Project Info</h3>
                <span class="mhub-badge mhub-status-<?php echo esc_attr( $project->status ); ?>">
                    <?php echo esc_html( ucfirst( $project->status ) ); ?>
                </span>

                <?php if ( $project->shortcode ) : ?>
                <div class="mhub-shortcode-block" style="margin-top:12px;">
                    <p class="mhub-card-label">Shortcode</p>
                    <div class="mhub-shortcode-copy">
                        <code><?php echo esc_html( $project->shortcode ); ?></code>
                        <button class="mhub-copy-btn" data-copy="<?php echo esc_attr( $project->shortcode ); ?>">📋</button>
                    </div>
                </div>
                <?php endif; ?>

                <div class="mhub-card-meta" style="margin-top:12px;">
                    <div class="mhub-meta-row"><span>Type</span><span><?php echo $project->project_type === 'dynamic' ? '🔄 Dynamic' : '📄 Single'; ?></span></div>
                    <div class="mhub-meta-row"><span>Mode</span><span><?php echo $project->entry_mode === 'fullpage' ? '🖥 Full-page' : '📋 Shortcode'; ?></span></div>
                    <?php if ( $project->page_slug ) : ?>
                    <div class="mhub-meta-row"><span>Main Page</span><span><code><?php echo esc_html( $project->page_slug ); ?></code></span></div>
                    <?php endif; ?>
                    <?php if ( $project->redirect_page_slug ) : ?>
                    <div class="mhub-meta-row"><span>Redirect Page</span><span><code><?php echo esc_html( $project->redirect_page_slug ); ?></code></span></div>
                    <?php endif; ?>
                    <div class="mhub-meta-row"><span>Created</span><span><?php echo esc_html( date( 'M j, Y', strtotime( $project->created_at ) ) ); ?></span></div>
                </div>
            </div>

            <?php if ( $project->assets_json ) :
                $assets = json_decode( $project->assets_json, true );
                $project_path = dirname( $project->dist_path );
                $has_templates = is_dir( $project_path . '/templates' );
                $has_php       = is_dir( $project_path . '/php' );
                $has_assets    = is_dir( $project_path . '/assets' );
            ?>
            <div class="mhub-card">
                <h3 class="mhub-card-title">Registered Files</h3>

                <p class="mhub-card-label">dist/ — CSS (<?php echo count( $assets['css'] ?? [] ); ?>)</p>
                <ul class="mhub-asset-list">
                    <?php foreach ( $assets['css'] ?? [] as $url ) : ?>
                        <li><?php echo esc_html( basename( $url ) ); ?></li>
                    <?php endforeach; ?>
                </ul>

                <p class="mhub-card-label">dist/ — JS (<?php echo count( $assets['js'] ?? [] ); ?>)</p>
                <ul class="mhub-asset-list">
                    <?php foreach ( $assets['js'] ?? [] as $url ) : ?>
                        <li><?php echo esc_html( basename( $url ) ); ?></li>
                    <?php endforeach; ?>
                </ul>

                <?php if ( $has_templates ) :
                    $tpl_files = glob( $project_path . '/templates/*.php' ) ?: [];
                ?>
                <p class="mhub-card-label">templates/ (<?php echo count( $tpl_files ); ?>)</p>
                <ul class="mhub-asset-list">
                    <?php foreach ( $tpl_files as $f ) : ?>
                        <li><?php echo esc_html( basename( $f ) ); ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>

                <?php if ( $has_php ) :
                    $php_files = glob( $project_path . '/php/*.php' ) ?: [];
                ?>
                <p class="mhub-card-label">php/ (<?php echo count( $php_files ); ?>)</p>
                <ul class="mhub-asset-list">
                    <?php foreach ( $php_files as $f ) : ?>
                        <li><?php echo esc_html( basename( $f ) ); ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        </div><!-- /.mhub-editor-layout -->
    </div>
    <?php
}
