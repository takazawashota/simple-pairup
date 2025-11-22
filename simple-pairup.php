<?php
/**
 * Plugin Name: Simple PairUp
 * Plugin URI: https://example.com/simple-pairup
 * Description: マッチングアプリのようなサイトを作成できるプラグイン。フォロー機能、タイムライン、いいね、閲覧履歴などを提供します。
 * Version: 1.0.0
 * Author: Your Name
 * Author URI: https://example.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: simple-pairup
 * Domain Path: /languages
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('SPU_VERSION', '1.0.0');
define('SPU_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SPU_PLUGIN_URL', plugin_dir_url(__FILE__));
define('SPU_PLUGIN_FILE', __FILE__);

/**
 * Plugin activation hook
 */
function spu_activate_plugin() {
    global $wpdb;
    
    $charset_collate = $wpdb->get_charset_collate();
    
    // Follows table
    $table_follows = $wpdb->prefix . 'spu_follows';
    $sql_follows = "CREATE TABLE IF NOT EXISTS $table_follows (
        id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        follower_id bigint(20) UNSIGNED NOT NULL,
        following_id bigint(20) UNSIGNED NOT NULL,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY follower_following (follower_id, following_id),
        KEY follower_id (follower_id),
        KEY following_id (following_id)
    ) $charset_collate;";
    
    // Likes table
    $table_likes = $wpdb->prefix . 'spu_likes';
    $sql_likes = "CREATE TABLE IF NOT EXISTS $table_likes (
        id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id bigint(20) UNSIGNED NOT NULL,
        post_id bigint(20) UNSIGNED NOT NULL,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY user_post (user_id, post_id),
        KEY user_id (user_id),
        KEY post_id (post_id)
    ) $charset_collate;";
    
    // View history table
    $table_history = $wpdb->prefix . 'spu_view_history';
    $sql_history = "CREATE TABLE IF NOT EXISTS $table_history (
        id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id bigint(20) UNSIGNED NOT NULL,
        post_id bigint(20) UNSIGNED NOT NULL,
        viewed_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY user_post (user_id, post_id),
        KEY user_id (user_id),
        KEY viewed_at (viewed_at)
    ) $charset_collate;";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql_follows);
    dbDelta($sql_likes);
    dbDelta($sql_history);
    
    // Add version option
    add_option('spu_version', SPU_VERSION);
    
    // Flush rewrite rules
    flush_rewrite_rules();
}
register_activation_hook(__FILE__, 'spu_activate_plugin');

/**
 * Plugin deactivation hook
 */
function spu_deactivate_plugin() {
    flush_rewrite_rules();
}
register_deactivation_hook(__FILE__, 'spu_deactivate_plugin');

/**
 * Initialize plugin
 */
function spu_init() {
    // Load text domain
    load_plugin_textdomain('simple-pairup', false, dirname(plugin_basename(__FILE__)) . '/languages');
    
    // Add custom rewrite endpoints
    add_rewrite_endpoint('mypage', EP_ROOT);
}
add_action('init', 'spu_init');

/**
 * Enqueue scripts and styles
 */
function spu_enqueue_scripts() {
    // Enqueue CSS
    wp_enqueue_style('spu-style', SPU_PLUGIN_URL . 'assets/css/style.css', array(), SPU_VERSION);
    
    // Enqueue JS
    wp_enqueue_script('spu-script', SPU_PLUGIN_URL . 'assets/js/script.js', array('jquery'), SPU_VERSION, true);
    
    // Localize script
    wp_localize_script('spu-script', 'spuAjax', array(
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('spu_nonce'),
        'user_id' => get_current_user_id(),
        'messages' => array(
            'post_creating' => __('投稿を作成中...', 'simple-pairup'),
            'post_created' => __('投稿を作成しました！', 'simple-pairup'),
            'post_error' => __('投稿の作成に失敗しました。', 'simple-pairup')
        )
    ));
}
add_action('wp_enqueue_scripts', 'spu_enqueue_scripts');

/**
 * Register custom user meta fields
 */
function spu_add_user_meta_fields($user) {
    if (!current_user_can('edit_user', $user->ID)) {
        return;
    }
    ?>
    <h3><?php _e('Simple PairUp Profile', 'simple-pairup'); ?></h3>
    <table class="form-table">
        <tr>
            <th><label for="spu_bio"><?php _e('Bio', 'simple-pairup'); ?></label></th>
            <td>
                <textarea name="spu_bio" id="spu_bio" rows="5" cols="30" class="regular-text"><?php echo esc_attr(get_user_meta($user->ID, 'spu_bio', true)); ?></textarea>
                <p class="description"><?php _e('あなたの自己紹介を入力してください。', 'simple-pairup'); ?></p>
            </td>
        </tr>
        <tr>
            <th><label for="spu_location"><?php _e('Location', 'simple-pairup'); ?></label></th>
            <td>
                <input type="text" name="spu_location" id="spu_location" value="<?php echo esc_attr(get_user_meta($user->ID, 'spu_location', true)); ?>" class="regular-text" />
            </td>
        </tr>
        <tr>
            <th><label for="spu_website"><?php _e('Website', 'simple-pairup'); ?></label></th>
            <td>
                <input type="url" name="spu_website" id="spu_website" value="<?php echo esc_attr(get_user_meta($user->ID, 'spu_website', true)); ?>" class="regular-text" />
            </td>
        </tr>
    </table>
    <?php
}
add_action('show_user_profile', 'spu_add_user_meta_fields');
add_action('edit_user_profile', 'spu_add_user_meta_fields');

/**
 * Save custom user meta fields
 */
function spu_save_user_meta_fields($user_id) {
    if (!current_user_can('edit_user', $user_id)) {
        return false;
    }
    
    if (isset($_POST['spu_bio'])) {
        update_user_meta($user_id, 'spu_bio', sanitize_textarea_field($_POST['spu_bio']));
    }
    if (isset($_POST['spu_location'])) {
        update_user_meta($user_id, 'spu_location', sanitize_text_field($_POST['spu_location']));
    }
    if (isset($_POST['spu_website'])) {
        update_user_meta($user_id, 'spu_website', esc_url_raw($_POST['spu_website']));
    }
}
add_action('personal_options_update', 'spu_save_user_meta_fields');
add_action('edit_user_profile_update', 'spu_save_user_meta_fields');

// ==================== FOLLOW FUNCTIONALITY ====================

/**
 * Ajax handler for follow/unfollow
 */
function spu_ajax_follow_user() {
    check_ajax_referer('spu_nonce', 'nonce');
    
    if (!is_user_logged_in()) {
        wp_send_json_error(array('message' => __('ログインが必要です。', 'simple-pairup')));
    }
    
    $follower_id = get_current_user_id();
    $following_id = intval($_POST['user_id']);
    
    if ($follower_id === $following_id) {
        wp_send_json_error(array('message' => __('自分自身をフォローすることはできません。', 'simple-pairup')));
    }
    
    global $wpdb;
    $table = $wpdb->prefix . 'spu_follows';
    
    // Check if already following
    $exists = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $table WHERE follower_id = %d AND following_id = %d",
        $follower_id, $following_id
    ));
    
    if ($exists) {
        // Unfollow
        $wpdb->delete($table, array(
            'follower_id' => $follower_id,
            'following_id' => $following_id
        ));
        wp_send_json_success(array(
            'action' => 'unfollowed',
            'message' => __('フォローを解除しました。', 'simple-pairup')
        ));
    } else {
        // Follow
        $wpdb->insert($table, array(
            'follower_id' => $follower_id,
            'following_id' => $following_id,
            'created_at' => current_time('mysql')
        ));
        wp_send_json_success(array(
            'action' => 'followed',
            'message' => __('フォローしました。', 'simple-pairup')
        ));
    }
}
add_action('wp_ajax_spu_follow_user', 'spu_ajax_follow_user');

/**
 * Check if user is following another user
 */
function spu_is_following($follower_id, $following_id) {
    global $wpdb;
    $table = $wpdb->prefix . 'spu_follows';
    
    $count = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $table WHERE follower_id = %d AND following_id = %d",
        $follower_id, $following_id
    ));
    
    return $count > 0;
}

/**
 * Get followers count
 */
function spu_get_followers_count($user_id) {
    global $wpdb;
    $table = $wpdb->prefix . 'spu_follows';
    
    return $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $table WHERE following_id = %d",
        $user_id
    ));
}

/**
 * Get following count
 */
function spu_get_following_count($user_id) {
    global $wpdb;
    $table = $wpdb->prefix . 'spu_follows';
    
    return $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $table WHERE follower_id = %d",
        $user_id
    ));
}

/**
 * Get following user IDs
 */
function spu_get_following_ids($user_id) {
    global $wpdb;
    $table = $wpdb->prefix . 'spu_follows';
    
    $results = $wpdb->get_col($wpdb->prepare(
        "SELECT following_id FROM $table WHERE follower_id = %d",
        $user_id
    ));
    
    return $results ? $results : array();
}

// ==================== POST CREATION FUNCTIONALITY ====================

/**
 * Ajax handler for creating a new post
 */
function spu_ajax_create_post() {
    check_ajax_referer('spu_nonce', 'nonce');
    
    if (!is_user_logged_in()) {
        wp_send_json_error(array('message' => __('ログインが必要です。', 'simple-pairup')));
    }
    
    $title = isset($_POST['title']) ? sanitize_text_field($_POST['title']) : '';
    $content = isset($_POST['content']) ? wp_kses_post($_POST['content']) : '';
    
    if (empty($title) || empty($content)) {
        wp_send_json_error(array('message' => __('タイトルと本文を入力してください。', 'simple-pairup')));
    }
    
    $post_data = array(
        'post_title' => $title,
        'post_content' => $content,
        'post_status' => 'publish',
        'post_author' => get_current_user_id(),
        'post_type' => 'post'
    );
    
    $post_id = wp_insert_post($post_data);
    
    if (is_wp_error($post_id)) {
        wp_send_json_error(array('message' => $post_id->get_error_message()));
    }
    
    wp_send_json_success(array(
        'message' => __('投稿を作成しました！', 'simple-pairup'),
        'post_id' => $post_id,
        'post_url' => get_permalink($post_id)
    ));
}
add_action('wp_ajax_spu_create_post', 'spu_ajax_create_post');

// ==================== LIKE FUNCTIONALITY ====================

/**
 * Ajax handler for like/unlike post
 */
function spu_ajax_like_post() {
    check_ajax_referer('spu_nonce', 'nonce');
    
    if (!is_user_logged_in()) {
        wp_send_json_error(array('message' => __('ログインが必要です。', 'simple-pairup')));
    }
    
    $user_id = get_current_user_id();
    $post_id = intval($_POST['post_id']);
    
    global $wpdb;
    $table = $wpdb->prefix . 'spu_likes';
    
    // Check if already liked
    $exists = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $table WHERE user_id = %d AND post_id = %d",
        $user_id, $post_id
    ));
    
    if ($exists) {
        // Unlike
        $wpdb->delete($table, array(
            'user_id' => $user_id,
            'post_id' => $post_id
        ));
        $likes_count = spu_get_likes_count($post_id);
        wp_send_json_success(array(
            'action' => 'unliked',
            'likes_count' => $likes_count,
            'message' => __('いいねを解除しました。', 'simple-pairup')
        ));
    } else {
        // Like
        $wpdb->insert($table, array(
            'user_id' => $user_id,
            'post_id' => $post_id,
            'created_at' => current_time('mysql')
        ));
        $likes_count = spu_get_likes_count($post_id);
        wp_send_json_success(array(
            'action' => 'liked',
            'likes_count' => $likes_count,
            'message' => __('いいねしました。', 'simple-pairup')
        ));
    }
}
add_action('wp_ajax_spu_like_post', 'spu_ajax_like_post');

/**
 * Check if user liked a post
 */
function spu_user_liked_post($user_id, $post_id) {
    global $wpdb;
    $table = $wpdb->prefix . 'spu_likes';
    
    $count = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $table WHERE user_id = %d AND post_id = %d",
        $user_id, $post_id
    ));
    
    return $count > 0;
}

/**
 * Get likes count for a post
 */
function spu_get_likes_count($post_id) {
    global $wpdb;
    $table = $wpdb->prefix . 'spu_likes';
    
    return $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $table WHERE post_id = %d",
        $post_id
    ));
}

/**
 * Get user's liked posts
 */
function spu_get_user_liked_posts($user_id, $limit = 10, $offset = 0) {
    global $wpdb;
    $table = $wpdb->prefix . 'spu_likes';
    
    $results = $wpdb->get_results($wpdb->prepare(
        "SELECT post_id, created_at FROM $table WHERE user_id = %d ORDER BY created_at DESC LIMIT %d OFFSET %d",
        $user_id, $limit, $offset
    ));
    
    return $results;
}

// ==================== VIEW HISTORY FUNCTIONALITY ====================

/**
 * Track post view
 */
function spu_track_post_view() {
    if (!is_singular() || !is_user_logged_in()) {
        return;
    }
    
    $user_id = get_current_user_id();
    $post_id = get_the_ID();
    
    global $wpdb;
    $table = $wpdb->prefix . 'spu_view_history';
    
    // Check if already exists
    $exists = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $table WHERE user_id = %d AND post_id = %d",
        $user_id, $post_id
    ));
    
    if ($exists) {
        // Update viewed_at
        $wpdb->update(
            $table,
            array('viewed_at' => current_time('mysql')),
            array('user_id' => $user_id, 'post_id' => $post_id)
        );
    } else {
        // Insert new record
        $wpdb->insert($table, array(
            'user_id' => $user_id,
            'post_id' => $post_id,
            'viewed_at' => current_time('mysql')
        ));
    }
}
add_action('wp_head', 'spu_track_post_view');

/**
 * Get user's view history
 */
function spu_get_user_view_history($user_id, $limit = 10, $offset = 0) {
    global $wpdb;
    $table = $wpdb->prefix . 'spu_view_history';
    
    $results = $wpdb->get_results($wpdb->prepare(
        "SELECT post_id, viewed_at FROM $table WHERE user_id = %d ORDER BY viewed_at DESC LIMIT %d OFFSET %d",
        $user_id, $limit, $offset
    ));
    
    return $results;
}

// ==================== SHORTCODES ====================

/**
 * Shortcode: Timeline - Display posts from followed users
 */
function spu_timeline_shortcode($atts) {
    if (!is_user_logged_in()) {
        return '<p>' . __('タイムラインを表示するにはログインしてください。', 'simple-pairup') . '</p>';
    }
    
    $atts = shortcode_atts(array(
        'posts_per_page' => 10,
    ), $atts);
    
    $current_user_id = get_current_user_id();
    $following_ids = spu_get_following_ids($current_user_id);
    
    if (empty($following_ids)) {
        return '<p>' . __('まだ誰もフォローしていません。', 'simple-pairup') . '</p>';
    }
    
    $paged = get_query_var('paged') ? get_query_var('paged') : 1;
    
    $args = array(
        'author__in' => $following_ids,
        'posts_per_page' => intval($atts['posts_per_page']),
        'paged' => $paged,
        'post_status' => 'publish',
        'orderby' => 'date',
        'order' => 'DESC'
    );
    
    $query = new WP_Query($args);
    
    ob_start();
    ?>
    <div class="spu-timeline">
        <h2><?php _e('タイムライン', 'simple-pairup'); ?></h2>
        <?php if ($query->have_posts()) : ?>
            <div class="spu-posts-list">
                <?php while ($query->have_posts()) : $query->the_post(); ?>
                    <article class="spu-post-item">
                        <div class="spu-post-header">
                            <div class="spu-author-info">
                                <?php echo get_avatar(get_the_author_meta('ID'), 40); ?>
                                <span class="spu-author-name"><?php the_author(); ?></span>
                            </div>
                            <span class="spu-post-date"><?php echo get_the_date(); ?></span>
                        </div>
                        <h3 class="spu-post-title">
                            <a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
                        </h3>
                        <div class="spu-post-excerpt">
                            <?php the_excerpt(); ?>
                        </div>
                        <div class="spu-post-footer">
                            <?php
                            $likes_count = spu_get_likes_count(get_the_ID());
                            $is_liked = spu_user_liked_post($current_user_id, get_the_ID());
                            ?>
                            <button class="spu-like-btn <?php echo $is_liked ? 'liked' : ''; ?>" data-post-id="<?php echo get_the_ID(); ?>">
                                <span class="spu-like-icon">❤</span>
                                <span class="spu-like-count"><?php echo $likes_count; ?></span>
                            </button>
                        </div>
                    </article>
                <?php endwhile; ?>
            </div>
            
            <div class="spu-pagination">
                <?php
                echo paginate_links(array(
                    'total' => $query->max_num_pages,
                    'current' => $paged
                ));
                ?>
            </div>
        <?php else : ?>
            <p><?php _e('投稿がありません。', 'simple-pairup'); ?></p>
        <?php endif; ?>
    </div>
    <?php
    wp_reset_postdata();
    return ob_get_clean();
}
add_shortcode('spu_timeline', 'spu_timeline_shortcode');

/**
 * Shortcode: My Page
 */
function spu_mypage_shortcode($atts) {
    if (!is_user_logged_in()) {
        return '<p>' . __('マイページを表示するにはログインしてください。', 'simple-pairup') . '</p>';
    }
    
    $current_user = wp_get_current_user();
    $user_id = $current_user->ID;
    
    // Get tab from query var
    $tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'profile';
    
    ob_start();
    ?>
    <div class="spu-mypage">
        <div class="spu-mypage-header">
            <div class="spu-profile-avatar">
                <?php echo get_avatar($user_id, 100); ?>
            </div>
            <div class="spu-profile-info">
                <h2><?php echo esc_html($current_user->display_name); ?></h2>
                <div class="spu-profile-stats">
                    <span><?php echo spu_get_followers_count($user_id); ?> フォロワー</span>
                    <span><?php echo spu_get_following_count($user_id); ?> フォロー中</span>
                </div>
            </div>
        </div>
        
        <div class="spu-mypage-tabs">
            <a href="?tab=profile" class="spu-tab <?php echo $tab === 'profile' ? 'active' : ''; ?>">
                <?php _e('プロフィール編集', 'simple-pairup'); ?>
            </a>
            <a href="?tab=create" class="spu-tab <?php echo $tab === 'create' ? 'active' : ''; ?>">
                <?php _e('投稿を作成', 'simple-pairup'); ?>
            </a>
            <a href="?tab=my-posts" class="spu-tab <?php echo $tab === 'my-posts' ? 'active' : ''; ?>">
                <?php _e('自分の投稿', 'simple-pairup'); ?>
            </a>
            <a href="?tab=likes" class="spu-tab <?php echo $tab === 'likes' ? 'active' : ''; ?>">
                <?php _e('いいねした記事', 'simple-pairup'); ?>
            </a>
            <a href="?tab=history" class="spu-tab <?php echo $tab === 'history' ? 'active' : ''; ?>">
                <?php _e('閲覧履歴', 'simple-pairup'); ?>
            </a>
        </div>
        
        <div class="spu-mypage-content">
            <?php if ($tab === 'profile') : ?>
                <div class="spu-profile-edit">
                    <h3><?php _e('プロフィール編集', 'simple-pairup'); ?></h3>
                    <form method="post" action="">
                        <?php wp_nonce_field('spu_update_profile', 'spu_profile_nonce'); ?>
                        
                        <p>
                            <label for="display_name"><?php _e('表示名', 'simple-pairup'); ?></label>
                            <input type="text" name="display_name" id="display_name" value="<?php echo esc_attr($current_user->display_name); ?>" class="regular-text" required />
                        </p>
                        
                        <p>
                            <label for="user_email"><?php _e('メールアドレス', 'simple-pairup'); ?></label>
                            <input type="email" name="user_email" id="user_email" value="<?php echo esc_attr($current_user->user_email); ?>" class="regular-text" required />
                        </p>
                        
                        <p>
                            <label for="spu_bio"><?php _e('自己紹介', 'simple-pairup'); ?></label>
                            <textarea name="spu_bio" id="spu_bio" rows="5" class="large-text"><?php echo esc_textarea(get_user_meta($user_id, 'spu_bio', true)); ?></textarea>
                        </p>
                        
                        <p>
                            <label for="spu_location"><?php _e('場所', 'simple-pairup'); ?></label>
                            <input type="text" name="spu_location" id="spu_location" value="<?php echo esc_attr(get_user_meta($user_id, 'spu_location', true)); ?>" class="regular-text" />
                        </p>
                        
                        <p>
                            <label for="spu_website"><?php _e('ウェブサイト', 'simple-pairup'); ?></label>
                            <input type="url" name="spu_website" id="spu_website" value="<?php echo esc_attr(get_user_meta($user_id, 'spu_website', true)); ?>" class="regular-text" />
                        </p>
                        
                        <p>
                            <input type="submit" name="spu_update_profile" value="<?php _e('更新する', 'simple-pairup'); ?>" class="button button-primary" />
                        </p>
                    </form>
                </div>
            
            <?php elseif ($tab === 'create') : ?>
                <div class="spu-create-post">
                    <h3><?php _e('新しい投稿を作成', 'simple-pairup'); ?></h3>
                    <form id="spu-create-post-form" method="post">
                        <div class="spu-form-message"></div>
                        
                        <p>
                            <label for="post_title"><?php _e('タイトル', 'simple-pairup'); ?> <span class="required">*</span></label>
                            <input type="text" name="post_title" id="post_title" class="large-text" required />
                        </p>
                        
                        <p>
                            <label for="post_content"><?php _e('本文', 'simple-pairup'); ?> <span class="required">*</span></label>
                            <?php
                            wp_editor('', 'post_content', array(
                                'textarea_name' => 'post_content',
                                'textarea_rows' => 10,
                                'media_buttons' => true,
                                'teeny' => false,
                                'tinymce' => true
                            ));
                            ?>
                        </p>
                        
                        <p>
                            <button type="submit" class="button button-primary spu-submit-post">
                                <?php _e('投稿する', 'simple-pairup'); ?>
                            </button>
                        </p>
                    </form>
                </div>
            
            <?php elseif ($tab === 'my-posts') : ?>
                <div class="spu-my-posts">
                    <h3><?php _e('自分の投稿', 'simple-pairup'); ?></h3>
                    <?php
                    $my_posts_query = new WP_Query(array(
                        'author' => $user_id,
                        'posts_per_page' => 20,
                        'post_status' => 'publish',
                        'orderby' => 'date',
                        'order' => 'DESC'
                    ));
                    
                    if ($my_posts_query->have_posts()) :
                    ?>
                        <div class="spu-posts-list">
                            <?php while ($my_posts_query->have_posts()) : $my_posts_query->the_post(); ?>
                                <article class="spu-post-item">
                                    <div class="spu-post-header">
                                        <span class="spu-post-date"><?php echo get_the_date(); ?></span>
                                        <span class="spu-post-status"><?php echo get_post_status(); ?></span>
                                    </div>
                                    <h4 class="spu-post-title">
                                        <a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
                                    </h4>
                                    <div class="spu-post-excerpt">
                                        <?php the_excerpt(); ?>
                                    </div>
                                    <div class="spu-post-meta">
                                        <span><?php echo spu_get_likes_count(get_the_ID()); ?> いいね</span>
                                        <a href="<?php echo get_edit_post_link(); ?>"><?php _e('編集', 'simple-pairup'); ?></a>
                                    </div>
                                </article>
                            <?php endwhile; ?>
                        </div>
                    <?php
                        wp_reset_postdata();
                    else :
                    ?>
                        <p><?php _e('まだ投稿がありません。', 'simple-pairup'); ?></p>
                    <?php endif; ?>
                </div>
            
            <?php elseif ($tab === 'likes') : ?>
                <div class="spu-liked-posts">
                    <h3><?php _e('いいねした記事', 'simple-pairup'); ?></h3>
                    <?php
                    $liked_posts = spu_get_user_liked_posts($user_id, 20);
                    if (!empty($liked_posts)) :
                        $post_ids = array_column($liked_posts, 'post_id');
                        $posts_query = new WP_Query(array(
                            'post__in' => $post_ids,
                            'orderby' => 'post__in',
                            'posts_per_page' => -1
                        ));
                        
                        if ($posts_query->have_posts()) :
                    ?>
                        <div class="spu-posts-list">
                            <?php while ($posts_query->have_posts()) : $posts_query->the_post(); ?>
                                <article class="spu-post-item">
                                    <div class="spu-post-header">
                                        <div class="spu-author-info">
                                            <?php echo get_avatar(get_the_author_meta('ID'), 40); ?>
                                            <span class="spu-author-name"><?php the_author(); ?></span>
                                        </div>
                                        <span class="spu-post-date"><?php echo get_the_date(); ?></span>
                                    </div>
                                    <h4 class="spu-post-title">
                                        <a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
                                    </h4>
                                    <div class="spu-post-excerpt">
                                        <?php the_excerpt(); ?>
                                    </div>
                                </article>
                            <?php endwhile; ?>
                        </div>
                    <?php
                        endif;
                        wp_reset_postdata();
                    else :
                    ?>
                        <p><?php _e('いいねした記事がありません。', 'simple-pairup'); ?></p>
                    <?php endif; ?>
                </div>
            
            <?php elseif ($tab === 'history') : ?>
                <div class="spu-view-history">
                    <h3><?php _e('閲覧履歴', 'simple-pairup'); ?></h3>
                    <?php
                    $view_history = spu_get_user_view_history($user_id, 20);
                    if (!empty($view_history)) :
                        $post_ids = array_column($view_history, 'post_id');
                        $posts_query = new WP_Query(array(
                            'post__in' => $post_ids,
                            'orderby' => 'post__in',
                            'posts_per_page' => -1
                        ));
                        
                        if ($posts_query->have_posts()) :
                    ?>
                        <div class="spu-posts-list">
                            <?php while ($posts_query->have_posts()) : $posts_query->the_post(); ?>
                                <article class="spu-post-item">
                                    <div class="spu-post-header">
                                        <div class="spu-author-info">
                                            <?php echo get_avatar(get_the_author_meta('ID'), 40); ?>
                                            <span class="spu-author-name"><?php the_author(); ?></span>
                                        </div>
                                        <span class="spu-post-date"><?php echo get_the_date(); ?></span>
                                    </div>
                                    <h4 class="spu-post-title">
                                        <a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
                                    </h4>
                                    <div class="spu-post-excerpt">
                                        <?php the_excerpt(); ?>
                                    </div>
                                </article>
                            <?php endwhile; ?>
                        </div>
                    <?php
                        endif;
                        wp_reset_postdata();
                    else :
                    ?>
                        <p><?php _e('閲覧履歴がありません。', 'simple-pairup'); ?></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode('spu_mypage', 'spu_mypage_shortcode');

/**
 * Handle profile update
 */
function spu_handle_profile_update() {
    if (!isset($_POST['spu_update_profile']) || !is_user_logged_in()) {
        return;
    }
    
    if (!isset($_POST['spu_profile_nonce']) || !wp_verify_nonce($_POST['spu_profile_nonce'], 'spu_update_profile')) {
        return;
    }
    
    $user_id = get_current_user_id();
    
    // Update user data
    $user_data = array(
        'ID' => $user_id,
        'display_name' => sanitize_text_field($_POST['display_name']),
        'user_email' => sanitize_email($_POST['user_email'])
    );
    wp_update_user($user_data);
    
    // Update user meta
    update_user_meta($user_id, 'spu_bio', sanitize_textarea_field($_POST['spu_bio']));
    update_user_meta($user_id, 'spu_location', sanitize_text_field($_POST['spu_location']));
    update_user_meta($user_id, 'spu_website', esc_url_raw($_POST['spu_website']));
    
    // Redirect with success message
    wp_redirect(add_query_arg(array('updated' => 'true', 'tab' => 'profile'), wp_get_referer()));
    exit;
}
add_action('init', 'spu_handle_profile_update');

/**
 * Shortcode: Follow button
 */
function spu_follow_button_shortcode($atts) {
    $atts = shortcode_atts(array(
        'user_id' => 0,
    ), $atts);
    
    if (!is_user_logged_in()) {
        return '<p>' . __('フォローするにはログインしてください。', 'simple-pairup') . '</p>';
    }
    
    $user_id = intval($atts['user_id']);
    if ($user_id === 0) {
        return '';
    }
    
    $current_user_id = get_current_user_id();
    if ($current_user_id === $user_id) {
        return '';
    }
    
    $is_following = spu_is_following($current_user_id, $user_id);
    
    ob_start();
    ?>
    <button class="spu-follow-btn <?php echo $is_following ? 'following' : ''; ?>" data-user-id="<?php echo $user_id; ?>">
        <span class="spu-follow-text"><?php echo $is_following ? __('フォロー中', 'simple-pairup') : __('フォローする', 'simple-pairup'); ?></span>
    </button>
    <?php
    return ob_get_clean();
}
add_shortcode('spu_follow_button', 'spu_follow_button_shortcode');

/**
 * Shortcode: Login form
 */
function spu_login_form_shortcode($atts) {
    if (is_user_logged_in()) {
        return '<p>' . sprintf(__('すでにログイン済みです。 <a href="%s">マイページへ</a>', 'simple-pairup'), home_url('/mypage/')) . '</p>';
    }
    
    ob_start();
    ?>
    <div class="spu-login-form">
        <h2><?php _e('ログイン', 'simple-pairup'); ?></h2>
        <?php
        wp_login_form(array(
            'redirect' => home_url('/mypage/'),
            'label_username' => __('ユーザー名またはメールアドレス', 'simple-pairup'),
            'label_password' => __('パスワード', 'simple-pairup'),
            'label_remember' => __('ログイン状態を保持', 'simple-pairup'),
            'label_log_in' => __('ログイン', 'simple-pairup'),
        ));
        ?>
        <p class="spu-register-link">
            <?php printf(__('アカウントをお持ちでない方は<a href="%s">こちら</a>から登録', 'simple-pairup'), home_url('/register/')); ?>
        </p>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode('spu_login_form', 'spu_login_form_shortcode');

/**
 * Shortcode: Registration form
 */
function spu_register_form_shortcode($atts) {
    if (is_user_logged_in()) {
        return '<p>' . sprintf(__('すでにログイン済みです。 <a href="%s">マイページへ</a>', 'simple-pairup'), home_url('/mypage/')) . '</p>';
    }
    
    if (!get_option('users_can_register')) {
        return '<p>' . __('現在、新規登録は受け付けておりません。', 'simple-pairup') . '</p>';
    }
    
    ob_start();
    ?>
    <div class="spu-register-form">
        <h2><?php _e('新規登録', 'simple-pairup'); ?></h2>
        <form method="post" action="">
            <?php wp_nonce_field('spu_register', 'spu_register_nonce'); ?>
            
            <p>
                <label for="spu_username"><?php _e('ユーザー名', 'simple-pairup'); ?> <span class="required">*</span></label>
                <input type="text" name="spu_username" id="spu_username" required />
            </p>
            
            <p>
                <label for="spu_email"><?php _e('メールアドレス', 'simple-pairup'); ?> <span class="required">*</span></label>
                <input type="email" name="spu_email" id="spu_email" required />
            </p>
            
            <p>
                <label for="spu_password"><?php _e('パスワード', 'simple-pairup'); ?> <span class="required">*</span></label>
                <input type="password" name="spu_password" id="spu_password" required />
            </p>
            
            <p>
                <label for="spu_password_confirm"><?php _e('パスワード（確認）', 'simple-pairup'); ?> <span class="required">*</span></label>
                <input type="password" name="spu_password_confirm" id="spu_password_confirm" required />
            </p>
            
            <p>
                <input type="submit" name="spu_register_submit" value="<?php _e('登録する', 'simple-pairup'); ?>" class="button button-primary" />
            </p>
        </form>
        <p class="spu-login-link">
            <?php printf(__('すでにアカウントをお持ちの方は<a href="%s">こちら</a>からログイン', 'simple-pairup'), home_url('/login/')); ?>
        </p>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode('spu_register_form', 'spu_register_form_shortcode');

/**
 * Shortcode: Create post form
 */
function spu_create_post_form_shortcode($atts) {
    if (!is_user_logged_in()) {
        return '<p>' . __('投稿を作成するにはログインしてください。', 'simple-pairup') . '</p>';
    }
    
    ob_start();
    ?>
    <div class="spu-create-post">
        <h3><?php _e('新しい投稿を作成', 'simple-pairup'); ?></h3>
        <form id="spu-create-post-form" method="post">
            <div class="spu-form-message"></div>
            
            <p>
                <label for="post_title"><?php _e('タイトル', 'simple-pairup'); ?> <span class="required">*</span></label>
                <input type="text" name="post_title" id="post_title" class="large-text" required />
            </p>
            
            <p>
                <label for="post_content"><?php _e('本文', 'simple-pairup'); ?> <span class="required">*</span></label>
                <?php
                wp_editor('', 'post_content', array(
                    'textarea_name' => 'post_content',
                    'textarea_rows' => 10,
                    'media_buttons' => true,
                    'teeny' => false,
                    'tinymce' => true
                ));
                ?>
            </p>
            
            <p>
                <button type="submit" class="button button-primary spu-submit-post">
                    <?php _e('投稿する', 'simple-pairup'); ?>
                </button>
            </p>
        </form>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode('spu_create_post', 'spu_create_post_form_shortcode');

/**
 * Handle user registration
 */
function spu_handle_registration() {
    if (!isset($_POST['spu_register_submit'])) {
        return;
    }
    
    if (!isset($_POST['spu_register_nonce']) || !wp_verify_nonce($_POST['spu_register_nonce'], 'spu_register')) {
        return;
    }
    
    $username = sanitize_user($_POST['spu_username']);
    $email = sanitize_email($_POST['spu_email']);
    $password = $_POST['spu_password'];
    $password_confirm = $_POST['spu_password_confirm'];
    
    // Validation
    $errors = array();
    
    if (empty($username) || empty($email) || empty($password)) {
        $errors[] = __('すべての必須項目を入力してください。', 'simple-pairup');
    }
    
    if ($password !== $password_confirm) {
        $errors[] = __('パスワードが一致しません。', 'simple-pairup');
    }
    
    if (username_exists($username)) {
        $errors[] = __('このユーザー名はすでに使用されています。', 'simple-pairup');
    }
    
    if (email_exists($email)) {
        $errors[] = __('このメールアドレスはすでに使用されています。', 'simple-pairup');
    }
    
    if (!is_email($email)) {
        $errors[] = __('有効なメールアドレスを入力してください。', 'simple-pairup');
    }
    
    if (!empty($errors)) {
        foreach ($errors as $error) {
            echo '<div class="spu-error">' . esc_html($error) . '</div>';
        }
        return;
    }
    
    // Create user
    $user_id = wp_create_user($username, $password, $email);
    
    if (is_wp_error($user_id)) {
        echo '<div class="spu-error">' . $user_id->get_error_message() . '</div>';
        return;
    }
    
    // Log in user
    wp_set_current_user($user_id);
    wp_set_auth_cookie($user_id);
    
    // Redirect to mypage
    wp_redirect(home_url('/mypage/'));
    exit;
}
add_action('init', 'spu_handle_registration');

/**
 * Display like button in post content
 */
function spu_add_like_button_to_content($content) {
    if (!is_singular() || !is_user_logged_in()) {
        return $content;
    }
    
    $post_id = get_the_ID();
    $user_id = get_current_user_id();
    $likes_count = spu_get_likes_count($post_id);
    $is_liked = spu_user_liked_post($user_id, $post_id);
    
    $like_button = '<div class="spu-post-likes">';
    $like_button .= '<button class="spu-like-btn ' . ($is_liked ? 'liked' : '') . '" data-post-id="' . $post_id . '">';
    $like_button .= '<span class="spu-like-icon">❤</span>';
    $like_button .= '<span class="spu-like-count">' . $likes_count . '</span>';
    $like_button .= '</button>';
    $like_button .= '</div>';
    
    return $content . $like_button;
}
add_filter('the_content', 'spu_add_like_button_to_content');

/**
 * Shortcode: User List - Display all users (improved design)
 */
function spu_user_list_shortcode($atts) {
    $users = get_users(array('fields' => 'all'));
    ob_start();
    ?>
    <div class="spu-user-list">
        <h2 style="text-align:center; margin-bottom:32px; font-size:2rem; color:#1da1f2;">ユーザー一覧</h2>
        <div class="spu-users-grid">
            <?php foreach ($users as $user) : ?>
                <div class="spu-user-card">
                    <div class="spu-user-avatar">
                        <?php echo get_avatar($user->ID, 80, '', '', array('class' => 'spu-avatar-img')); ?>
                    </div>
                    <div class="spu-user-info">
                        <div class="spu-user-name" style="font-weight:700; font-size:1.1rem; color:#333; margin-bottom:4px;">
                            <?php echo esc_html($user->display_name); ?>
                        </div>
                        <div class="spu-user-bio" style="font-size:0.95rem; color:#555; margin-bottom:8px;">
                            <?php echo esc_html(get_user_meta($user->ID, 'spu_bio', true)); ?>
                        </div>
                    </div>
                    <div class="spu-user-actions" style="margin-top:12px; display:flex; gap:10px; justify-content:center;">
                        <?php echo do_shortcode('[spu_follow_button user_id="' . $user->ID . '"]'); ?>
                        <a href="<?php echo home_url('/?author=' . $user->ID); ?>" class="spu-user-posts-link" style="background:#1da1f2; color:#fff; padding:6px 16px; border-radius:16px; text-decoration:none; font-size:0.95rem; font-weight:600; transition:background 0.2s;">投稿一覧</a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <style>
    .spu-users-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 32px;
        margin: 0 auto;
        max-width: 1000px;
    }
    .spu-user-card {
        background: #fff;
        border: 1px solid #e1e8ed;
        border-radius: 16px;
        box-shadow: 0 2px 8px rgba(30,161,242,0.07);
        padding: 32px 20px 20px 20px;
        display: flex;
        flex-direction: column;
        align-items: center;
        transition: box-shadow 0.2s;
        position: relative;
    }
    .spu-user-card:hover {
        box-shadow: 0 4px 16px rgba(30,161,242,0.15);
    }
    .spu-user-avatar {
        margin-bottom: 12px;
    }
    .spu-avatar-img {
        border-radius: 50%;
        border: 3px solid #1da1f2;
        box-shadow: 0 2px 8px rgba(30,161,242,0.10);
        width: 80px;
        height: 80px;
        object-fit: cover;
    }
    .spu-user-name {
        margin-bottom: 2px;
    }
    .spu-user-bio {
        min-height: 32px;
        text-align: center;
    }
    .spu-user-actions .spu-follow-btn {
        min-width: 90px;
    }
    @media (max-width: 600px) {
        .spu-users-grid {
            grid-template-columns: 1fr;
            gap: 20px;
        }
        .spu-user-card {
            padding: 24px 10px 16px 10px;
        }
    }
    </style>
    <?php
    return ob_get_clean();
}
add_shortcode('spu_user_list', 'spu_user_list_shortcode');

/**
 * Shortcode: All Posts - Display all posts except followed users
 */
function spu_all_posts_shortcode($atts) {
    if (!is_user_logged_in()) {
        return '<p>' . __('投稿一覧を表示するにはログインしてください。', 'simple-pairup') . '</p>';
    }
    $atts = shortcode_atts(array('posts_per_page' => 10), $atts);
    $current_user_id = get_current_user_id();
    $following_ids = spu_get_following_ids($current_user_id);
    $paged = get_query_var('paged') ? get_query_var('paged') : 1;
    $args = array(
        'posts_per_page' => intval($atts['posts_per_page']),
        'paged' => $paged,
        'post_status' => 'publish',
        'orderby' => 'date',
        'order' => 'DESC',
        'author__not_in' => $following_ids ? $following_ids : array(),
    );
    $query = new WP_Query($args);
    ob_start();
    ?>
    <div class="spu-all-posts">
        <h2><?php _e('全ての投稿一覧', 'simple-pairup'); ?></h2>
        <?php if ($query->have_posts()) : ?>
            <div class="spu-posts-list">
                <?php while ($query->have_posts()) : $query->the_post(); ?>
                    <article class="spu-post-item">
                        <div class="spu-post-header">
                            <div class="spu-author-info">
                                <?php echo get_avatar(get_the_author_meta('ID'), 40); ?>
                                <span class="spu-author-name"><?php the_author(); ?></span>
                            </div>
                            <span class="spu-post-date"><?php echo get_the_date(); ?></span>
                        </div>
                        <h3 class="spu-post-title">
                            <a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
                        </h3>
                        <div class="spu-post-excerpt">
                            <?php the_excerpt(); ?>
                        </div>
                        <div class="spu-post-footer">
                            <?php
                            $likes_count = spu_get_likes_count(get_the_ID());
                            $is_liked = spu_user_liked_post($current_user_id, get_the_ID());
                            ?>
                            <button class="spu-like-btn <?php echo $is_liked ? 'liked' : ''; ?>" data-post-id="<?php echo get_the_ID(); ?>">
                                <span class="spu-like-icon">❤</span>
                                <span class="spu-like-count"><?php echo $likes_count; ?></span>
                            </button>
                        </div>
                    </article>
                <?php endwhile; ?>
            </div>
            <div class="spu-pagination">
                <?php
                echo paginate_links(array(
                    'total' => $query->max_num_pages,
                    'current' => $paged
                ));
                ?>
            </div>
        <?php else : ?>
            <p><?php _e('投稿がありません。', 'simple-pairup'); ?></p>
        <?php endif; ?>
    </div>
    <?php
    wp_reset_postdata();
    return ob_get_clean();
}
add_shortcode('spu_all_posts', 'spu_all_posts_shortcode');
