<?php

/*
Plugin Name: Shimmer
Plugin URI: https://github.com/TenthPres/Shimmer
Description: A series of basic functions to fill gaps in WordPress functionality. Shims.
Version: 1.0.8
Author: James Kurtz
Author URI: https://github.com/jkrrv
License: MIT
GitHub Plugin URI: https://github.com/TenthPres/Shimmer
*/

use tp\Shimmer\SessionMatters;
use tp\Shimmer\ShimmerSettings;
use tp\Shimmer\FacebookWebhook;
use tp\TouchPointWP\TouchPointWP;

require_once __DIR__ . "/shimmer/SessionMatters.php";
require_once __DIR__ . "/shimmer/ShimmerSettings.php";
require_once __DIR__ . "/shimmer/FacebookWebhook.php";

function tenth_involvementClasses()
{
    \tp\TouchPointWP\Involvement::$containerClass = "inv-list involvement-list";
}

add_action('tp_init', 'tenth_involvementClasses');

function tenth_setTribeSeriesSlug($args) : array
{
    $args['rewrite']         = $args['rewrite'] ?? [];
    $args['rewrite']['slug'] = 'events/series';

    return $args;
}

function tenth_filterInvolvementActions($existing, $invObj = null)
{
    global $post;

    return $existing;
}

add_filter('tp_involvement_actions', 'tenth_filterInvolvementActions');

add_filter('tribe_events_register_series_type_args', 'tenth_setTribeSeriesSlug');


// Register function to return schedule instead of publishing date
function tenth_filterEventPublishDate($theDate, $format, $post = null): string
{
    if ($post == null)
        $post = get_the_ID();

    if (get_post_type($post) === "tribe_events")
        return tribe_get_start_date($post);

    if (get_post_type($post) === "tribe_event_series") {
        global $wpdb;

        if (is_object($post)) {
            /** @var WP_POST $post */
            $post = $post->ID;
        }

        $result = $wpdb->get_results("SELECT min(start_date) as first, max(start_date) as last
FROM wp_tec_occurrences JOIN wp_tec_series_relationships wtsr on wp_tec_occurrences.event_id = wtsr.event_id
WHERE wtsr.series_post_id = $post");

        if (count($result) < 1) {
            return "";
        }

        $result = $result[0];

        if ($result->first == null) {
            return "";
        }

        try {
            $out = (new DateTime($result->first))->format($format);

            if ($result->first !== $result->last) {
                $out .= " - " . (new DateTime($result->last))->format($format);
            }

            return $out;
        } catch (Exception $e) {
            return "";
        }

    }

    return $theDate;
}
add_filter('get_the_date', 'tenth_filterEventPublishDate', 10, 3);
add_filter('get_the_time', 'tenth_filterEventPublishDate', 10, 3);


/*
 * SMTP Mail sender help you to prevent mail goes to spam folder
 */
if ( !function_exists('sc_smtp_mail_sender') ) :

    add_action( 'phpmailer_init', 'sc_smtp_mail_sender' );

    function sc_smtp_mail_sender( $phpmailer ) {

        $phpmailer->isSMTP();
        $phpmailer->Host       = SMTP_HOST;
        $phpmailer->SMTPAuth   = SMTP_AUTH;
        $phpmailer->Port       = SMTP_PORT;
        $phpmailer->Username   = SMTP_USER;
        $phpmailer->Password   = SMTP_PASS;
        $phpmailer->SMTPSecure = SMTP_SECURE;
        $phpmailer->From       = SMTP_FROM;
        $phpmailer->FromName   = SMTP_NAME;

    }

endif;

/**
 * Automatically add worship services weekly
 */
function tenth_addWorshipServices()
{
    add_action('tenth_weekly', 'tenth_createWorshipServices');
    if ( ! wp_next_scheduled('tenth_weekly')) {
        // Runs at 10pm EST (3am UTC), hypothetically after TouchPoint runs its Morning Batches.
        wp_schedule_event(
            date('U', strtotime('Saturday') + 3600 * 3),
            'weekly',
            'tenth_weekly'
        );
    }
}
add_action('init', 'tenth_addWorshipServices');


/**
 * Store the service type's ACF value to match the assigned term.  The worship order import (sermonSync.php) only lists
 * services that have this value, and assigning the term alone does not create it.
 *
 * @param int $postId
 */
function tenth_storeServiceType(int $postId): void
{
    $termIds = wp_get_object_terms($postId, 'service_type', ['fields' => 'ids']);
    if (is_wp_error($termIds) || count($termIds) === 0) {
        return;
    }

    // Field key of "service_type" in the "Services Fields" group.
    update_field('field_6042f817b09c6', $termIds, $postId);
}


function tenth_createWorshipServices()
{
    global $wp_error;
    $wp_error = true;

    $date     = new \DateTime("Next Sunday");
    $date->add(new DateInterval("P21D"));
    $date_str = $date->format('Y m d');
    $date_fmt = $date->format('Y-m-d');

    $authorId = 6;

    // Morning
    $createOptions = [
        'comment_status' => 'closed',
        'ping_status'    => 'open',
        'post_author'    => $authorId,
        'post_title'     => $date_str . " Morning",
        'post_content'   => '',
        'post_status'    => 'publish',
        'post_type'      => 'worship_services'
    ];
    $result        = wp_insert_post($createOptions);
    if ($result instanceof WP_Error) {
        return $result;
    }
    update_field("last_occurrence", $date_fmt . " 11:00:00", $result);
    update_field("livestream", true, $result);
    update_field("sign_language", false, $result);
    wp_set_object_terms($result, "morning", "service_type");
    tenth_storeServiceType($result);




    // Afternoon
    $createOptions = [
        'comment_status' => 'closed',
        'ping_status'    => 'open',
        'post_author'    => $authorId,
        'post_title'     => $date_str . " Afternoon",
        'post_content'   => '',
        'post_status'    => 'publish',
        'post_type'      => 'worship_services'
    ];
    $result        = wp_insert_post($createOptions);
    if ($result instanceof WP_Error) {
        return $result;
    }
    update_field("last_occurrence", $date_fmt . " 14:00:00", $result);
    update_field("livestream", true, $result);
    update_field("sign_language", true, $result);
    wp_set_object_terms($result, "afternoon", "service_type");
    tenth_storeServiceType($result);



    // Evening
    $createOptions = [
        'comment_status' => 'closed',
        'ping_status'    => 'open',
        'post_author'    => $authorId,
        'post_title'     => $date_str . " Evening",
        'post_content'   => '',
        'post_status'    => 'publish',
        'post_type'      => 'worship_services'
    ];
    $result        = wp_insert_post($createOptions);
    if ($result instanceof WP_Error) {
        return $result;
    }
    update_field("last_occurrence", $date_fmt . " 17:30:00", $result);
    update_field("livestream", true, $result);
    update_field("sign_language", false, $result);
    wp_set_object_terms($result, "evening", "service_type");
    tenth_storeServiceType($result);

    $wp_error = false;

    return $result;
}

add_filter('tribe_events_add_no_index_meta', '__return_null', 1);


/**
 * Used for announcement loop
 *
 * @param $data
 * @param $event
 *
 * @return void
 */
function tenth_event_rest_data( $data, $event )
{
    $announcementSlideImage = get_field("announcement_slide", $event);
    if (is_array($announcementSlideImage)) {
        $data['slide'] = $announcementSlideImage['url'];
    } else {
        $data['slide'] = null;
    }

    $shortUrl = getShortUrlForLongUrl($data['url']);
    $data['short_url'] = $shortUrl ?? "";

    return $data;
}
add_filter( 'tribe_rest_event_data', 'tenth_event_rest_data', 10, 2 );


function tenth_event_tp_data( $data ) {
    $shortUrl = getShortUrlForLongUrl($data['url']);
    $data['short_url'] = $shortUrl ?? "";

    return $data;
}
add_filter('digsig_tpwp_event_data', 'tenth_event_tp_data', 10, 1);


function getShortUrlForLongUrl($longPath) {
    global $wpdb;
    $tableName = $wpdb->base_prefix . "redirection_items";
    $longPath = str_replace([site_url(), 'https://', 'http://'], "", $longPath);

    $q = $wpdb->prepare("SELECT * FROM $tableName as ri WHERE ri.action_data LIKE %s AND ri.status = 'enabled'", $wpdb->esc_like($longPath) . '%');
    $q = str_replace("**", "%", $q);
    $redir = $wpdb->get_row($q);
    if ($redir) {
        return "tenth.org" . $redir->url;
    }
    return null;
}


/**
 * @param       $url
 * @param       $userId
 * @param array $args
 *
 * @return string|null
 */
function tenth_getProfilePhoto($url, $userId, $args = []): ?string {
    if (class_exists('\tp\TouchPointWP\Person')) {
        $person = \tp\TouchPointWP\Person::fromId($userId);

        if ($person === null) {
            return null;
        }

        $dir = WP_CONTENT_DIR;
        $name = str_ireplace(" ", "", $person->display_name);

        if (file_exists($dir . '/themes/firmament-child/people/' . $name . '.jpg')) {
            return '/wp-content/themes/firmament-child/people/' . $name . '.jpg';
        }
        if (file_exists($dir . '/themes/firmament-child/people/' . $name . '.png')) {
            return '/wp-content/themes/firmament-child/people/' . $name . '.png';
        }
    }
    return null;
}
add_filter('get_avatar_url', 'tenth_getProfilePhoto', 100, 3);



function remove_problematic_link_action() {
    remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
}
add_action('init', 'remove_problematic_link_action');


function remove_obnoxious_redirect()
{
    function ddie() {
        die();
    }
    remove_action('template_redirect', 'redirect_canonical');
    remove_action('template_redirect', 'wp_old_slug_redirect');
//    add_action('template_redirect', 'ddie', 0);
}
add_action('init', 'remove_obnoxious_redirect');

function tenth_setLocale($locale): string
{
    $server_lang = htmlspecialchars($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? "en-us");
    if (!$server_lang)
        return $locale;

    $server_lang = strtolower(substr($server_lang, 0, 2));

    if ($server_lang == 'es') {
        $locale = "es_ES";
        if (!isset($_COOKIE['locale'])) {
            setcookie("locale", $locale, 0, '/', 'tenth.org');
            $_COOKIE['locale'] = $locale;
        }
    }

    return $locale;
}
add_filter('locale', 'tenth_setLocale');


// Add Twitter links for those who have them, and email addresses for staff members
function tenth_personActions($content, $person, $context, $btnClass): string
{
    /** @var \tp\TouchPointWP\Utilities\StringableArray $content */

    if ($person->ExtraValues()->TwitterHandle) {
        $twitter = "<a href=\"https://twitter.com/{$person->ExtraValues()->TwitterHandle}\" rel=\"noopener\" target=\"_blank\" title=\"Twitter\" class=\"fa fa-twitter btn no-ext-decoration\"></a> ";
        $content->prepend($twitter);
    }
    if (str_ends_with($person->user_email, 'tenth.org')) {
        if ($context === "person-profile") {
            $content->append("<a href=\"mailto:{$person->user_email}\"><i class=\"$btnClass fa fa-envelope-o\"></i>&nbsp;{$person->user_email}</a>");
        } else {
            $content->prepend("<a href=\"mailto:{$person->user_email}\" title=\"Email\" class=\"fa fa-envelope-o btn\"></a>");
        }
    }
    return $content;
}
add_filter('tp_person_actions', 'tenth_personActions', 10, 4);



// Determine whether contact is allowed.
function tenth_allowContact($value): string
{
    if (is_user_logged_in()) {
        return true;
    }

    // Prevent public caching, unfortunately.
    TouchPointWP::doCacheHeaders(TouchPointWP::CACHE_PRIVATE);
    $country = $_SERVER['HTTP_CF-IPCountry'] ?? null;

    if (isset($_GET['json'])) {
        return $value;
    }

    if ($country === null) {
        $geoObj = TouchPointWP::instance()->geolocate(true, true);
        $country = $geoObj->raw->country_code ?? "";
    }

    if (!in_array($country, ['US', 'T2'])) {
        return false;
    }

    return $value;
}
add_filter('tp_allow_contact', 'tenth_allowContact');


/**
 * Remove :00 from time strings that have it.
 *
 * @param $string
 * @param $t
 * @return string
 */
function tenth_formatTimeString($string, $t = null): string
{
    return str_replace(":00", "", $string);
}
add_filter('tp_adjust_time_string', 'tenth_formatTimeString');

SessionMatters::load();
ShimmerSettings::load();
FacebookWebhook::load();


/**
 * Allow admins to upload SVGs.
 *
 * @param $file_types
 * @return array|mixed
 */
function tenth_allowFileUploadTypes($file_types){
    if (TouchPointWP::currentUserIsAdmin()) {
        $new_filetypes = [];
        $new_filetypes['svg'] = 'image/svg+xml';
        return array_merge($file_types, $new_filetypes);
    }
    return $file_types;
}
add_filter('upload_mimes', 'tenth_allowFileUploadTypes');


add_action('admin_init', 'removeQuickDraft');
function removeQuickDraft() {
    remove_meta_box('dashboard_quick_press', 'dashboard', 'side');
}



//**********************
//*****  New theme (Firmament child)  *****
//**********************

function isDevHost(): bool
{
	return str_contains($_SERVER['HTTP_HOST'] ?? '', 'tenth.dev');
}

const TENTH_THEME_COOKIE = 'tenth_newtheme';

// The admin bar toggle sends ?tenth_toggle_theme=1 (new theme) or =0 (current theme).  Handled as soon as this file loads, because the theme is chosen
// before WordPress's init action.
if (isDevHost() && isset($_GET['tenth_toggle_theme'])) {
	$tenthNewValue = ($_GET['tenth_toggle_theme'] === '1') ? '1' : '0';
	if (!headers_sent()) {
		setcookie(TENTH_THEME_COOKIE, $tenthNewValue, [
			'expires'  => time() + YEAR_IN_SECONDS,
			'path'     => '/',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		]);
	}
	$_COOKIE[TENTH_THEME_COOKIE] = $tenthNewValue;
}

add_action('init', function () {
	if ( ! isDevHost() || ! isset($_GET['tenth_toggle_theme'])) {
		return;
	}
	wp_safe_redirect(remove_query_arg(['tenth_toggle_theme', 'newtheme', 'oldtheme']));
	exit;
});

function testExultant(): bool
{
	// There is no host or query string on the command line (WP-CLI, cron): the old theme applies, without warnings.
	// In order: the URL parameter, then the admin bar's cookie (tenth.dev only), then the current theme.
	if (isset($_GET['newtheme'])) {
		return true;
	}
	if (isset($_GET['oldtheme'])) {
		return false;
	}

	return isDevHost() && ($_COOKIE[TENTH_THEME_COOKIE] ?? '') === '1';
}

add_action('admin_bar_menu', function (WP_Admin_Bar $bar) {
	if ( ! isDevHost()) {
		return;
	}
	$on = testExultant();
	$bar->add_node([
		'id'    => 'tenth-theme-toggle',
		'title' => $on ? 'New theme: ON' : 'New theme: off',
		'href'  => add_query_arg('tenth_toggle_theme', $on ? '0' : '1', remove_query_arg(['tenth_toggle_theme', 'newtheme', 'oldtheme'])),
		'meta'  => ['title' => $on ? 'Switch back to the current theme' : 'Try the new theme'],
	]);
}, 100);

function beExultant($template) {

	// use the new theme per ?newtheme / ?oldtheme, else the tenth.dev cookie, else the current theme
	if (testExultant()) {
        $theme_slug = 'firmament-child';
        $theme = wp_get_theme($theme_slug);

        if ($theme->exists()) {
            return $theme_slug;
        }
    }
    return $template;
}
add_filter('template', 'beExultant');
add_filter('stylesheet', 'beExultant');

function exultant_override_menu($args) {
    if (testExultant() && has_nav_menu('main')) {
        $menu_locations = get_nav_menu_locations();
        if (isset($menu_locations['main'])) {
            $menu = wp_get_nav_menu_object($menu_locations['main']);
            if ($menu) {
                $args['menu'] = $menu->slug; // Use the correct menu
            }
        }
    }
    return $args;
}
add_filter('wp_nav_menu_args', 'exultant_override_menu');


// Disable some forms that aren't compatible (or necessary) with Exultant.
if (testExultant()) {
    $request_uri = parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ) ?: '';
    $is_admin = strpos( $request_uri, '/wp-admin/' );
    if( !$is_admin ){
        add_filter( 'option_active_plugins', function( $plugins ){
            $k = array_search("show-current-template/show-current-template.php", $plugins );
            if($k !== false) {
                unset($plugins[$k]);
            }
            return $plugins;
        } );
    }
}


//*********************
//*****  Andy Cheely  *****
//*********************

/**
 * Authors whose content and author page are visible only to logged-in users.  Slugs of terms in the multi_author taxonomy.
 */
function tenth_membersOnlyAuthorTermIds(): array {
    static $ids = null;
    if ($ids === null) {
        $ids = [];
        foreach (['andy-cheely'] as $slug) {
            $term = get_term_by('slug', $slug, 'multi_author');
            if ($term && !is_wp_error($term)) {
                $ids[] = (int)$term->term_id;
            }
        }
    }
    return $ids;
}

function tenth_hideCheelyFromPublic($query) {
    if (is_admin() || is_user_logged_in() || (defined('WP_CLI') && WP_CLI)) {
        return;
    }
    $ids = tenth_membersOnlyAuthorTermIds();
    if (empty($ids)) {
        return;
    }

    $taxQuery = $query->get('tax_query');
    $combined = ['relation' => 'AND'];
    if (is_array($taxQuery) && !empty($taxQuery)) {
        $combined[] = $taxQuery;
    }
    $combined[] = [
        'taxonomy' => 'multi_author',
        'field'    => 'term_id',
        'terms'    => $ids,
        'operator' => 'NOT IN',
    ];
    $query->set('tax_query', $combined);
}
add_action('pre_get_posts', 'tenth_hideCheelyFromPublic');

// His posts and his author page are 404s to the public.
function tenth_hideCheelyPages() {
    if (is_user_logged_in()) { return; }
    $ids = tenth_membersOnlyAuthorTermIds();
    if (empty($ids)) { return; }

    $hide = false;
    if (is_tax('multi_author', $ids)) {
        $hide = true;
    } elseif (is_singular()) {
        $postId = get_queried_object_id();
        $hide = $postId && has_term($ids, 'multi_author', $postId);
    }

    if ($hide) {
        global $wp_query;
        $wp_query->set_404();
        status_header(404);
        nocache_headers();
        include get_query_template('404');
        exit;
    }
}
add_action('template_redirect', 'tenth_hideCheelyPages', 0);

// Search engines only see the public site, so he is always left out of the sitemaps.
add_filter('wp_sitemaps_posts_query_args', function ($args) {
    $ids = tenth_membersOnlyAuthorTermIds();
    if ($ids) {
        $args['tax_query'] = array_merge(
            ['relation' => 'AND'],
            empty($args['tax_query']) ? [] : [$args['tax_query']],
            [['taxonomy' => 'multi_author', 'field' => 'term_id', 'terms' => $ids, 'operator' => 'NOT IN']]
        );
    }
    return $args;
});
add_filter('wp_sitemaps_taxonomies_query_args', function ($args, $taxonomy) {
    if ($taxonomy === 'multi_author') {
        $args['exclude'] = array_merge((array)($args['exclude'] ?? []), tenth_membersOnlyAuthorTermIds());
    }
    return $args;
}, 10, 2);


//****************************
//*****  Liam & Carroll  *****
//****************************


function tenth_unlistGoligherWynne($query) {
    // Every query, not only the main one: the REST API, feeds, widgets, search, shortcodes and plugins all
    // build their own queries, and the restriction has to hold for each of them.
    if ( is_admin() ) {
        return;
    }

    // Command-line jobs (imports, indexing) are not a public surface and need to see everything.
    if ( defined('WP_CLI') && WP_CLI ) {
        return;
    }

    // if user is an admin, allow stuff to continue as normal.
    if (TouchPointWP::currentUserIsAdmin()) {
        return;
    }

    $restrictedTax = "multi_author";
    $restrictedTermIds = [
        7967, // Goligher
        7969, // Wynne
    ];

    $restrictedTerms = [];
    foreach ($restrictedTermIds as $termId) {
        $restrictedTerms[] = [
            'taxonomy' => $restrictedTax,
            'field'    => 'term_id',
            'terms'    => $termId,
            'operator' => 'NOT IN',
        ];
    }

    if (empty($restrictedTerms)) {
        return;
    }

    $taxQuery = $query->get('tax_query');
    if (!is_array($taxQuery)) {
        $taxQuery = [];
    }

    // The existing conditions go in as one group, so their own relation (AND or OR) is kept intact.
    $combined = [ 'relation' => 'AND' ];
    if (!empty($taxQuery)) {
        $combined[] = $taxQuery;
    }
    foreach ($restrictedTerms as $term) {
        $combined[] = $term;
    }

    $query->set( 'tax_query', $combined);
}
add_action( 'pre_get_posts', 'tenth_unlistGoligherWynne');


function tenth_unpublishGoligher() {
    if (!is_singular()) { return; }
    if (current_user_can('administrator')) { return; }

    $post_id = get_queried_object_id();
    $taxonomies = get_object_taxonomies(get_post_type($post_id));

    foreach ($taxonomies as $tax) {
        if (has_term(7967, $tax, $post_id)) {
            global $wp_query;
            $wp_query->set_404();
            status_header(404);
            nocache_headers();
            include get_query_template('404');
            exit;
        }
    }
}

add_action('template_redirect', 'tenth_unpublishGoligher', 0);


/**
 * Exclude posts with term 7967 from post-type sitemaps.
 */
function tenth_removeGoligherFromSitemaps($args, $post_type) {
    // Collect all taxonomies registered for this post type
    $taxonomies = get_object_taxonomies($post_type);
    if (empty($taxonomies)) {
        return $args; // no taxonomies -- nothing to exclude
    }

    // Build a tax_query that requires the post NOT to have term 7967 in ANY taxonomy.
    $tax_query = ['relation' => 'AND'];

    foreach ($taxonomies as $tax) {
        $tax_query[] = [
            'taxonomy'         => $tax,
            'field'            => 'term_id',
            'terms'            => [7967],
            'operator'         => 'NOT IN',
            'include_children' => false,
        ];
    }

    // Merge with existing tax_query if present
    if (!empty($args['tax_query'])) {
        // Ensure relation AND at top
        if (!isset($args['tax_query']['relation'])) {
            $args['tax_query']['relation'] = 'AND';
        }
        $args['tax_query'] = array_merge($args['tax_query'], $tax_query);
    } else {
        $args['tax_query'] = $tax_query;
    }

    return $args;
}

add_filter('wp_sitemaps_posts_query_args', 'tenth_removeGoligherFromSitemaps', 10, 2);
