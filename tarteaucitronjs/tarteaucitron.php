<?php
/*
Plugin Name: tarteaucitron.io – Cookie Banner & GDPR Consent Management
Plugin URI: https://tarteaucitron.io/
Description: Add a customizable cookie banner and manage GDPR consent with tarteaucitron.io CMP. Automatic service detection and Google Consent Mode v2 support.
Version: 1.39.0
Text Domain: tarteaucitronjs
Domain Path: /languages/
Author: Amauri
Author URI: https://amauri.io/en/
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/

defined( 'ABSPATH' ) or die( 'No script kiddies please!' );

define( 'TARTEAUCITRON_FILE'            	, __FILE__ );
define( 'TARTEAUCITRON_PATH'       		, realpath( plugin_dir_path( TARTEAUCITRON_FILE ) ) . '/' );


add_action( 'init', 'tarteaucitron_load_textdomain' );
function tarteaucitron_load_textdomain() {
    load_plugin_textdomain( 'tarteaucitronjs', false, TARTEAUCITRON_PATH . '/languages' ); 
}

function tac_get_domain() {
    $mode = get_option('tarteaucitronDomainMode', 'legacy');

    $home = wp_parse_url(home_url(), PHP_URL_HOST);
    $server = $_SERVER['SERVER_NAME'] ?? '';

    if ($mode === 'home') {
        return $home ?: $server;
    }

    return $server ?: $home;
}

function tac_domain_migration() {
    if (!current_user_can('manage_options')) {
        return;
    }

    if (get_option('tarteaucitronDomainMode', 'legacy') === 'home') {
        return;
    }

    $home = wp_parse_url(home_url(), PHP_URL_HOST);
    $server = $_SERVER['SERVER_NAME'] ?? '';

    if (!$home || !$server || strcasecmp($home, $server) === 0) {
        return;
    }

    $url = wp_nonce_url(
            admin_url('admin-post.php?action=tac_migrate_domain'),
            'tac_migrate_domain'
    );

    echo '<p>';
    echo esc_html(sprintf(
            __('The current domain (%s) differs from the WordPress domain (%s).', 'tarteaucitron'),
            $server,
            $home
    ));
    echo '</p>';

    echo '<a class="button button-secondary" href="'.esc_url($url).'">';
    echo esc_html(sprintf(
            __('Switch to %s', 'tarteaucitron'),
            $home
    ));
    echo '</a>';
}

add_action('admin_post_tac_migrate_domain', 'tac_migrate_domain');

function tac_migrate_domain() {
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden', '', ['response' => 403]);
    }

    check_admin_referer('tac_migrate_domain');

    if (!wp_parse_url(home_url(), PHP_URL_HOST)) {
        wp_die('Invalid domain');
    }

    update_option('tarteaucitronDomainMode', 'home');

    wp_safe_redirect(wp_get_referer() ?: admin_url());
    exit;
}

/** SECURITY FIX **/
function tac_sanitize($data, $rule) {

   switch ($rule) {
      case "uuid":
         if (ctype_alnum($data) && strlen($data) == 40) {
            return $data;
         }
         break;
      case "token":
         if (ctype_alnum(str_replace('-', '', $data)) && strlen($data) == 122) {
            return $data;
         }
         break;
      case "alnum":
         if (ctype_alnum($data)) {
            return $data;
         }
         break;
      case "alpha":
         if (ctype_alpha($data)) {
            return $data;
         }
         break;
      case "numeric":
         if (is_numeric($data)) {
            return $data;
         }
         break;
      case "widget":
         if (preg_match('#^[a-zA-Z0-9_\-\/]+$#', $data)) {
            return $data;
         }
         break;
      case "video":
         if (preg_match('#^[a-zA-Z0-9_-]+$#', $data)) {
            return $data;
         }
         break;
   }
   
   return "";
}
/******************/

add_action( 'init', '_tarteaucitron_init' );
function _tarteaucitron_init()
{
    require(TARTEAUCITRON_PATH . '/Admin.php');
    require(TARTEAUCITRON_PATH . '/Sidebars.php');
}

add_action('plugins_loaded', 'tarteaucitron_load_widget');
function tarteaucitron_load_widget() {
    require(TARTEAUCITRON_PATH . '/Widgets.php');
}

function tarteaucitron_post($query, $needLogin = 1) {
    $query .= '&langWP='.substr(get_locale(), 0, 2);
    if ($needLogin == 1) {
        $query .= '&uuid='.tac_sanitize(get_option('tarteaucitronUUID'), 'uuid').'&token='.tac_sanitize(get_option('tarteaucitronToken'), 'token').'&website='.tac_get_domain();
    }

	parse_str($query, $query_array);

	$response = wp_remote_post( 'https://tarteaucitron.io/pro/wordpress/token.php', array(
		'method' => 'POST',
		'timeout' => 5,
		'redirection' => 1,
		'body' => $query_array,
		'blocking' => true,
		'sslverify' => true,
    	)
	);

	if ( !is_wp_error( $response ) ) {
		return $response['body'];
	}

	return "0";
}

//add_action('wp_enqueue_scripts', 'tarteaucitron_user_css_js', 1);
function tarteaucitron_user_css_js() {
	
	wp_register_style('tarteaucitronjs', plugins_url('tarteaucitronjs/css/user.css'));

    wp_enqueue_style('tarteaucitronjs');
}

add_action('wp_head', 'tarteaucitronForceLocale', 1);
function tarteaucitronForceLocale() {
    if (is_admin() || isset($_GET['fl_builder']) || tac_sanitize(get_option('tarteaucitronUUID'), 'uuid') == "") {return;}

    $domain = tac_get_domain();

    echo '<link rel="dns-prefetch" href="//cdntag.tarteaucitron.io">';
    echo '<link rel="preconnect" href="https://cdntag.tarteaucitron.io" crossorigin="">';
    
    echo '<!--cloudflare-no-transform-->';
    echo '<script type="text/javascript" src="https://cdntag.tarteaucitron.io/load.js?domain='.$domain.'&uuid='.tac_sanitize(get_option('tarteaucitronUUID'), 'uuid').'"></script>';
}

add_action( 'admin_bar_menu', 'tarteaucitron_toolbar', PHP_INT_MAX );
function tarteaucitron_toolbar( $wp_admin_bar ) {
	$wp_admin_bar->add_menu( array(
		'id'    => 'tarteaucitronjs',
		'title' => '<span class="ab-icon"></span> tarteaucitron.io',
		'href'  => admin_url('options-general.php?page=tarteaucitronjs'),
	) );
}

add_action( 'admin_print_styles', '_tarteaucitron_admin_bar_css', 100 );
add_action( 'wp_print_styles', '_tarteaucitron_admin_bar_css', 100 );
function _tarteaucitron_admin_bar_css() {

	if (current_user_can( 'manage_options' )) {
		wp_register_style(
			'tarteaucitronjs-admin-bar',
			plugins_url('tarteaucitronjs/css/admin-bar.min.css'),
			array(),
			'1'
		);

		wp_enqueue_style( 'tarteaucitronjs-admin-bar' );
	}
}
    
    add_filter( 'embed_oembed_html', 'tarteaucitronjs_oembed_dataparse', PHP_INT_MAX, 4 );
    function tarteaucitronjs_oembed_dataparse($cache, $url, $attr, $post_ID) {
        
        if (is_admin() || isset($_GET['fl_builder']) || get_option('tarteaucitronShowWidget', 'visible') == 'invisible' || tac_sanitize(get_option('tarteaucitronUUID'), 'uuid') == "") {return $cache;}
        
        $url = esc_url($url);
        
        $url_parse = wp_parse_url($url);

        if (in_array(str_replace('www.', '', $url_parse['host']), array("youtube.com", "youtube.fr", "youtu.be"))) {
            parse_str( parse_url( $url, PHP_URL_QUERY ), $youtube_args );

            if (isset($youtube_args['v']) && $youtube_args['v'] != "") {

                $id = tac_sanitize($youtube_args['v'], 'video');
                return "<script>document.addEventListener('DOMContentLoaded', function() {(tarteaucitron.job = tarteaucitron.job || []).push('youtube');});</script><div class=\"youtube_player\" videoID=\"".$id."\" width=\"100%\" height=\"100%\" style=\"height:50vw\" theme=\"light\" rel=\"0\" controls=\"1\" showinfo=\"1\" autoplay=\"0\"></div>";
            }
        }

        if (str_replace('www.', '', $url_parse['host']) == "vimeo.com") {
            $id = tac_sanitize(substr(parse_url($url, PHP_URL_PATH), 1), 'video');

            if ($id != "") {
                return "<script>document.addEventListener('DOMContentLoaded', function() {(tarteaucitron.job = tarteaucitron.job || []).push('vimeo');});</script><div class=\"vimeo_player\" videoID=\"".$id."\" width=\"100%\" height=\"100%\" style=\"height:50vw\"></div>";
            }
        }

        if (str_replace('www.', '', $url_parse['host']) == "dailymotion.com") {
            $array = explode("/", $url);
            $id = tac_sanitize(end($array), 'video');

            if ($id != "") {
                return "<script>document.addEventListener('DOMContentLoaded', function() {(tarteaucitron.job = tarteaucitron.job || []).push('dailymotion');});</script><div class=\"dailymotion_player\" videoID=\"".$id."\" width=\"100%\" height=\"100%\" style=\"height:50vw\" showinfo=\"1\" autoplay=\"0\"></div>";
            }
        }

        return $cache;
    }

function tarteaucitronNeedSubscription() {
    $deadline = 1735689600;
    $currentDate = time();
    return $currentDate >= $deadline;
}

add_action('wp_head', 'tarteaucitron_compat_divi', 1);

function tarteaucitron_compat_divi() {

    if (!defined('ET_BUILDER_VERSION') && !defined('ET_CORE_VERSION')) {
        return;
    }

    ?>
    <style id="tarteaucitron-compat-divi-css">
        .et_pb_video .et_pb_video_box {
            height: auto;
            display: inline-block;
            line-height: initial;
        }
    </style>

    <script id="tarteaucitron-compat-divi-js">
        document.addEventListener('youtube_allowed', function () {
            document.querySelectorAll(
                '.et_pb_video iframe[data-src*="youtube.com/"],' +
                '.et_pb_video iframe[data-src*="youtube-nocookie.com/"]'
            ).forEach(function (el) {
                var src = el.getAttribute('data-src');

                try {
                    var url = new URL(src, document.baseURI);

                    if (
                        url.protocol === 'https:' &&
                        /^(www\.)?youtube(-nocookie)?\.com$/.test(url.hostname)
                    ) {
                        el.setAttribute('src', url.href);
                        el.removeAttribute('data-src');
                    }
                } catch (e) {}
            });
        });
    </script>
    <?php
}

// Autoptimize minification
function tarteaucitron_ao_exclude($excluded_js) {
    if(is_string($excluded_js)) {
        $excluded_js .= ', tarteaucitron.io, cdntag.tarteaucitron.io';
    }
    return $excluded_js;
}
add_filter('autoptimize_filter_js_exclude', 'tarteaucitron_ao_exclude');

// WPRocket & Litespeed & WPOptimize & Perfmatters & SGO
function tarteaucitron_js_exclude($excluded_js) {
    if (is_array($excluded_js)) {
        $excluded_js[] = 'tarteaucitron.io';
        $excluded_js[] = 'cdntag.tarteaucitron.io';
    } elseif (empty($excluded_js)) {
        $excluded_js = ['tarteaucitron.io', 'cdntag.tarteaucitron.io'];
    }
    return $excluded_js;
}
add_filter('litespeed_optimize_js_excludes', 'tarteaucitron_js_exclude');
add_filter('rocket_exclude_js', 'tarteaucitron_js_exclude');
add_filter('rocket_minify_excluded_external_js', 'tarteaucitron_js_exclude');
add_filter('wp-optimize-minify-default-exclusions', 'tarteaucitron_js_exclude');
add_filter('perfmatters_delayed_scripts', 'tarteaucitron_js_exclude');
add_filter('sgo_js_minify_exclude', 'tarteaucitron_js_exclude');
add_filter('flying_press_exclude_from_minify:js', 'tarteaucitron_js_exclude');
add_filter('flying_press_exclude_from_defer:js', 'tarteaucitron_js_exclude');
add_filter('wpassetcleanup_exclude_loaded_js', 'tarteaucitron_js_exclude');

register_activation_hook(__FILE__, 'tac_activation');

function tac_activation() {
    add_option(
            'tarteaucitronDomainMode',
            tac_sanitize(get_option('tarteaucitronUUID'), 'uuid') == ''
                    ? 'home'
                    : 'legacy'
    );
}