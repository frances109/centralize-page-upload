<?php
/**
 * admin/settings.php
 * Global settings: reCAPTCHA v3 keys, lead notification emails.
 * Server Build Environment section removed — builds happen locally.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'admin_init', 'mhub_register_settings' );

function mhub_register_settings() {
    register_setting( 'mhub_settings', 'mhub_recaptcha_site',   [ 'sanitize_callback' => 'sanitize_text_field' ] );
    register_setting( 'mhub_settings', 'mhub_recaptcha_secret', [ 'sanitize_callback' => 'sanitize_text_field' ] );
    register_setting( 'mhub_settings', 'mhub_notify_emails',    [ 'sanitize_callback' => 'sanitize_text_field' ] );
}

function mhub_render_settings_page() {
    $saved = isset( $_GET['settings-updated'] );
    ?>
    <div class="wrap mhub-wrap">
        <div class="mhub-header">
            <div>
                <h1>Magellan Hub — Settings</h1>
                <span class="mhub-subtitle">Global configuration for all projects</span>
            </div>
        </div>

        <?php if ( $saved ) : ?>
            <div class="notice notice-success is-dismissible"><p>✓ Settings saved.</p></div>
        <?php endif; ?>

        <form method="post" action="options.php">
            <?php settings_fields( 'mhub_settings' ); ?>

            <!-- reCAPTCHA -->
            <div class="mhub-card mhub-settings-card">
                <h2 class="mhub-card-title mhub-settings-section-title">🔒 reCAPTCHA v3</h2>
                <p class="mhub-settings-desc">
                    Protects all project forms from spam bots.
                    Get your keys at <a href="https://www.google.com/recaptcha/admin" target="_blank">Google reCAPTCHA Admin Console</a>.
                    Leave blank to disable reCAPTCHA (not recommended for production).
                </p>
                <table class="form-table mhub-settings-table">
                    <tr>
                        <th><label for="mhub_recaptcha_site">Site Key</label></th>
                        <td>
                            <input type="text" id="mhub_recaptcha_site" name="mhub_recaptcha_site"
                                   value="<?php echo esc_attr( get_option( 'mhub_recaptcha_site', '' ) ); ?>"
                                   class="regular-text" placeholder="6Lc...">
                            <p class="description">Used in front-end JS — safe to expose publicly.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="mhub_recaptcha_secret">Secret Key</label></th>
                        <td>
                            <input type="password" id="mhub_recaptcha_secret" name="mhub_recaptcha_secret"
                                   value="<?php echo esc_attr( get_option( 'mhub_recaptcha_secret', '' ) ); ?>"
                                   class="regular-text" placeholder="6Lc...">
                            <p class="description">Used server-side only. Never expose this key publicly.</p>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- Lead Emails -->
            <div class="mhub-card mhub-settings-card">
                <h2 class="mhub-card-title mhub-settings-section-title">📧 Lead Notification Emails</h2>
                <p class="mhub-settings-desc">
                    Admin email addresses that receive lead notifications from all Magellan Hub project form submissions.
                </p>
                <table class="form-table mhub-settings-table">
                    <tr>
                        <th><label for="mhub_notify_emails">Notification Email(s)</label></th>
                        <td>
                            <input type="text" id="mhub_notify_emails" name="mhub_notify_emails"
                                   value="<?php echo esc_attr( get_option( 'mhub_notify_emails', get_option( 'admin_email' ) ) ); ?>"
                                   class="large-text"
                                   placeholder="sales@company.com, manager@company.com">
                            <p class="description">
                                One email or multiple separated by commas.<br>
                                All addresses receive notifications from <strong>every</strong> project's form submissions.
                            </p>
                        </td>
                    </tr>
                </table>
            </div>

            <?php submit_button( 'Save Settings', 'primary mhub-btn-primary' ); ?>
        </form>
    </div>
    <?php
}
