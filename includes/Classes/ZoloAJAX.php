<?php

namespace Zolo\Classes;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}

use Zolo\API\GetPostsV1;
use Zolo\Helpers\ZoloHelpers;
use Zolo\Traits\SingletonTrait;

/**
 * ZoloAJAX
 *
 * AJAX Event Handler
 *
 * @class    ZoloAJAX
 * @version  0.0.1
 * @package  zolo-ajax
 * @category Class
 */
class ZoloAJAX {

    use SingletonTrait;

    /**
     * The Constructor.
     */
    public function __construct() {
        self::zolo_ajax_action_init();
        add_action( 'wp_ajax_zolo_select2_search', [$this, 'zolo_select2_response'] );
        add_action( 'wp_ajax_zolo_post_category', [$this, 'get_post_categories'] );
        add_action( 'wp_ajax_zolo_author_ajax', [$this, 'get_authors'] );
        add_action( 'wp_ajax_zolo_comments_ajax', [$this, 'get_comments'] );

        add_action( 'wp_ajax_zolo_ajax_post_pagination', [$this, 'zolo_post_pagination'] );
        // Front-end pagination and filter of the Post Grid, List and Timeline blocks: visitors
        // are mostly logged out. The query only returns published posts of viewable types.
        add_action( 'wp_ajax_nopriv_zolo_ajax_post_pagination', [$this, 'zolo_post_pagination'] );
        add_action( 'wp_ajax_zolo_get_filter_terms', [$this, 'get_filter_terms'] );
    }

    /**
     * Get filter terms
     *
     * @return void
     */
    public function get_filter_terms() {

        if ( !wp_verify_nonce( ZoloHelpers::ge_nonce_id(), ZoloHelpers::get_nonce_text() ) ) {
            wp_send_json_error( esc_html__( 'Session Expired!!', 'zoloblocks' ) );
        }

        // Editor-only endpoint. The nonce is also printed on the front end, so check the
        // capability as well: a Subscriber or customer must not be able to call it.
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Insufficient permissions', 403 );
        }

        $filterTermsJson = sanitize_text_field( wp_unslash( $_POST['filterTerms'] ?? [] ) );
        $filterTermsData = json_decode( $filterTermsJson, true );

        if ( !is_array( $filterTermsData ) ) {
            wp_send_json_error( esc_html__( 'Invalid input data', 'zoloblocks' ) );
        }

        $filterTerms  = wp_list_pluck( $filterTermsData, 'value' );
        $filterTerms  = array_map( 'intval', $filterTerms );
        $taxonomyName = self::viewable_taxonomy( sanitize_text_field( wp_unslash( $_POST['postTaxonomy'] ?? 'category' ) ) );
        $terms        = get_terms(
            [
                'taxonomy' => $taxonomyName,
                'include'  => $filterTerms,
                'orderby'  => 'include',
            ]
        );

        // Always return a sequentially-indexed array in `data` so it JSON-encodes as an
        // array (not an object) and clients can safely .map() it. The no-terms path used
        // to return a string, and non-sequential term keys encoded as an object — both
        // threw a TypeError in the editor's filter fetch.
        wp_send_json_success( is_array( $terms ) ? array_values( $terms ) : [] );

    }

    /**
     * Post ajax pagination
     *
     * @return void
     */
    public function zolo_post_pagination() {

        if ( !wp_verify_nonce( ZoloHelpers::ge_nonce_id(), ZoloHelpers::get_nonce_text() ) ) {
            wp_send_json_error( esc_html__( 'Session Expired!!', 'zoloblocks' ) );
        }

        // Sanitize and validate POST data
        $postTermId    = isset( $_POST['postTermId'] ) ? sanitize_text_field( wp_unslash( $_POST['postTermId'] ) ) : '';
        $pageNumber    = isset( $_POST['pageNumber'] ) ? sanitize_text_field( wp_unslash( $_POST['pageNumber'] ) ) : '';
        $settings_json = isset( $_POST['settings'] ) ? sanitize_text_field( wp_unslash( $_POST['settings'] ) ) : '';

        // Decode and validate JSON settings
        $settings = json_decode( $settings_json, true );

        if ( json_last_error() !== JSON_ERROR_NONE ) {
            wp_send_json_error( esc_html__( 'Invalid settings data', 'zoloblocks' ) );
        }

        // Public taxonomies only: the views list this taxonomy's terms (filter bar) and the
        // posts are filtered by it, and here the settings come from the request.
        if ( is_array( $settings ) && isset( $settings['postTaxonomy'] ) ) {
            $settings['postTaxonomy'] = self::viewable_taxonomy( $settings['postTaxonomy'] );
        }

        // Safely get nested array values with defaults
        $postQuery = isset( $settings['postQuery'] ) && is_array( $settings['postQuery'] ) ? $settings['postQuery'] : [];
        $blockName = isset( $settings['blockName'] ) ? sanitize_text_field( $settings['blockName'] ) : 'post-grid';

        if ( !empty( $pageNumber ) ) {
            $postQuery['pageNumber'] = $pageNumber;
        }

// for filter termId by pagination.
        if ( !empty( $postTermId ) && 'all' !== $postTermId ) {
            $postQuery['postTermId']   = $postTermId;
            $postQuery['postTaxonomy'] = $settings['postTaxonomy'] ?? 'category';
        }

        $post_results = apply_filters( 'zolo_post_pagination_result', GetPostsV1::zolo_posts_query( $postQuery ) );

        $data = $this->get_ajax_pagination_content( $post_results, $settings, $blockName, $postTermId );
        wp_send_json_success( $data );
    }

    /**
     * Post  ajax pagination content
     *
     * @param array  $post_results .
     * @param array  $settings .
     * @param string $blockName .
     * @param string $postTermId .
     * @return false|string
     */
    public function get_ajax_pagination_content( $post_results, $settings, $blockName, $postTermId = '' ) {
        ob_start();
        ZoloHelpers::views(
            $blockName,
            [
                'settings'     => $settings,
                'post_results' => $post_results,
                'parentWrap'   => false,
                'filterTermId' => $postTermId,
            ]
        );
        return ob_get_clean();
    }

    /**
     * Get comments
     *
     * @return void
     */
    public function get_comments() {

// Verify nonce to ensure the request is legitimate.
        if ( !wp_verify_nonce( ZoloHelpers::ge_nonce_id(), ZoloHelpers::get_nonce_text() ) ) {
            wp_send_json_error( 'Invalid nonce' );
        }

        // Editor preview only. The nonce is also printed on the front end, so check the
        // capability: a Subscriber must not be able to read comments through this.
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Insufficient permissions', 403 );
        }

        // Retrieve and sanitize.
        $commentQuery_json = sanitize_text_field( wp_unslash( $_POST['commentQuery'] ?? '' ) );
        $textLimit         = sanitize_text_field( wp_unslash( $_POST['textLimit'] ?? 30 ) );
        $avatarSize        = sanitize_text_field( wp_unslash( $_POST['avatarSize'] ?? '80' ) );
        // Decode the JSON into an associative array.
        $commentQuery = json_decode( $commentQuery_json, true );

// Validate that the decoded JSON is an array.
        if ( !is_array( $commentQuery ) ) {
            wp_send_json_error( 'Invalid Author query' );
        }

        $commentQuery['textLimit']  = $textLimit;
        $commentQuery['avatarSize'] = $avatarSize;

        // Perform the author query using the sanitized and validated input.
        $results = self::comments_query( $commentQuery, current_user_can( 'moderate_comments' ) );

        // Send a JSON response with the query results.
        wp_send_json_success(
            ['results' => $results]
        );
    }

    /**
     * Comments query
     *
     * @param array $data .
     * @return array
     */
    public static function comments_query( $data, $can_moderate = false ) {

        global $post_id;

        // Only the block's own choices: approved comments, or held ones for someone who
        // could moderate them. Never spam, trash or "all".
        $status = isset( $data['statusComment'] ) && is_string( $data['statusComment'] ) ? $data['statusComment'] : 'approve';
        if ( 'hold' !== $status || ! $can_moderate ) {
            $status = 'approve';
        }

        // Comments of public, published content only: not private or draft posts, and not
        // post types that have no front end.
        $post_type = isset( $data['sourceType'] ) && is_string( $data['sourceType'] ) ? $data['sourceType'] : '';
        if ( '' !== $post_type && ! is_post_type_viewable( $post_type ) ) {
            $post_type = 'post';
        }
        if ( '' === $post_type ) {
            $post_type = array_values( get_post_types( [ 'public' => true ] ) );
        }

        $query_args = [
            'status'      => $status,
            'order'       => $data['order'] ?? 'DESC',
            'orderby'     => $data['orderBy'] ?? 'comment_date_gmt',
            'post_id'     => $post_id,
            'number'      => isset( $data['itemLimit'] ) && '' !== $data['itemLimit'] ? absint( $data['itemLimit'] ) : '',
            'offset'      => isset( $data['offset'] ) && '' !== $data['offset'] ? absint( $data['offset'] ) : '',
            'post_type'   => $post_type,
            'post_status' => 'publish',
        ];

        if ( ! empty( $data['onlyParent'] ) ) {
            $query_args['parent'] = 0;
        }

        /**
         * Set Authors
         */
        $include_users = [];
        $exclude_users = [];

        if ( !empty( $data['includeAuthors'] ) ) {
            $include_by = wp_list_pluck( $data['includeBy'], 'value' );

            if ( in_array( 'author', $include_by ) ) {
                $include_users = wp_list_pluck( $data['includeAuthors'], 'value' );
            }

        }

        if ( !empty( $data['excludeAuthors'] ) ) {
            $exclude_by = wp_list_pluck( $data['excludeBy'], 'value' );

            if ( in_array( 'author', $exclude_by ) ) {
                $exclude_users = wp_list_pluck( $data['excludeAuthors'], 'value' );
                $include_users = array_diff( $include_users, $exclude_users );
            }

        }

        if ( !empty( $include_users ) ) {
            $query_args['author__in'] = $include_users;
        }

        if ( !empty( $exclude_users ) ) {
            $query_args['author__not_in'] = $exclude_users;
        }

        $comments_query = new \WP_Comment_Query();
        $comments       = $comments_query->query( $query_args );
        $results        = [];

        foreach ( $comments as $comment ) {
            // Core hides the comments of a password-protected post until the password is given.
            if ( post_password_required( (int) $comment->comment_post_ID ) ) {
                continue;
            }

            $cmt               = [];
            $cmt['title']      = get_the_title( $comment->comment_post_ID );
            $cmt['comment_id'] = $comment->comment_ID;
            $cmt['content']    = wp_trim_words( $comment->comment_content, $data['textLimit'] );
            $cmt['avatar']     = get_avatar( $comment->comment_author_email, $data['avatarSize'] );
            $cmt['author']     = $comment->comment_author;
            $cmt['date']       = get_comment_date( 'F j, Y \a\t g:i a', $comment->comment_ID );
            $cmt['link']       = get_permalink( $comment->comment_post_ID ) . '#comment-' . $comment->comment_ID;
            $results[]         = $cmt;
        }

        return $results;
    }

    /**
     * Get authors list
     *
     * @return void
     */
    public function get_authors() {

        if ( !wp_verify_nonce( ZoloHelpers::ge_nonce_id(), ZoloHelpers::get_nonce_text() ) ) {
            wp_send_json_error( 'Invalid nonce' );
        }

        // Editor preview only. The nonce is also printed on the front end, so check the
        // capability: a Subscriber must not be able to list the site's users.
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Insufficient permissions', 403 );
        }

        $authorQuery_json = sanitize_text_field( wp_unslash( $_POST['authorQuery'] ?? [] ) );
        $authorQuery      = json_decode( $authorQuery_json, true );

        if ( !is_array( $authorQuery ) ) {
            wp_send_json_error( 'Invalid Author query' );
        }

        // Same rule as the front end, applied to the person editing.
        $results = self::author_query( $authorQuery, current_user_can( 'list_users' ) );
        wp_send_json_success(
            ['results' => $results]
        );
    }

    /**
     * Author query
     *
     * @param array $data         .
     * @param bool  $show_private Whether users without published posts may be listed.
     * @return array
     */
    public static function author_query( $data, $show_private = false ) {
        $avatarSize = !empty( $data['avatarSize'] ) ? sanitize_text_field( $data['avatarSize'] ) : '250';
        $args       = [
            'orderby'  => !empty( $data['orderby'] ) ? sanitize_text_field( $data['orderby'] ) : 'display_name',
            'order'    => !empty( $data['order'] ) ? sanitize_text_field( $data['order'] ) : 'desc',
            'role__in' => !empty( $data['role'] ) && is_array( $data['role'] ) ? wp_list_pluck( $data['role'], 'value' ) : [],
            'number'   => !empty( $data['itemLimit'] ) ? sanitize_text_field( $data['itemLimit'] ) : 6,
            // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude
            'exclude'  => !empty( $data['exclude'] ) && is_array( $data['exclude'] ) ? wp_list_pluck( $data['exclude'], 'value' ) : [],
        ];
        if ( ! $show_private ) {
            // Same limit core's REST API applies to callers without list_users.
            $args['has_published_posts'] = true;
        }

        $users   = get_users( $args );
        $results = [];

        foreach ( $users as $author ) {
            $user                = [];
            $user['ID']          = $author->ID;
            $user['name']        = get_the_author_meta( 'display_name', $author->ID );
            $user['link']        = get_bloginfo( 'url' ) . '/?author=' . $author->ID;
            $user['avatar']      = get_avatar( $author->ID, $avatarSize );
            $user['postCount']   = count_user_posts( $author->ID );
            $user['role']        = ucwords( ZoloHelpers::get_user_role( $author->ID ) );
            $user['description'] = get_the_author_meta( 'description', $author->ID );
            $results[]           = $user;
        }

        return $results;
    }

    /**
     * Get post categories
     *
     * @return void
     */
    public function get_post_categories() {

        if ( !wp_verify_nonce( ZoloHelpers::ge_nonce_id(), ZoloHelpers::get_nonce_text() ) ) {
            wp_send_json_error( 'Invalid nonce' );
        }

        // Editor-only endpoint. The nonce is also printed on the front end, so check the
        // capability as well: a Subscriber or customer must not be able to call it.
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Insufficient permissions', 403 );
        }

        $catQuery_json = sanitize_text_field( wp_unslash( $_POST['catQuery'] ?? [] ) );
        $catQuery      = json_decode( $catQuery_json, true );

        if ( !is_array( $catQuery ) ) {
            wp_send_json_error( 'Invalid category query' );
        }

        $results = self::zolo_post_category_query( $catQuery );
        wp_send_json_success(
            ['results' => $results]
        );
    }

    /**
     * Post category query
     *
     * @param array $data .
     * @return array
     */
    public static function zolo_post_category_query($data, $post_ID = '')
    {
        $catExclude = ! empty($data['catExclude']) && is_array($data['catExclude'])
            ? wp_list_pluck($data['catExclude'], 'value')
            : [];

        $imageSize = ! empty($data['catThumbnail'])
            ? sanitize_text_field($data['catThumbnail'])
            : 'thumbnail';

        // Public taxonomies only: block attributes are saved as written, so a block could
        // otherwise name a private one (menus, plugin bookkeeping).
        $taxonomy = self::viewable_taxonomy(! empty($data['catTaxonomy'])
            ? sanitize_text_field($data['catTaxonomy'])
            : 'category');

        /* ------------------------------------
     * If post ID exists → get that post's terms
     * ------------------------------------ */
        $categories = [];
        if (! empty($post_ID)) {
            $categories = wp_get_post_terms($post_ID, $taxonomy, [
                // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude
                'exclude' => $catExclude,
            ]);
            if (is_wp_error($categories)) {
                $categories = [];
            }
        }

        /* ------------------------------------
     * No post context (editor), or the current post/page has no terms
     * (e.g. a Page, which never has categories) → fall back to all
     * categories so the front-end matches the editor preview.
     * ------------------------------------ */
        if (empty($categories)) {
            $args = [
                'taxonomy'   => $taxonomy,
                'orderby'    => ! empty($data['catOrderby']) ? sanitize_text_field($data['catOrderby']) : 'name',
                'order'      => ! empty($data['catOrder']) ? sanitize_text_field($data['catOrder']) : 'DESC',
                'hide_empty' => 0,
                // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude
                'exclude'    => $catExclude,
                'parent'     => isset($data['catParent']) ? intval($data['catParent']) : '',
            ];

            $categories = get_categories($args);
        }

        if (empty($categories) || is_wp_error($categories)) {
            return [];
        }

        $results = [];

        foreach ($categories as $index => $cat) {
            $term_id = isset($cat->term_id) ? $cat->term_id : $cat->cat_ID;

            $image_id = get_term_meta($term_id, 'zolo-category-image-id', true);
            $image    = $image_id ? wp_get_attachment_image_url($image_id, $imageSize) : '';

            $results[] = [
                'name'        => $cat->name,
                'description' => $cat->description,
                'count'       => $cat->count,
                'image'       => $image,
                'link'        => get_term_link($term_id),
            ];

            if (! empty($data['catItemLimit']) && ($data['catItemLimit'] - 1) === $index) {
                break;
            }
        }

        return $results;
    }


    /**
     * Select2 ajax search response
     *
     * @return void
     */
    public function zolo_select2_response() {

        if ( !wp_verify_nonce( ZoloHelpers::ge_nonce_id(), ZoloHelpers::get_nonce_text() ) ) {
            wp_send_json_error( 'Invalid nonce' );
        }

        // Editor-only endpoint. The nonce is also printed on the front end, so check the
        // capability as well: a Subscriber or customer must not be able to call it.
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Insufficient permissions', 403 );
        }

        $source_type    = sanitize_text_field( wp_unslash( $_POST['source_type'] ?? 'post' ) );
        $source_name    = sanitize_text_field( wp_unslash( $_POST['source_name'] ?? 'post_type' ) );
        $search_text    = sanitize_text_field( wp_unslash( $_POST['search'] ?? '' ) );
        $query_per_page = intval( $_POST['per_page'] ?? 10 );
        $paged          = intval( $_POST['page'] ?? 1 );
        $results        = [];
        $post_list      = [];

        switch ( $source_name ) {
        case 'taxonomy':
            $args = [
                'hide_empty' => false,
                'orderby'    => 'name',
                'order'      => 'ASC',
                'search'     => $search_text,
                'number'     => '5',
            ];

            // Public taxonomies only (not menus or other plugins' bookkeeping).
            $args['taxonomy'] = 'all' !== $source_type
                ? self::viewable_taxonomy( $source_type )
                : array_values( array_filter( get_taxonomies(), 'is_taxonomy_viewable' ) );

            $post_list = wp_list_pluck( get_terms( $args ), 'name', 'term_id' );
            break;
        case 'user':
            $user_args = ['search' => "*{$search_text}*"];
            if ( ! current_user_can( 'list_users' ) ) {
                // Same limit core's REST API applies to callers without list_users.
                $user_args['has_published_posts'] = true;
            }
            $users     = get_users( $user_args );
            $post_list = wp_list_pluck( $users, 'display_name', 'ID' );
            break;
        default:
            // Viewable post types only: published coupons, form entries and similar
            // records have their secrets in the title.
            $post_list = $this->get_query_data( 'any' === $source_type ? 'any' : GetPostsV1::sanitize_post_type( $source_type ), $query_per_page, $search_text, $paged );
        }

        foreach ( $post_list as $key => $item ) {
            $results[] = [
                'text' => $item,
                'id'   => $key,
            ];
        }

        wp_send_json(
            ['results' => $results]
        );
    }

    /**
     * A taxonomy name if it is registered and publicly viewable, otherwise $fallback.
     *
     * @param mixed  $taxonomy Requested taxonomy.
     * @param string $fallback Taxonomy to use instead.
     * @return string
     */
    public static function viewable_taxonomy( $taxonomy, $fallback = 'category' ) {
        return is_string( $taxonomy ) && taxonomy_exists( $taxonomy ) && is_taxonomy_viewable( $taxonomy ) ? $taxonomy : $fallback;
    }

    /**
     * Select2 ajax search query data.
     *
     * @param string $post_type .
     * @param number $limit .
     * @param string $search .
     * @param number $paged .
     * @return array
     */
    public function get_query_data( $post_type = 'any', $limit = 10, $search = '', $paged = 1 ) {
        global $wpdb;
        $where = '';
        $data  = [];

        if ( -1 == $limit ) {
            $limit = '';
        } elseif ( 0 == $limit ) {
            $limit = 'limit 0,1';
        } else {
            $offset = 0;

            if ( $paged ) {
                $offset = ( $paged - 1 ) * $limit;
            }

            $limit = $wpdb->prepare( ' limit %d, %d', $offset, $limit );
        }

        if ( 'any' === $post_type ) {
            $in_search_post_types = get_post_types( ['exclude_from_search' => false] );

            if ( empty( $in_search_post_types ) ) {
                $where .= ' AND 1=0 ';
            } else {
                $where .= " AND {$wpdb->posts}.post_type IN ('" . join(
                    "', '",
                    array_map( 'esc_sql', $in_search_post_types )
                ) . "')";
            }

        } elseif ( !empty( $post_type ) ) {
            $where .= $wpdb->prepare( " AND {$wpdb->posts}.post_type = %s", $post_type );
        }

        if ( !empty( $search ) ) {
            $where .= $wpdb->prepare( " AND {$wpdb->posts}.post_title LIKE %s", '%' . $wpdb->esc_like( $search ) . '%' );
        }

        $query   = "select post_title,ID  from $wpdb->posts where post_status = 'publish' {$where} {$limit}";
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $results = $wpdb->get_results( $query );

        if ( !empty( $results ) ) {
            foreach ( $results as $row ) {
                $data[$row->ID] = $row->post_title . ' [#' . $row->ID . ']';
            }

        }

        return $data;
    }

    /**
     * Ajax action init
     *
     * @return void
     */
    public static function zolo_ajax_action_init() {
        $ajax_events = [
            'zolo_example_ajax_function' => [
                'callback' => 'zolo_example_ajax_function_callback',
                'nopriv'   => true,
            ],
        ];

        foreach ( $ajax_events as $ajax_event_key => $ajax_event_func ) {
            add_action( 'wp_ajax_' . $ajax_event_key, [__CLASS__, $ajax_event_func['callback']] );
            if ( $ajax_event_func['nopriv'] ) {
                add_action( 'wp_ajax_nopriv_' . $ajax_event_key, [__CLASS__, $ajax_event_func['callback']] );
            }

        }

    }

    /**
     * Example Function
     */
    public static function zolo_example_ajax_function_callback() {
        if ( !isset( $_POST['nonce'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'nonce' ) ) {
            wp_die( esc_html__( 'Nonce did not match', 'zoloblocks' ) );
        }

        // Write your code here.
        exit;
    }

}
