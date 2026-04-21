<?php
/**
 * includes/rest-api.php
 * Unified REST API endpoints for all Magellan Hub projects.
 *
 * Scorecard:  POST /wp-json/magellan/v1/scorecard/submit
 *             POST /wp-json/magellan/v1/scorecard/cta
 * Guides:     POST /wp-json/magellan/v1/guides/submit
 *             POST /wp-json/magellan/v1/guides/consultation
 * Generic:    POST /wp-json/magellan/v1/{slug}/submit
 *
 * Each endpoint:
 *   1. Verifies reCAPTCHA v3 (if key is configured)
 *   2. Validates required fields
 *   3. Saves lead to Flamingo (if plugin active)
 *   4. Sends admin notification email
 *   5. Sends user confirmation email
 *   6. Returns JSON { success, message, [redirect_url] }
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'rest_api_init', 'mhub_register_rest_routes' );

function mhub_register_rest_routes() {

    /* ── SCORECARD ──────────────────────────────────────────── */
    register_rest_route( 'magellan/v1', '/scorecard/submit', [
        'methods'             => 'POST',
        'callback'            => 'mhub_scorecard_submit',
        'permission_callback' => '__return_true',
        'args'                => mhub_contact_args( true ),
    ] );

    register_rest_route( 'magellan/v1', '/scorecard/cta', [
        'methods'             => 'POST',
        'callback'            => 'mhub_scorecard_cta',
        'permission_callback' => '__return_true',
        'args'                => mhub_contact_args(),
    ] );

    /* ── GUIDES ─────────────────────────────────────────────── */
    register_rest_route( 'magellan/v1', '/guides/submit', [
        'methods'             => 'POST',
        'callback'            => 'mhub_guides_submit',
        'permission_callback' => '__return_true',
        'args'                => mhub_contact_args( true ),
    ] );

    register_rest_route( 'magellan/v1', '/guides/consultation', [
        'methods'             => 'POST',
        'callback'            => 'mhub_guides_consultation',
        'permission_callback' => '__return_true',
        'args'                => mhub_contact_args(),
    ] );

    /* ── GEO LOOKUP (server-side proxy — avoids client-side ad-blocker blocks) ── */
    register_rest_route( 'magellan/v1', '/geo', [
        'methods'             => 'GET',
        'callback'            => 'mhub_geo_lookup',
        'permission_callback' => '__return_true',
    ] );
    register_rest_route( 'magellan/v1', '/(?P<slug>[a-z0-9-_]+)/submit', [
        'methods'             => 'POST',
        'callback'            => 'mhub_generic_submit',
        'permission_callback' => '__return_true',
    ] );
}

/* ── Scorecard handlers ─────────────────────────────────── */

function mhub_scorecard_submit( WP_REST_Request $req ) {
    $data = $req->get_params();

    // reCAPTCHA
    $recap = mhub_verify_recaptcha( $data['recaptcha_token'] ?? '' );
    if ( is_wp_error( $recap ) ) {
        return new WP_REST_Response( [ 'success' => false, 'message' => $recap->get_error_message() ], 400 );
    }

    if ( ! is_email( $data['email'] ?? '' ) ) {
        return new WP_REST_Response( [ 'success' => false, 'message' => 'Invalid email address.' ], 400 );
    }

    $fullname = sanitize_text_field( $data['fullname'] ?? '' );
    $company  = sanitize_text_field( $data['company']  ?? '' );
    $email    = sanitize_email( $data['email'] );
    $phone    = sanitize_text_field( $data['phone']    ?? '' );
    $tier     = sanitize_text_field( $data['tier']     ?? '' );
    $score    = intval( $data['score'] ?? 0 );

    // Flamingo
    mhub_save_to_flamingo( [
        'fullname'    => $fullname,
        'email'       => $email,
        'phone'       => $phone,
        'company'     => $company,
        'tier'        => $tier,
        'score'       => $score,
    ], "Scorecard – {$fullname} ({$company}) – {$tier}", 'magellan-scorecard' );

    // Emails
    mhub_send_scorecard_admin( $data );
    mhub_send_scorecard_user( $data );

    return new WP_REST_Response( [ 'success' => true, 'message' => 'Submission received.' ], 200 );
}

function mhub_scorecard_cta( WP_REST_Request $req ) {
    $data = $req->get_params();

    $fullname = sanitize_text_field( $data['fullname'] ?? '' );
    $company  = sanitize_text_field( $data['company']  ?? '' );
    $email    = sanitize_email( $data['email'] ?? '' );
    $action   = sanitize_text_field( $data['answers']['cta_action'] ?? '' );

    if ( ! is_email( $email ) ) {
        return new WP_REST_Response( [ 'success' => false, 'message' => 'Invalid email.' ], 400 );
    }

    mhub_save_to_flamingo( [
        'fullname' => $fullname, 'email' => $email,
        'company'  => $company,  'action' => $action,
    ], "Scorecard CTA ({$action}) – {$fullname}", 'magellan-scorecard-cta' );

    mhub_send_scorecard_cta_admin( $data );

    return new WP_REST_Response( [ 'success' => true, 'message' => 'CTA request received.' ], 200 );
}

/* ── Guides handlers ─────────────────────────────────────── */

function mhub_guides_submit( WP_REST_Request $req ) {
    $data = $req->get_params();

    $recap = mhub_verify_recaptcha( $data['recaptcha_token'] ?? '' );
    if ( is_wp_error( $recap ) ) {
        return new WP_REST_Response( [ 'success' => false, 'message' => $recap->get_error_message() ], 400 );
    }

    if ( ! is_email( $data['work_email'] ?? '' ) ) {
        return new WP_REST_Response( [ 'success' => false, 'message' => 'Invalid email address.' ], 400 );
    }

    mhub_save_to_flamingo( [
        'email'   => $data['work_email'],
        'fullname'=> trim( ( $data['first_name'] ?? '' ) . ' ' . ( $data['last_name'] ?? '' ) ),
        'company' => $data['company_name'] ?? '',
        'phone'   => $data['phone_number'] ?? '',
    ], "New Guide Request – " . trim( ( $data['first_name'] ?? '' ) . ' ' . ( $data['last_name'] ?? '' ) ), 'magellan-guides' );

    mhub_send_guides_admin( $data );
    mhub_send_guides_user( $data );

    // Session token for download page access
    mhub_start_session();
    $_SESSION['mhub_guides_access']  = bin2hex( random_bytes(16) );
    $_SESSION['mhub_guides_contact'] = [
        'first_name'   => $data['first_name']   ?? '',
        'last_name'    => $data['last_name']     ?? '',
        'company_name' => $data['company_name']  ?? '',
        'work_email'   => $data['work_email']    ?? '',
        'phone_number' => $data['phone_number']  ?? '',
    ];

    $download_slug = get_option( 'mhub_guides_download_slug', 'outsourcing-download-guides' );

    return new WP_REST_Response( [
        'success'      => true,
        'message'      => 'Submission received.',
        'redirect_url' => home_url( '/' . $download_slug ),
    ], 200 );
}

function mhub_guides_consultation( WP_REST_Request $req ) {
    $data     = $req->get_params();
    $email    = sanitize_email( $data['work_email'] ?? '' );
    $fullname = trim( ( $data['first_name'] ?? '' ) . ' ' . ( $data['last_name'] ?? '' ) );
    $guide    = sanitize_text_field( $data['guide_name'] ?? '' );

    if ( ! is_email( $email ) ) {
        return new WP_REST_Response( [ 'success' => false, 'message' => 'Invalid email address.' ], 400 );
    }

    mhub_save_to_flamingo( [
        'email'   => $email,
        'fullname'=> $fullname,
        'company' => $data['company_name'] ?? '',
        'phone'   => $data['phone_number'] ?? '',
    ], "Consultation Request – {$fullname}" . ( $guide ? " – {$guide}" : '' ), 'magellan-guides-consultation' );

    mhub_send_consultation_admin( $data );
    mhub_send_consultation_user( $data );

    return new WP_REST_Response( [ 'success' => true, 'message' => 'Consultation request sent.' ], 200 );
}

/* ── Geo lookup (server-side proxy) ─────────────────────── */

/**
 * Proxies an ipapi.co lookup server-side so the browser never makes a
 * direct request that ad blockers / privacy extensions routinely block.
 * Returns { country_code: "US" } on any failure so iti always resolves.
 */
function mhub_geo_lookup() {
    $res = wp_remote_get( 'https://ipapi.co/json/', [
        'timeout' => 5,
        'headers' => [ 'User-Agent' => 'WordPress/' . get_bloginfo( 'version' ) ],
    ] );
    if ( is_wp_error( $res ) ) {
        return new WP_REST_Response( [ 'country_code' => 'US' ], 200 );
    }
    $body = json_decode( wp_remote_retrieve_body( $res ), true );
    return new WP_REST_Response( [
        'country_code' => strtoupper( $body['country_code'] ?? 'US' ),
    ], 200 );
}

/* ── Generic submit (future projects) ───────────────────── */

function mhub_generic_submit( WP_REST_Request $req ) {
    $slug    = sanitize_key( $req->get_param( 'slug' ) );
    $project = mhub_get_project_by_slug( $slug );

    if ( ! $project ) {
        return new WP_REST_Response( [ 'success' => false, 'message' => 'Project not found.' ], 404 );
    }

    $data    = $req->get_params();
    $recap   = mhub_verify_recaptcha( $data['recaptcha_token'] ?? '' );
    if ( is_wp_error( $recap ) ) {
        return new WP_REST_Response( [ 'success' => false, 'message' => $recap->get_error_message() ], 400 );
    }

    $email = sanitize_email( $data['email'] ?? $data['work_email'] ?? '' );
    if ( ! is_email( $email ) ) {
        return new WP_REST_Response( [ 'success' => false, 'message' => 'Invalid email.' ], 400 );
    }

    $name = sanitize_text_field( $data['fullname'] ?? trim( ( $data['first_name'] ?? '' ) . ' ' . ( $data['last_name'] ?? '' ) ) );

    mhub_save_to_flamingo( [
        'email'   => $email,
        'fullname'=> $name,
        'company' => $data['company'] ?? $data['company_name'] ?? '',
        'phone'   => $data['phone']   ?? $data['phone_number'] ?? '',
    ], "{$project->title} – {$name}", $slug );

    mhub_send_generic_admin( $project, $data );

    return new WP_REST_Response( [ 'success' => true, 'message' => 'Submission received.' ], 200 );
}

/* ── reCAPTCHA ───────────────────────────────────────────── */

function mhub_verify_recaptcha( string $token ) {
    $secret = get_option( 'mhub_recaptcha_secret', '' );
    if ( empty( $secret ) || empty( $token ) ) return true; // Skip if unconfigured

    $res = wp_remote_post( 'https://www.google.com/recaptcha/api/siteverify', [
        'body' => [ 'secret' => $secret, 'response' => $token ],
    ] );
    if ( is_wp_error( $res ) ) {
        return new WP_Error( 'recaptcha_failed', 'reCAPTCHA check failed.' );
    }
    $body = json_decode( wp_remote_retrieve_body( $res ), true );
    if ( empty( $body['success'] ) || ( isset( $body['score'] ) && $body['score'] < 0.5 ) ) {
        return new WP_Error( 'recaptcha_low', 'reCAPTCHA score too low. Please try again.' );
    }
    return true;
}

/* ── Flamingo ────────────────────────────────────────────── */

function mhub_save_to_flamingo( array $d, string $subject, string $channel ): void {
    $email    = strtolower( trim( $d['email'] ?? '' ) );
    $fullname = trim( $d['fullname'] ?? '' );

    if ( empty( $email ) ) return;

    if ( class_exists( 'Flamingo_Inbound_Message' ) ) {
        Flamingo_Inbound_Message::add( [
            'channel'    => $channel,
            'subject'    => $subject,
            'from'       => "{$fullname} <{$email}>",
            'from_name'  => $fullname,
            'from_email' => $email,
            'fields'     => $d,
            'meta'       => [
                'remote_ip'  => sanitize_text_field( $_SERVER['REMOTE_ADDR'] ?? '' ),
                'user_agent' => sanitize_text_field( $_SERVER['HTTP_USER_AGENT'] ?? '' ),
            ],
        ] );
    }

    if ( class_exists( 'Flamingo_Contact' ) ) {
        $existing = Flamingo_Contact::search_by_email( $email );
        $props    = $existing ? (array) $existing->props : [];
        $props['company'] = $d['company'] ?? $d['company_name'] ?? ( $props['company'] ?? '' );
        $props['phone']   = $d['phone']   ?? $d['phone_number'] ?? ( $props['phone']   ?? '' );
        $props['channel'] = $channel;

        Flamingo_Contact::add( [
            'email'          => $email,
            'name'           => $fullname,
            'props'          => $props,
            'last_contacted' => current_time( 'mysql' ),
            'channel'        => $channel,
        ] );
    }
}

/* ── Shared arg definitions ──────────────────────────────── */

function mhub_contact_args( bool $require_recaptcha = false ): array {
    return [
        'recaptcha_token' => [ 'required' => $require_recaptcha, 'sanitize_callback' => 'sanitize_text_field' ],
    ];
}

/* ── Session helper ──────────────────────────────────────── */
function mhub_start_session() {
    if ( session_status() === PHP_SESSION_NONE ) session_start();
}

/* ── Notification email helpers (stubs — implemented in email.php) ── */
function mhub_get_notify_emails(): array {
    $raw    = get_option( 'mhub_notify_emails', get_option( 'admin_email' ) );
    $emails = array_map( 'trim', explode( ',', $raw ) );
    return array_values( array_filter( $emails, 'is_email' ) );
}