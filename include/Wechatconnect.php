<?php
require_once __DIR__ . '/WechatLogin.php';

function Gologin_goauth_endpoint() {
    $url = defined('GOLOGIN_GOAUTH_URL') ? GOLOGIN_GOAUTH_URL : '';
    $parts = is_string($url) ? wp_parse_url($url) : false;
    if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) ||
        isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
        return '';
    }
    return rtrim($url, '/');
}

function Gologin_goauth_enabled() {
    return get_option('Go_login_options_wechat_switch') === 'on' && is_ssl() &&
        wp_parse_url(get_option('home'), PHP_URL_SCHEME) === 'https' && Gologin_goauth_endpoint() !== '';
}

function Gologin_goauth_user_allowed($user_id) {
    if (!$user_id) {
        return true;
    }
    $user = get_userdata($user_id);
    return $user && !in_array('administrator', (array) $user->roles, true) &&
        !user_can($user, 'manage_options') && !user_can($user, 'edit_users') && !user_can($user, 'promote_users') &&
        (!is_multisite() || !is_super_admin($user_id));
}

function Gologin_goauth_meta_key() {
    return '_gologin_wechat_v2_' . get_current_blog_id();
}

function Gologin_goauth_begin() {
    $user_id = get_current_user_id();
    $wp_session = wp_get_session_token();
    if (!Gologin_goauth_enabled() || !Gologin_goauth_user_allowed($user_id) || ($user_id && $wp_session === '')) {
        wp_die('当前不可使用微信登录或绑定。', '', array('response' => 403));
    }
    if ($user_id) {
        check_admin_referer('gologin_goauth_bind');
    }
    if (session_status() !== PHP_SESSION_ACTIVE || !session_regenerate_id(true)) {
        wp_die('无法建立登录会话，请重试。', '', array('response' => 503));
    }

    $token = bin2hex(random_bytes(32));
    $_SESSION['gologin_goauth_v2'] = array(
        'token' => $token,
        'user' => $user_id,
        'wp_session' => $wp_session,
        'broker' => Gologin_goauth_endpoint(),
        'expires' => time() + 600,
    );
    nocache_headers();
    send_frame_options_header();
    header('Referrer-Policy: no-referrer');
    wx_login($token);
}

function Gologin_goauth_browser_flow() {
    $flow = $_SESSION['gologin_goauth_v2'] ?? null;
    $token = $_POST['flow'] ?? null;
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !Gologin_goauth_enabled() ||
        !is_array($flow) || !is_string($token) || !hash_equals($flow['token'], $token) ||
        $flow['expires'] <= time() || $flow['user'] !== get_current_user_id() ||
        $flow['wp_session'] !== wp_get_session_token() || $flow['broker'] !== Gologin_goauth_endpoint() ||
        !Gologin_goauth_user_allowed($flow['user'])) {
        return null;
    }
    return $flow;
}

function Gologin_goauth_request($broker, $path, $body) {
    $response = wp_safe_remote_post($broker . '/v2/' . $path, array(
        'body' => $body,
        'timeout' => 15,
        'redirection' => 0,
        'sslverify' => true,
        'limit_response_size' => 1500000,
    ));
    if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
        return array();
    }
    $result = json_decode(wp_remote_retrieve_body($response), true);
    return is_array($result) ? $result : array();
}

function Gologin_goauth_is_token($value, $length) {
    return is_string($value) && strlen($value) === $length && preg_match('/\A[0-9a-f]+\z/', $value);
}

function Gologin_goauth_qr_gen() {
    $flow = Gologin_goauth_browser_flow();
    if (!$flow) {
        wp_send_json_error(null, 403);
    }
    unset($_SESSION['gologin_goauth_v2']['scene'], $_SESSION['gologin_goauth_v2']['poll']);

    $result = Gologin_goauth_request($flow['broker'], 'qrcode', array('site' => wp_parse_url(home_url('/'), PHP_URL_HOST)));
    $image = $result['qrcode'] ?? null;
    if (($result['code'] ?? null) !== 200 || !is_string($image) ||
        !preg_match('/\Adata:image\/(?:png|jpeg);base64,[A-Za-z0-9+\/]+={0,2}\z/', $image) ||
        !Gologin_goauth_is_token($result['scene'] ?? null, 32) || !Gologin_goauth_is_token($result['poll'] ?? null, 64)) {
        wp_send_json_error(null, 502);
    }

    $_SESSION['gologin_goauth_v2']['scene'] = $result['scene'];
    $_SESSION['gologin_goauth_v2']['poll'] = $result['poll'];
    wp_send_json_success(array('qrcode' => $image));
}
add_action('wp_ajax_Gologin_goauth_qr_gen', 'Gologin_goauth_qr_gen');
add_action('wp_ajax_nopriv_Gologin_goauth_qr_gen', 'Gologin_goauth_qr_gen');

function Gologin_goauth_check() {
    $flow = Gologin_goauth_browser_flow();
    if (!$flow || !isset($flow['scene'], $flow['poll'])) {
        wp_send_json_error(null, 403);
    }
    $result = Gologin_goauth_request($flow['broker'], 'result', array('scene' => $flow['scene'], 'poll' => $flow['poll']));
    $status = $result['code'] ?? null;
    if ($status !== 200 && $status !== 202) {
        wp_send_json_error(null, $status === 410 ? 410 : 502);
    }
    wp_send_json_success(array('ready' => $status === 200));
}
add_action('wp_ajax_Gologin_goauth_check', 'Gologin_goauth_check');
add_action('wp_ajax_nopriv_Gologin_goauth_check', 'Gologin_goauth_check');

function Gologin_goauth_finish() {
    $flow = Gologin_goauth_browser_flow();
    if (!$flow || !isset($flow['scene'], $flow['poll'])) {
        wp_die('登录会话无效，请重新扫码。', '', array('response' => 403));
    }
    unset($_SESSION['gologin_goauth_v2']);

    $result = Gologin_goauth_request($flow['broker'], 'result', array(
        'scene' => $flow['scene'],
        'poll' => $flow['poll'],
        'claim' => '1',
    ));
    $openid = $result['openid'] ?? null;
    $app_id = $result['app_id'] ?? null;
    if (($result['code'] ?? null) !== 200 || !is_string($openid) || !preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $openid) ||
        !is_string($app_id) || !preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $app_id)) {
        wp_die('微信授权无效或已过期，请重新扫码。', '', array('response' => 403));
    }

    global $wpdb;
    $meta_key = Gologin_goauth_meta_key();
    $identity = hash('sha256', $flow['broker'] . "\n" . $app_id . "\n" . $openid);
    $accounts = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s LIMIT 2",
        $meta_key, $identity
    ));
    if ($wpdb->last_error || count($accounts) > 1) {
        wp_die('无法确认微信绑定，请联系站点管理员。', '', array('response' => 409));
    }
    $matched_user = (int) ($accounts[0] ?? 0);

    if ($flow['user']) {
        if ($matched_user !== $flow['user'] && ($matched_user ||
            !add_user_meta($flow['user'], $meta_key, $identity, true))) {
            wp_die('该微信或此账号已有绑定，请先确认或解绑。', '', array('response' => 409));
        }
        wp_safe_redirect(get_edit_user_link($flow['user']));
        exit;
    }

    if (!$matched_user || !Gologin_goauth_user_allowed($matched_user)) {
        wp_die('该微信不可用于登录。普通用户请先使用原有方式登录，并在个人资料中重新绑定。', '', array('response' => 403));
    }
    $user = wp_set_current_user($matched_user);
    wp_set_auth_cookie($user->ID, false, true);
    do_action('wp_login', $user->user_login, $user);
    wp_safe_redirect(home_url('/'));
    exit;
}
add_action('admin_post_Gologin_goauth_finish', 'Gologin_goauth_finish');
add_action('admin_post_nopriv_Gologin_goauth_finish', 'Gologin_goauth_finish');

function Gologin_goauth_unbind() {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        wp_die('请通过个人资料页解绑。', '', array('response' => 405));
    }
    check_admin_referer('gologin_goauth_unbind');
    unset($_SESSION['gologin_goauth_v2']);
    delete_user_meta(get_current_user_id(), Gologin_goauth_meta_key());
    wp_safe_redirect(get_edit_user_link());
    exit;
}
add_action('admin_post_Gologin_goauth_unbind', 'Gologin_goauth_unbind');

function Gologin_goauth_unbind_form() {
    if (!get_user_meta(get_current_user_id(), Gologin_goauth_meta_key(), true)) {
        return;
    }
    echo '<form id="gologin-goauth-unbind" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="Gologin_goauth_unbind">';
    wp_nonce_field('gologin_goauth_unbind', '_wpnonce', false);
    echo '</form>';
}
add_action('admin_footer-profile.php', 'Gologin_goauth_unbind_form');
