<?php
/**
 * Plugin Name:       Nikita Labs Radio Player
 * Plugin URI:        https://nikita-labs.com/studio.html
 * Description:       Lightweight Hi-Fi radio player (Shadow DOM Web Component) with floating Popup button, real-time Waveform visualizer, and Icecast/Shoutcast/AzuraCast/RadioMast Now Playing support.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Nikita Labs
 * Author URI:        https://nikita-labs.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nikita-labs-radio-player
 */

defined( 'ABSPATH' ) || exit;

define( 'NLRP_LITE_VERSION', '1.0.0' );
define( 'NLRP_LITE_OPTION',  'nlrp_lite_opts' );

function nlrp_lite_defaults() {
    return array(
        'station'       => get_bloginfo( 'name' ) ?: 'MY RADIO',
        'slogan'        => get_bloginfo( 'description' ) ?: 'Live Hi-Fi Radio 24/7',
        'logo_url'      => '',
        'accent'        => '#ffaa00',
        'initial_vol'   => 85,
        'max_width'     => '700px',
        'stream_label'  => 'AAC+ 192',
        'stream_scale'  => '192',
        'stream_url'    => '',
        'meta_provider' => 'none',
        'meta_url'      => '',
        'meta_mount'    => '',
        'fab_enabled'   => 1,
        'fab_label'     => 'Listen Live',
        'fab_position'  => 'bottom-right',
        'popup_width'   => 540,
        'popup_height'  => 440,
        'show_credit'   => 0,
    );
}

function nlrp_lite_get_opts() {
    $saved = get_option( NLRP_LITE_OPTION, array() );
    return wp_parse_args( is_array( $saved ) ? $saved : array(), nlrp_lite_defaults() );
}

function nlrp_lite_sanitize_opts( $in ) {
    $d   = nlrp_lite_defaults();
    $out = array();
    $out['station']      = sanitize_text_field( $in['station'] ?? $d['station'] );
    $out['slogan']       = sanitize_text_field( $in['slogan'] ?? '' );
    $out['logo_url']     = esc_url_raw( $in['logo_url'] ?? '' );
    $out['accent']       = sanitize_hex_color( $in['accent'] ?? '#ffaa00' ) ?: '#ffaa00';
    $out['initial_vol']  = max( 0, min( 100, intval( $in['initial_vol'] ?? 85 ) ) );
    $w = preg_replace( '/[^0-9a-zA-Z.%]/', '', (string) ( $in['max_width'] ?? '700px' ) );
    $out['max_width']    = $w ?: '700px';
    $out['stream_label'] = sanitize_text_field( $in['stream_label'] ?? 'LIVE' );
    $out['stream_scale'] = sanitize_text_field( $in['stream_scale'] ?? '192' );
    $out['stream_url']   = esc_url_raw( $in['stream_url'] ?? '' );

    $providers = array( 'none', 'icecast', 'shoutcast', 'azuracast', 'radiomast', 'json' );
    $prov = sanitize_key( $in['meta_provider'] ?? 'none' );
    $out['meta_provider'] = in_array( $prov, $providers, true ) ? $prov : 'none';
    $out['meta_url']      = esc_url_raw( $in['meta_url'] ?? '' );
    $out['meta_mount']    = sanitize_text_field( $in['meta_mount'] ?? '' );

    $out['fab_enabled']  = ! empty( $in['fab_enabled'] ) ? 1 : 0;
    $out['fab_label']    = sanitize_text_field( $in['fab_label'] ?? 'Listen Live' );
    $pos = sanitize_key( $in['fab_position'] ?? 'bottom-right' );
    $out['fab_position'] = in_array( $pos, array( 'bottom-right', 'bottom-left' ), true ) ? $pos : 'bottom-right';
    $out['popup_width']  = max( 360, min( 1200, intval( $in['popup_width'] ?? 540 ) ) );
    $out['popup_height'] = max( 320, min( 900, intval( $in['popup_height'] ?? 440 ) ) );
    $out['show_credit']  = ! empty( $in['show_credit'] ) ? 1 : 0;

    return $out;
}

function nlrp_lite_build_config( $o, $is_popup = false ) {
    $use_proxy = ( $o['meta_provider'] !== 'none' && $o['meta_provider'] !== 'radiomast' && ! empty( $o['meta_url'] ) );
    $streams   = array();
    if ( ! empty( $o['stream_url'] ) ) {
        $streams[] = array(
            'label' => $o['stream_label'] ?: 'LIVE',
            'scale' => $o['stream_scale'] ?: 'LIVE',
            'url'   => $o['stream_url'],
        );
    } else {
        $streams[] = array( 'label' => 'LIVE', 'scale' => '192', 'url' => '' );
    }

    return array(
        'station'       => $o['station'],
        'slogan'        => $o['slogan'],
        'logoUrl'       => $o['logo_url'],
        'accent'        => $o['accent'],
        'initialVolume' => (int) $o['initial_vol'],
        'maxWidth'      => $is_popup ? '100%' : $o['max_width'],
        'showCredit'    => ! empty( $o['show_credit'] ),
        'streams'       => $streams,
        'metadata'      => array(
            'provider'  => $o['meta_provider'],
            'url'       => $o['meta_url'],
            'mount'     => $o['meta_mount'],
            'pollSec'   => 15,
            'corsProxy' => $use_proxy ? admin_url( 'admin-ajax.php?action=nlrp_lite_meta' ) : '',
        ),
    );
}

// ── 1. Anti-CORS Metadata Proxy (same-origin, 8s cache, SSRF-protected) ─────
/**
 * Recursively sanitize external metadata payloads before caching or returning.
 *
 * @param mixed $value Raw decoded value from external station API.
 * @param int   $depth Current recursion depth.
 * @return mixed Sanitized value.
 */
function nlrp_lite_sanitize_meta_value( $value, $depth = 0 ) {
    if ( $depth > 8 ) {
        return null;
    }
    if ( is_array( $value ) ) {
        $clean = array();
        foreach ( $value as $k => $v ) {
            $clean_key = is_int( $k ) ? $k : sanitize_text_field( (string) $k );
            $clean[ $clean_key ] = nlrp_lite_sanitize_meta_value( $v, $depth + 1 );
        }
        return $clean;
    }
    if ( is_string( $value ) ) {
        $trimmed = trim( $value );
        if ( preg_match( '#^https?://#i', $trimmed ) ) {
            return esc_url_raw( $trimmed );
        }
        return sanitize_text_field( $trimmed );
    }
    if ( is_int( $value ) || is_float( $value ) || is_bool( $value ) || is_null( $value ) ) {
        return $value;
    }
    return sanitize_text_field( (string) $value );
}

function nlrp_lite_ajax_meta() {
    $o   = nlrp_lite_get_opts();
    $url = trim( (string) $o['meta_url'] );
    if ( empty( $url ) || ! preg_match( '#^https?://#i', $url ) ) {
        wp_send_json_error( array( 'error' => 'missing_url' ), 400 );
    }

    if ( $o['meta_provider'] === 'icecast' && ! preg_match( '/\.(xsl|json|php)(\?|$)/i', $url ) ) {
        $parts = wp_parse_url( $url );
        if ( ! empty( $parts['scheme'] ) && ! empty( $parts['host'] ) ) {
            $port = ! empty( $parts['port'] ) ? ':' . intval( $parts['port'] ) : '';
            $url  = $parts['scheme'] . '://' . $parts['host'] . $port . '/status-json.xsl';
        }
    }

    $host = wp_parse_url( $url, PHP_URL_HOST );
    if ( ! $host || in_array( strtolower( $host ), array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
        wp_send_json_error( array( 'error' => 'forbidden_host' ), 403 );
    }
    $ip = gethostbyname( $host );
    if ( $ip && filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) === false ) {
        wp_send_json_error( array( 'error' => 'forbidden_ip' ), 403 );
    }

    $cache_key = 'nlrp_lite_m_' . md5( $url );
    $cached    = get_transient( $cache_key );
    if ( is_array( $cached ) ) {
        header( 'Cache-Control: no-store' );
        wp_send_json( $cached );
    }

    // Disallow HTTP redirects to prevent SSRF to internal services via 3xx responses.
    $res = wp_safe_remote_get( $url, array(
        'timeout'            => 6,
        'redirection'        => 0,
        'reject_unsafe_urls' => true,
        'user-agent'         => 'NikitaLabsRadioPlayer/' . NLRP_LITE_VERSION,
    ) );
    if ( is_wp_error( $res ) ) {
        wp_send_json_error( array( 'error' => 'fetch_failed' ), 502 );
    }

    $status_code = (int) wp_remote_retrieve_response_code( $res );
    if ( $status_code < 200 || $status_code >= 300 ) {
        wp_send_json_error( array( 'error' => 'bad_status' ), 502 );
    }

    $body = (string) wp_remote_retrieve_body( $res );
    if ( strlen( $body ) > 262144 ) {
        wp_send_json_error( array( 'error' => 'payload_too_large' ), 502 );
    }

    $decoded = json_decode( $body, true );
    if ( json_last_error() === JSON_ERROR_NONE && is_array( $decoded ) ) {
        $clean = nlrp_lite_sanitize_meta_value( $decoded );
    } else {
        $clean = array(
            'songtitle' => sanitize_text_field( wp_strip_all_tags( $body ) ),
        );
    }

    set_transient( $cache_key, $clean, 8 );
    header( 'Cache-Control: no-store' );
    wp_send_json( $clean );
}
add_action( 'wp_ajax_nlrp_lite_meta', 'nlrp_lite_ajax_meta' );
add_action( 'wp_ajax_nopriv_nlrp_lite_meta', 'nlrp_lite_ajax_meta' );

// ── 2. Enqueue Local Script & Floating Button Style ─────────────────────────
function nlrp_lite_register_assets() {
    wp_register_script(
        'nlrp-lite-player',
        plugins_url( 'assets/player-lite.js', __FILE__ ),
        array(),
        NLRP_LITE_VERSION,
        true
    );

    wp_register_script(
        'nlrp-lite-popup-trigger',
        false,
        array(),
        NLRP_LITE_VERSION,
        true
    );
    wp_add_inline_script(
        'nlrp-lite-popup-trigger',
        "document.addEventListener('click',function(e){var b=e.target&&e.target.closest?e.target.closest('[data-nlrp-popup-url]'):null;if(!b)return;var u=b.getAttribute('data-nlrp-popup-url');if(!u)return;var w=parseInt(b.getAttribute('data-nlrp-popup-w')||'540',10)||540;var h=parseInt(b.getAttribute('data-nlrp-popup-h')||'440',10)||440;window.open(u,'nikitalabsPopup','width='+w+',height='+h+',resizable=yes,scrollbars=yes');});"
    );

    $o = nlrp_lite_get_opts();
    if ( ! empty( $o['fab_enabled'] ) ) {
        wp_enqueue_script( 'nlrp-lite-popup-trigger' );
        $is_left = ( $o['fab_position'] === 'bottom-left' );
        $pos_css = $is_left ? 'left:20px !important;right:auto !important;' : 'right:20px !important;left:auto !important;';
        $accent  = sanitize_hex_color( $o['accent'] ) ?: '#ffaa00';
        $css     = ".nlrp-lite-fab{position:fixed !important;bottom:20px !important;{$pos_css}z-index:99990;display:inline-flex;align-items:center;gap:10px;padding:12px 18px;border-radius:999px;background:#14191d;color:#f4f6f8;border:2px solid {$accent};font-family:system-ui,-apple-system,sans-serif;font-size:14px;font-weight:700;cursor:pointer;box-shadow:0 10px 28px rgba(0,0,0,.42);transition:transform .15s ease;}.nlrp-lite-fab:hover{transform:translateY(-2px);}.nlrp-lite-fab .nlrp-dot{width:9px;height:9px;border-radius:50%;background:{$accent};box-shadow:0 0 8px {$accent};}";
        wp_register_style( 'nlrp-lite-fab', false, array(), NLRP_LITE_VERSION );
        wp_enqueue_style( 'nlrp-lite-fab' );
        wp_add_inline_style( 'nlrp-lite-fab', $css );
    }
}
add_action( 'wp_enqueue_scripts', 'nlrp_lite_register_assets' );

// ── 3. Standalone Popup Route: /?nlrp_lite_popup=1 ──────────────────────────
add_action( 'template_redirect', function () {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public popup route
    if ( empty( $_GET['nlrp_lite_popup'] ) ) {
        return;
    }
    $o      = nlrp_lite_get_opts();
    $cfg    = nlrp_lite_build_config( $o, true );
    $cfgAtr = esc_attr( wp_json_encode( $cfg ) );

    wp_register_script(
        'nlrp-lite-player',
        plugins_url( 'assets/player-lite.js', __FILE__ ),
        array(),
        NLRP_LITE_VERSION,
        true
    );
    wp_enqueue_script( 'nlrp-lite-player' );

    status_header( 200 );
    header( 'Content-Type: text/html; charset=utf-8' );
    ?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?php echo esc_html( $o['station'] ); ?> — Live</title>
<style>
  html,body{margin:0;min-height:100vh;background:#0e1216;display:flex;align-items:center;justify-content:center;padding:6px;box-sizing:border-box;}
  nikitalabs-player-lite{width:100%;}
</style>
</head>
<body>
<nikitalabs-player-lite config="<?php echo $cfgAtr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Already escaped with esc_attr ?>"></nikitalabs-player-lite>
<?php wp_print_scripts( 'nlrp-lite-player' ); ?>
</body>
</html>
    <?php
    exit;
} );

// ── 4. Floating Popup Button ────────────────────────────────────────────────
add_action( 'wp_footer', function () {
    $o = nlrp_lite_get_opts();
    if ( empty( $o['fab_enabled'] ) ) {
        return;
    }
    $popup_url = add_query_arg( 'nlrp_lite_popup', '1', home_url( '/' ) );
    $label     = $o['fab_label'] ?: 'Listen Live';
    $pw        = absint( $o['popup_width'] );
    $ph        = absint( $o['popup_height'] );
    ?>
    <button type="button" class="nlrp-lite-fab" data-nlrp-popup-url="<?php echo esc_url( $popup_url ); ?>" data-nlrp-popup-w="<?php echo absint( $pw ); ?>" data-nlrp-popup-h="<?php echo absint( $ph ); ?>">
      <span class="nlrp-dot"></span><span>&#9654; <?php echo esc_html( $label ); ?></span>
    </button>
    <?php
} );

// ── 5. Shortcodes: [nikitalabs_player] and [nikitalabs_popup_button] ────────
add_shortcode( 'nikitalabs_player', function () {
    wp_enqueue_script( 'nlrp-lite-player' );
    $o      = nlrp_lite_get_opts();
    $cfgAtr = esc_attr( wp_json_encode( nlrp_lite_build_config( $o, false ) ) );
    return '<div class="nlrp-lite-embed" style="width:100%;margin:20px 0;"><nikitalabs-player-lite config="' . $cfgAtr . '"></nikitalabs-player-lite></div>';
} );

add_shortcode( 'nikitalabs_popup_button', function ( $atts ) {
    wp_enqueue_script( 'nlrp-lite-popup-trigger' );
    $o    = nlrp_lite_get_opts();
    $atts = shortcode_atts( array( 'label' => $o['fab_label'] ), $atts, 'nikitalabs_popup_button' );
    $url  = esc_url( add_query_arg( 'nlrp_lite_popup', '1', home_url( '/' ) ) );
    $acc  = esc_attr( sanitize_hex_color( $o['accent'] ) ?: '#ffaa00' );
    $lbl  = esc_html( $atts['label'] );
    $pw   = absint( $o['popup_width'] );
    $ph   = absint( $o['popup_height'] );
    return '<button type="button" data-nlrp-popup-url="' . $url . '" data-nlrp-popup-w="' . $pw . '" data-nlrp-popup-h="' . $ph . '" style="display:inline-flex;align-items:center;gap:8px;padding:10px 18px;border-radius:999px;background:#14191d;color:#fff;border:2px solid ' . $acc . ';font-weight:700;cursor:pointer;">&#9654; ' . $lbl . '</button>';
} );

// ── 6. Admin Settings Page ──────────────────────────────────────────────────
add_action( 'admin_menu', function () {
    add_menu_page(
        'Nikita Labs Radio Player',
        'Nikita Labs Player',
        'manage_options',
        'nikita-labs-radio-player',
        'nlrp_lite_render_admin',
        'dashicons-controls-volumeon',
        81
    );
} );

add_action( 'admin_init', function () {
    register_setting( 'nlrp_lite_group', NLRP_LITE_OPTION, array(
        'type'              => 'array',
        'sanitize_callback' => 'nlrp_lite_sanitize_opts',
    ) );
} );

function nlrp_lite_render_admin() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $o         = nlrp_lite_get_opts();
    $popup_url = add_query_arg( 'nlrp_lite_popup', '1', home_url( '/' ) );
    ?>
    <div class="wrap" style="max-width:960px">
      <h1>Nikita Labs Radio Player <span style="font-size:12px;background:#2271b1;color:#fff;padding:2px 8px;border-radius:99px;vertical-align:middle">Lite v<?php echo esc_html( NLRP_LITE_VERSION ); ?></span></h1>
      <p>Configure your Hi-Fi radio player below. Use the floating Popup button, <code>[nikitalabs_player]</code> (inline embed) or <code>[nikitalabs_popup_button]</code>.</p>

      <div style="background:#14191d;color:#eceef0;border-left:4px solid #cb8257;border-radius:8px;padding:14px 18px;margin:16px 0 20px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;">
        <div>
          <strong style="color:#fff;font-size:14px;">Need Multi-Stream (FLAC HD / HLS), 4 Visualizers, 3 Chassis &amp; 100% White-Label?</strong><br>
          <span style="color:#9ba6ae;font-size:12.5px;">Nikita Labs Player Pro unlocks up to 4 streams, anti-compilation album covers + year, PWA export &amp; visual Studio (99&nbsp;&euro;/yr).</span>
        </div>
        <a href="https://nikita-labs.com/" target="_blank" rel="noopener noreferrer" class="button button-primary" style="background:#cb8257;border-color:#cb8257;color:#14191d;font-weight:700;">Discover Pro &rarr;</a>
      </div>

      <form method="post" action="options.php">
        <?php settings_fields( 'nlrp_lite_group' ); ?>
        <table class="form-table" role="presentation">
          <tr>
            <th scope="row"><label for="nlrp_station">Station Name</label></th>
            <td><input id="nlrp_station" name="<?php echo esc_attr( NLRP_LITE_OPTION ); ?>[station]" type="text" class="regular-text" value="<?php echo esc_attr( $o['station'] ); ?>"></td>
          </tr>
          <tr>
            <th scope="row"><label for="nlrp_slogan">Slogan</label></th>
            <td><input id="nlrp_slogan" name="<?php echo esc_attr( NLRP_LITE_OPTION ); ?>[slogan]" type="text" class="regular-text" value="<?php echo esc_attr( $o['slogan'] ); ?>"></td>
          </tr>
          <tr>
            <th scope="row"><label for="nlrp_logo">Logo URL (SVG / PNG)</label></th>
            <td><input id="nlrp_logo" name="<?php echo esc_attr( NLRP_LITE_OPTION ); ?>[logo_url]" type="url" class="regular-text" value="<?php echo esc_attr( $o['logo_url'] ); ?>" placeholder="https://yourstation.com/logo.svg"></td>
          </tr>
          <tr>
            <th scope="row"><label for="nlrp_accent">Accent Color</label></th>
            <td><input id="nlrp_accent" name="<?php echo esc_attr( NLRP_LITE_OPTION ); ?>[accent]" type="color" value="<?php echo esc_attr( $o['accent'] ); ?>"></td>
          </tr>
          <tr>
            <th scope="row"><label for="nlrp_vol">Initial Volume &amp; Max Width</label></th>
            <td>
              <input id="nlrp_vol" name="<?php echo esc_attr( NLRP_LITE_OPTION ); ?>[initial_vol]" type="number" min="0" max="100" value="<?php echo esc_attr( $o['initial_vol'] ); ?>" style="width:70px"> %
              &nbsp;&nbsp;Max width: <input name="<?php echo esc_attr( NLRP_LITE_OPTION ); ?>[max_width]" type="text" value="<?php echo esc_attr( $o['max_width'] ); ?>" style="width:90px">
            </td>
          </tr>
          <tr>
            <th scope="row">Audio Stream</th>
            <td>
              <input name="<?php echo esc_attr( NLRP_LITE_OPTION ); ?>[stream_label]" type="text" value="<?php echo esc_attr( $o['stream_label'] ); ?>" placeholder="AAC+ 192" style="width:120px">
              <input name="<?php echo esc_attr( NLRP_LITE_OPTION ); ?>[stream_scale]" type="text" value="<?php echo esc_attr( $o['stream_scale'] ); ?>" placeholder="192" style="width:70px">
              <input name="<?php echo esc_attr( NLRP_LITE_OPTION ); ?>[stream_url]" type="url" value="<?php echo esc_attr( $o['stream_url'] ); ?>" placeholder="https://stream.yourstation.com/live" class="regular-text">
              <p class="description">Supports MP3, AAC+, OGG, Opus direct streams (HTTPS recommended).</p>
            </td>
          </tr>
          <tr>
            <th scope="row"><label for="nlrp_prov">Now Playing Metadata</label></th>
            <td>
              <select id="nlrp_prov" name="<?php echo esc_attr( NLRP_LITE_OPTION ); ?>[meta_provider]">
                <option value="none" <?php selected( $o['meta_provider'], 'none' ); ?>>None (Station + Slogan)</option>
                <option value="icecast" <?php selected( $o['meta_provider'], 'icecast' ); ?>>Icecast 2 / RadioBOSS (/status-json.xsl)</option>
                <option value="shoutcast" <?php selected( $o['meta_provider'], 'shoutcast' ); ?>>Shoutcast v2 (/stats?sid=1&amp;json=1)</option>
                <option value="azuracast" <?php selected( $o['meta_provider'], 'azuracast' ); ?>>AzuraCast (/api/nowplaying/...)</option>
                <option value="radiomast" <?php selected( $o['meta_provider'], 'radiomast' ); ?>>RadioMast (Real-time SSE)</option>
                <option value="json" <?php selected( $o['meta_provider'], 'json' ); ?>>Custom JSON API</option>
              </select>
              <p style="margin-top:8px">
                <input name="<?php echo esc_attr( NLRP_LITE_OPTION ); ?>[meta_url]" type="url" class="regular-text" value="<?php echo esc_attr( $o['meta_url'] ); ?>" placeholder="https://stream.yourstation.com/status-json.xsl">
                <input name="<?php echo esc_attr( NLRP_LITE_OPTION ); ?>[meta_mount]" type="text" value="<?php echo esc_attr( $o['meta_mount'] ); ?>" placeholder="/live (optional)" style="width:150px">
              </p>
              <p class="description">Includes built-in same-origin anti-CORS proxy and automatic RadioBOSS <code>/stream</code> &rarr; <code>/autodj</code> fallback.</p>
            </td>
          </tr>
          <tr>
            <th scope="row">Floating Popup Button</th>
            <td>
              <label><input type="checkbox" name="<?php echo esc_attr( NLRP_LITE_OPTION ); ?>[fab_enabled]" value="1" <?php checked( $o['fab_enabled'], 1 ); ?>> Show floating button across the site</label><br><br>
              Label: <input name="<?php echo esc_attr( NLRP_LITE_OPTION ); ?>[fab_label]" type="text" value="<?php echo esc_attr( $o['fab_label'] ); ?>" style="width:180px">
              Position:
              <select name="<?php echo esc_attr( NLRP_LITE_OPTION ); ?>[fab_position]">
                <option value="bottom-right" <?php selected( $o['fab_position'], 'bottom-right' ); ?>>Bottom Right</option>
                <option value="bottom-left" <?php selected( $o['fab_position'], 'bottom-left' ); ?>>Bottom Left</option>
              </select><br><br>
              Popup size: <input name="<?php echo esc_attr( NLRP_LITE_OPTION ); ?>[popup_width]" type="number" min="360" max="1200" value="<?php echo esc_attr( $o['popup_width'] ); ?>" style="width:75px"> &times;
              <input name="<?php echo esc_attr( NLRP_LITE_OPTION ); ?>[popup_height]" type="number" min="320" max="900" value="<?php echo esc_attr( $o['popup_height'] ); ?>" style="width:75px"> px
              &nbsp;&nbsp;<a class="button" href="<?php echo esc_url( $popup_url ); ?>" target="_blank" rel="noopener noreferrer">Test Popup &rarr;</a>
            </td>
          </tr>
          <tr>
            <th scope="row">Credit Link (Optional)</th>
            <td>
              <label><input type="checkbox" name="<?php echo esc_attr( NLRP_LITE_OPTION ); ?>[show_credit]" value="1" <?php checked( $o['show_credit'], 1 ); ?>> Display optional "Powered by Nikita Labs" link below the player (disabled by default)</label>
            </td>
          </tr>
        </table>
        <?php submit_button( 'Save Settings' ); ?>
      </form>
    </div>
    <?php
}
