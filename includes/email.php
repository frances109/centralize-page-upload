<?php
/**
 * includes/email.php
 * All email send functions and HTML templates for Magellan Hub.
 *
 * Covers:
 *  - Scorecard: admin notification, user results
 *  - Guides: admin notification, user confirmation, consultation (admin + user)
 *  - Generic: admin notification for any other project
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/* ═══════════════════════════════════════════════════
   SCORECARD EMAILS
═══════════════════════════════════════════════════ */

function mhub_send_scorecard_admin( array $d ): void {
    $recipients = mhub_get_notify_emails();
    if ( empty( $recipients ) ) return;

    $name    = sanitize_text_field( $d['fullname'] ?? '' );
    $company = sanitize_text_field( $d['company']  ?? '' );
    $tier    = sanitize_text_field( $d['tier']      ?? 'N/A' );
    $score   = intval( $d['score'] ?? 0 );
    $email   = sanitize_email( $d['email'] ?? '' );
    $phone   = sanitize_text_field( $d['phone'] ?? '' );

    $subject = "[Magellan Scorecard] New Lead: {$name} – {$company} ({$tier})";

    $body  = mhub_email_header( 'New Scorecard Submission' );
    $body .= mhub_email_section( 'Contact Details', [
        'Name'    => $name,
        'Company' => $company,
        'Email'   => $email,
        'Phone'   => $phone,
    ] );
    $body .= mhub_email_section( 'Results', [
        'Tier'  => $tier,
        'Score' => $score,
        'Body'  => esc_html( $d['tier_body']  ?? '' ),
        'Goal'  => esc_html( $d['goal_line']  ?? '' ),
    ] );

    // Answers summary
    if ( ! empty( $d['answers'] ) && is_array( $d['answers'] ) ) {
        $body .= mhub_email_section( 'Quiz Answers', $d['answers'] );
    }

    $body .= mhub_email_footer();

    wp_mail( $recipients, $subject, $body, [ 'Content-Type: text/html; charset=UTF-8' ] );
}

function mhub_send_scorecard_user( array $d ): void {
    $email   = sanitize_email( $d['email'] ?? '' );
    $name    = sanitize_text_field( $d['fullname'] ?? '' );
    $tier    = sanitize_text_field( $d['tier']     ?? 'N/A' );
    $subject = 'Your Outsourcing Readiness Results – Magellan Solutions';

    $body  = mhub_email_header( 'Your Readiness Results' );
    $body .= '<p>Hi ' . esc_html( explode( ' ', $name )[0] ) . ',</p>';
    $body .= '<p>Thank you for completing the Outsourcing Readiness Scorecard. Here\'s a summary of your results:</p>';
    $body .= mhub_email_section( 'Your Results', [
        'Readiness Tier' => $tier,
        'Score'          => intval( $d['score'] ?? 0 ),
        'Recommendation' => esc_html( $d['tier_body']  ?? '' ),
        'Goal Insight'   => esc_html( $d['goal_line']  ?? '' ),
    ] );
    $body .= '<p>Our team will be in touch soon to discuss how Magellan Solutions can help you achieve your outsourcing goals.</p>';
    $body .= mhub_email_footer();

    wp_mail( $email, $subject, $body, [ 'Content-Type: text/html; charset=UTF-8' ] );
}

function mhub_send_scorecard_cta_admin( array $d ): void {
    $recipients = mhub_get_notify_emails();
    if ( empty( $recipients ) ) return;

    $name   = sanitize_text_field( $d['fullname'] ?? '' );
    $action = sanitize_text_field( $d['answers']['cta_action'] ?? '' );
    $tier   = sanitize_text_field( $d['tier'] ?? '' );

    $subject = "[Magellan Scorecard] CTA: {$action} – {$name}";

    $body  = mhub_email_header( 'Scorecard CTA Request' );
    $body .= mhub_email_section( 'Contact', [
        'Name'    => $name,
        'Email'   => $d['email'] ?? '',
        'Phone'   => $d['phone'] ?? '',
        'Company' => $d['company'] ?? '',
    ] );
    $body .= mhub_email_section( 'Request', [
        'Action' => $action,
        'Tier'   => $tier,
    ] );
    $body .= mhub_email_footer();

    wp_mail( $recipients, $subject, $body, [ 'Content-Type: text/html; charset=UTF-8' ] );
}

/* ═══════════════════════════════════════════════════
   GUIDES EMAILS
═══════════════════════════════════════════════════ */

function mhub_send_guides_admin( array $d ): void {
    $recipients = mhub_get_notify_emails();
    if ( empty( $recipients ) ) return;

    $name    = trim( ( $d['first_name'] ?? '' ) . ' ' . ( $d['last_name'] ?? '' ) );
    $company = sanitize_text_field( $d['company_name'] ?? '' );
    $subject = "[Magellan Guides] New Lead: {$name} – {$company}";

    $body  = mhub_email_header( 'New Guide Request' );
    $body .= mhub_email_section( 'Contact Details', [
        'Name'    => $name,
        'Company' => $company,
        'Email'   => $d['work_email']    ?? '',
        'Phone'   => $d['phone_number']  ?? '',
    ] );
    $body .= mhub_email_footer();

    wp_mail( $recipients, $subject, $body, [ 'Content-Type: text/html; charset=UTF-8' ] );
}

function mhub_send_guides_user( array $d ): void {
    $email   = sanitize_email( $d['work_email'] ?? '' );
    $name    = sanitize_text_field( $d['first_name'] ?? '' );
    $subject = 'Thank You – Magellan Solutions Executive Guides';

    $body  = mhub_email_header( 'Access Your Executive Guides' );
    $body .= '<p>Hi ' . esc_html( $name ) . ',</p>';
    $body .= '<p>Thank you for your interest in Magellan Solutions\' Executive Guides. Your download access has been granted.</p>';
    $body .= '<p>If you have any questions, feel free to reply to this email or contact us directly.</p>';
    $body .= mhub_email_footer();

    wp_mail( $email, $subject, $body, [ 'Content-Type: text/html; charset=UTF-8' ] );
}

function mhub_send_consultation_admin( array $d ): void {
    $recipients = mhub_get_notify_emails();
    if ( empty( $recipients ) ) return;

    $name    = trim( ( $d['first_name'] ?? '' ) . ' ' . ( $d['last_name'] ?? '' ) );
    $company = sanitize_text_field( $d['company_name'] ?? '' );
    $guide   = sanitize_text_field( $d['guide_name']   ?? '' );
    $subject = "[Magellan Guides] Consultation Request – {$name} ({$company})";

    $body  = mhub_email_header( 'Consultation Request' );
    $body .= mhub_email_section( 'Contact Details', [
        'Name'    => $name,
        'Company' => $company,
        'Email'   => $d['work_email']   ?? '',
        'Phone'   => $d['phone_number'] ?? '',
        'Guide'   => $guide,
    ] );
    $body .= mhub_email_footer();

    wp_mail( $recipients, $subject, $body, [ 'Content-Type: text/html; charset=UTF-8' ] );
}

function mhub_send_consultation_user( array $d ): void {
    $email   = sanitize_email( $d['work_email'] ?? '' );
    $name    = sanitize_text_field( $d['first_name'] ?? '' );
    $subject = 'Your Consultation Request – Magellan Solutions';

    $body  = mhub_email_header( 'Consultation Request Received' );
    $body .= '<p>Hi ' . esc_html( $name ) . ',</p>';
    $body .= '<p>Thank you for requesting a consultation with Magellan Solutions. Our team will be in touch within one business day.</p>';
    $body .= mhub_email_footer();

    wp_mail( $email, $subject, $body, [ 'Content-Type: text/html; charset=UTF-8' ] );
}

/* ═══════════════════════════════════════════════════
   GENERIC PROJECT EMAIL
═══════════════════════════════════════════════════ */

function mhub_send_generic_admin( $project, array $d ): void {
    $recipients = mhub_get_notify_emails();
    if ( empty( $recipients ) ) return;

    $name    = sanitize_text_field( $d['fullname'] ?? trim( ( $d['first_name'] ?? '' ) . ' ' . ( $d['last_name'] ?? '' ) ) );
    $email   = sanitize_email( $d['email'] ?? $d['work_email'] ?? '' );
    $company = sanitize_text_field( $d['company'] ?? $d['company_name'] ?? '' );
    $subject = "[{$project->title}] New Submission – {$name}";

    $body  = mhub_email_header( "New {$project->title} Submission" );
    $body .= mhub_email_section( 'Contact Details', [
        'Name'    => $name,
        'Email'   => $email,
        'Company' => $company,
        'Phone'   => $d['phone'] ?? $d['phone_number'] ?? '',
    ] );
    $body .= mhub_email_footer();

    wp_mail( $recipients, $subject, $body, [ 'Content-Type: text/html; charset=UTF-8' ] );
}

/* ═══════════════════════════════════════════════════
   EMAIL TEMPLATE HELPERS
═══════════════════════════════════════════════════ */

function mhub_email_header( string $title ): string {
    $logo_url = MHUB_PLUGIN_URL . 'assets/logo-email.png';
    return '<!DOCTYPE html><html><body style="margin:0;padding:0;background:#f5f5f5;font-family:Arial,sans-serif;">
    <table width="100%" cellpadding="0" cellspacing="0" style="background:#f5f5f5;padding:20px 0;">
    <tr><td align="center">
    <table width="600" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:8px;overflow:hidden;">
    <tr><td style="background:#1a2e4a;padding:24px 32px;">
        <h1 style="color:#ffffff;margin:0;font-size:20px;">' . esc_html( $title ) . '</h1>
        <p style="color:#a0aec0;margin:4px 0 0;font-size:13px;">Magellan Solutions</p>
    </td></tr>
    <tr><td style="padding:32px;">';
}

function mhub_email_section( string $heading, array $fields ): string {
    $html  = '<h3 style="color:#1a2e4a;border-bottom:2px solid #e2e8f0;padding-bottom:8px;">' . esc_html( $heading ) . '</h3>';
    $html .= '<table width="100%" cellpadding="0" cellspacing="0">';
    foreach ( $fields as $label => $value ) {
        if ( $value === '' || $value === null ) continue;
        $html .= '<tr>
            <td style="padding:6px 0;width:160px;color:#718096;font-size:14px;vertical-align:top;">' . esc_html( $label ) . '</td>
            <td style="padding:6px 0;color:#2d3748;font-size:14px;vertical-align:top;">' . esc_html( is_array( $value ) ? implode( ', ', $value ) : $value ) . '</td>
        </tr>';
    }
    $html .= '</table>';
    return $html;
}

function mhub_email_footer(): string {
    return '</td></tr>
    <tr><td style="background:#f7fafc;padding:16px 32px;text-align:center;">
        <p style="color:#a0aec0;font-size:12px;margin:0;">
            © ' . date('Y') . ' Magellan Solutions. All rights reserved.<br>
            This email was generated automatically by Magellan Hub.
        </p>
    </td></tr>
    </table>
    </td></tr></table>
    </body></html>';
}
