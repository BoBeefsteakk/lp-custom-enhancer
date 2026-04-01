<?php
/**
 * Plugin Name:       LearnPress Custom Enhancer
 * Plugin URI:        https://github.com/yourrepo/lp-custom-enhancer
 * Description:       Tăng cường LearnPress với thanh thông báo học viên, shortcode thống kê khóa học, và custom CSS nút Enroll/Finish.
 * Version:           1.0.0
 * Author:            Sinh Vien
 * Author URI:        https://example.com
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       lp-custom-enhancer
 * Domain Path:       /languages
 * Requires at least: 5.8
 * Requires PHP:      7.4
 */

// Bảo vệ: không cho truy cập trực tiếp
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ============================================================
// CONSTANTS
// ============================================================
define( 'LPC_VERSION',  '1.0.0' );
define( 'LPC_PATH',     plugin_dir_path( __FILE__ ) );
define( 'LPC_URL',      plugin_dir_url( __FILE__ ) );

// ============================================================
// HELPER: Kiểm tra LearnPress đang chạy
// ============================================================

/**
 * Trả về true nếu LearnPress đã được kích hoạt.
 * Dùng class_exists() vì đây là cách kiểm tra đáng tin cậy nhất
 * ở mọi thời điểm trong vòng đời WordPress.
 *
 * @return bool
 */
function lpc_is_learnpress_active() {
    return class_exists( 'LearnPress' );
}

// ============================================================
// YÊU CẦU 1: NOTIFICATION BAR
// Hiển thị thanh thông báo trên trang khóa học (lp_course)
// ============================================================

/**
 * Enqueue CSS + JS cho Notification Bar ở frontend.
 * Chỉ tải trên các trang có post_type = lp_course để tránh
 * ảnh hưởng hiệu suất các trang khác.
 */
function lpc_enqueue_frontend_assets() {
    // Chỉ enqueue trên trang khóa học
    if ( is_singular( 'lp_course' ) || is_post_type_archive( 'lp_course' ) ) {
        wp_enqueue_style(
            'lpc-style',
            LPC_URL . 'assets/lpc-style.css',
            array(),
            LPC_VERSION
        );
    } else {
        // CSS vẫn cần trên trang có shortcode
        wp_enqueue_style(
            'lpc-style',
            LPC_URL . 'assets/lpc-style.css',
            array(),
            LPC_VERSION
        );
    }
}
add_action( 'wp_enqueue_scripts', 'lpc_enqueue_frontend_assets' );

/**
 * Render thanh thông báo (Notification Bar) ở đầu trang khóa học.
 *
 * Hook wp_body_open chạy ngay sau thẻ <body> mở — được hỗ trợ
 * từ WordPress 5.2+. Với theme cũ, có thể cần thêm
 * wp_body_open() vào header.php của theme.
 *
 * Logic:
 *   - Nếu đã đăng nhập → hiển thị tên user
 *   - Nếu chưa đăng nhập → hiển thị thông báo chung kèm link đăng nhập
 */
function lpc_render_notification_bar() {
    // Chỉ hiển thị trên trang khóa học đơn lẻ
    if ( ! is_singular( 'lp_course' ) ) {
        return;
    }

    if ( is_user_logged_in() ) {
        $current_user = wp_get_current_user();
        // Ưu tiên display_name, fallback về user_login
        $name    = ! empty( $current_user->display_name )
                   ? $current_user->display_name
                   : $current_user->user_login;
        $message = sprintf(
            'Chào <strong>%s</strong>, bạn đã sẵn sàng bắt đầu bài học hôm nay chưa? 🎯',
            esc_html( $name )
        );
        $bar_class = 'lpc-bar lpc-bar--logged-in';
    } else {
        $login_url = wp_login_url( get_permalink() ); // Redirect về trang hiện tại sau khi login
        $message   = sprintf(
            '<a href="%s">Đăng nhập</a> để lưu tiến độ học tập! 📚',
            esc_url( $login_url )
        );
        $bar_class = 'lpc-bar lpc-bar--guest';
    }

    // Xuất HTML — dùng wp_kses để cho phép thẻ a và strong
    printf(
        '<div class="%s" role="banner" aria-live="polite">%s</div>',
        esc_attr( $bar_class ),
        wp_kses( $message, array(
            'a'      => array( 'href' => array() ),
            'strong' => array(),
        ) )
    );
}
// Hook vào wp_body_open (WordPress 5.2+)
add_action( 'wp_body_open', 'lpc_render_notification_bar' );

// Fallback: với theme không hỗ trợ wp_body_open, thêm vào đầu the_content
add_filter( 'the_content', 'lpc_notification_bar_content_fallback' );

/**
 * Fallback: thêm notification bar vào đầu nội dung bài viết
 * nếu theme không gọi wp_body_open().
 *
 * @param  string $content Nội dung bài viết gốc.
 * @return string Nội dung có thêm notification bar ở đầu.
 */
function lpc_notification_bar_content_fallback( $content ) {
    if ( ! is_singular( 'lp_course' ) || ! in_the_loop() || ! is_main_query() ) {
        return $content;
    }

    ob_start();
    lpc_render_notification_bar();
    $bar = ob_get_clean();

    return $bar . $content;
}

// ============================================================
// YÊU CẦU 2: SHORTCODE [lp_course_info id="xxx"]
// Hiển thị thống kê chi tiết cho từng khóa học
// ============================================================

/**
 * Handler cho shortcode [lp_course_info id="xxx"].
 *
 * Shortcode lấy thông tin:
 *   1. Số bài học (lesson) trong khóa học
 *   2. Tổng thời gian (duration) dự kiến
 *   3. Trạng thái của user hiện tại với khóa học này
 *
 * Cách dùng:
 *   [lp_course_info id="15"]
 *   [lp_course_info id="15" show_title="yes"]
 *
 * @param  array  $atts    Thuộc tính shortcode.
 * @param  string $content Nội dung (không dùng).
 * @return string HTML đã render.
 */
function lpc_course_info_shortcode( $atts, $content = null ) {
    $atts = shortcode_atts(
        array(
            'id'         => 0,
            'show_title' => 'yes',
        ),
        $atts,
        'lp_course_info'
    );

    $course_id = (int) $atts['id'];

    // Validate: phải có ID hợp lệ
    if ( $course_id <= 0 ) {
        return '<p class="lpc-error">⚠️ Vui lòng cung cấp ID khóa học. Ví dụ: [lp_course_info id="15"]</p>';
    }

    // Validate: post phải tồn tại và đúng loại lp_course
    $course = get_post( $course_id );
    if ( ! $course || $course->post_type !== 'lp_course' ) {
        return '<p class="lpc-error">⚠️ Không tìm thấy khóa học với ID: ' . esc_html( $course_id ) . '</p>';
    }

    // ── 1. Số bài học ──────────────────────────────────────
    $lesson_count = lpc_get_lesson_count( $course_id );

    // ── 2. Tổng thời gian ──────────────────────────────────
    $duration = lpc_get_course_duration( $course_id );

    // ── 3. Trạng thái user với khóa học ────────────────────
    $user_status = lpc_get_user_course_status( $course_id );

    // ── Render HTML ────────────────────────────────────────
    ob_start();
    ?>
    <div class="lpc-course-info">

        <?php if ( $atts['show_title'] === 'yes' ) : ?>
            <h3 class="lpc-course-info__title">
                📋 Thông Tin Khóa Học: <?php echo esc_html( $course->post_title ); ?>
            </h3>
        <?php endif; ?>

        <div class="lpc-course-info__grid">

            <div class="lpc-course-info__item">
                <span class="lpc-course-info__icon">📖</span>
                <span class="lpc-course-info__value"><?php echo esc_html( $lesson_count ); ?></span>
                <span class="lpc-course-info__label">Bài Học</span>
            </div>

            <div class="lpc-course-info__item">
                <span class="lpc-course-info__icon">⏱️</span>
                <span class="lpc-course-info__value"><?php echo esc_html( $duration ); ?></span>
                <span class="lpc-course-info__label">Thời Gian</span>
            </div>

            <div class="lpc-course-info__item lpc-course-info__item--status">
                <span class="lpc-course-info__icon"><?php echo lpc_get_status_icon( $user_status ); ?></span>
                <span class="lpc-course-info__value lpc-status--<?php echo esc_attr( $user_status['key'] ); ?>">
                    <?php echo esc_html( $user_status['label'] ); ?>
                </span>
                <span class="lpc-course-info__label">Trạng Thái</span>
            </div>

        </div><!-- .lpc-course-info__grid -->

        <p class="lpc-course-info__footer">
            <a href="<?php echo esc_url( get_permalink( $course_id ) ); ?>">
                Xem khóa học →
            </a>
        </p>

    </div><!-- .lpc-course-info -->
    <?php
    return ob_get_clean();
}
add_shortcode( 'lp_course_info', 'lpc_course_info_shortcode' );

/**
 * Lấy số lượng bài học (lesson) trong một khóa học.
 *
 * Sử dụng $wpdb truy vấn bảng learnpress_section_items để
 * đếm các item có item_type = 'lp_lesson' thuộc các section
 * của khóa học đó. Đây chính xác hơn WP_Query vì nó phản ánh
 * đúng cấu trúc curriculum của LearnPress.
 *
 * @param  int $course_id ID của khóa học.
 * @return int Số lượng bài học.
 */
function lpc_get_lesson_count( $course_id ) {
    global $wpdb;

    $sections_table = $wpdb->prefix . 'learnpress_sections';
    $items_table    = $wpdb->prefix . 'learnpress_section_items';

    // Kiểm tra bảng tồn tại
    if ( $wpdb->get_var( "SHOW TABLES LIKE '{$items_table}'" ) !== $items_table ) {
        // Fallback: dùng WP_Query
        $query = new WP_Query( array(
            'post_type'      => 'lp_lesson',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'meta_query'     => array(
                array(
                    'key'   => '_lp_course',
                    'value' => $course_id,
                )
            ),
        ) );
        return (int) $query->found_posts;
    }

    $count = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COUNT(si.item_id)
             FROM {$items_table} si
             INNER JOIN {$sections_table} s ON si.section_id = s.section_id
             WHERE s.section_course_id = %d
               AND si.item_type = %s",
            $course_id,
            'lp_lesson'
        )
    );

    return (int) $count;
}

/**
 * Lấy thời gian dự kiến của khóa học.
 *
 * LearnPress lưu duration trong post meta với key '_lp_duration'.
 * Giá trị thường dạng "10 week", "30 day", "5 hour" v.v.
 * Hàm này đọc meta và trả về chuỗi đã format.
 *
 * @param  int    $course_id ID khóa học.
 * @return string Chuỗi thời gian, ví dụ "10 Tuần" hoặc "Không giới hạn".
 */
function lpc_get_course_duration( $course_id ) {
    $duration = get_post_meta( $course_id, '_lp_duration', true );

    if ( empty( $duration ) || $duration === '0' ) {
        return 'Không giới hạn';
    }

    // Map tên tiếng Anh → tiếng Việt
    $unit_map = array(
        'week'   => 'Tuần',
        'weeks'  => 'Tuần',
        'day'    => 'Ngày',
        'days'   => 'Ngày',
        'hour'   => 'Giờ',
        'hours'  => 'Giờ',
        'minute' => 'Phút',
        'minutes'=> 'Phút',
    );

    // Tách số và đơn vị — ví dụ "10 week" → ['10', 'week']
    $parts = explode( ' ', trim( $duration ) );
    $num   = isset( $parts[0] ) ? (int) $parts[0] : 0;
    $unit  = isset( $parts[1] ) ? strtolower( trim( $parts[1] ) ) : '';
    $unit_vn = isset( $unit_map[ $unit ] ) ? $unit_map[ $unit ] : $unit;

    return $num > 0 ? "{$num} {$unit_vn}" : $duration;
}

/**
 * Lấy trạng thái của user hiện tại với một khóa học.
 *
 * Truy vấn bảng learnpress_user_items — mỗi hàng là 1 lượt
 * đăng ký của 1 user vào 1 course. Cột status cho biết:
 *   - 'enrolled'  → đang học
 *   - 'finished'  → đã kết thúc (có thể đạt hoặc không)
 *   - 'completed' → đã hoàn thành và đạt yêu cầu
 *
 * @param  int   $course_id ID khóa học.
 * @return array {
 *     @type string $key   Key ngắn để dùng làm CSS class.
 *     @type string $label Nhãn hiển thị tiếng Việt.
 * }
 */
function lpc_get_user_course_status( $course_id ) {
    // Chưa đăng nhập
    if ( ! is_user_logged_in() ) {
        return array( 'key' => 'guest', 'label' => 'Chưa đăng nhập' );
    }

    global $wpdb;
    $user_id = get_current_user_id();
    $table   = $wpdb->prefix . 'learnpress_user_items';

    if ( $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ) !== $table ) {
        return array( 'key' => 'unknown', 'label' => 'Không xác định' );
    }

    $status = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT status FROM {$table}
             WHERE user_id  = %d
               AND item_id  = %d
               AND item_type = %s
             ORDER BY user_item_id DESC
             LIMIT 1",
            $user_id,
            $course_id,
            'lp_course'
        )
    );

    if ( is_null( $status ) ) {
        return array( 'key' => 'not-enrolled', 'label' => 'Chưa đăng ký' );
    }

    $status_map = array(
        'enrolled'  => array( 'key' => 'enrolled',  'label' => 'Đang Học' ),
        'finished'  => array( 'key' => 'finished',  'label' => 'Đã Kết Thúc' ),
        'completed' => array( 'key' => 'completed', 'label' => 'Đã Hoàn Thành' ),
    );

    return isset( $status_map[ $status ] )
        ? $status_map[ $status ]
        : array( 'key' => 'enrolled', 'label' => ucfirst( $status ) );
}

/**
 * Trả về icon emoji tương ứng với trạng thái khóa học.
 *
 * @param  array  $status Mảng trạng thái từ lpc_get_user_course_status().
 * @return string Icon emoji.
 */
function lpc_get_status_icon( $status ) {
    $icons = array(
        'guest'        => '👤',
        'not-enrolled' => '🔓',
        'enrolled'     => '📝',
        'finished'     => '🏁',
        'completed'    => '🏆',
        'unknown'      => '❓',
    );
    return isset( $icons[ $status['key'] ] ) ? $icons[ $status['key'] ] : '📋';
}

// ============================================================
// YÊU CẦU 3: CUSTOM CSS — NÚT ENROLL & FINISH COURSE
// ============================================================

/**
 * Chèn CSS tùy chỉnh để đổi màu nút Enroll và Finish Course.
 *
 * Dùng wp_add_inline_style() thay vì echo thẳng vào <head>
 * vì đây là cách WordPress khuyến nghị — CSS được gắn đúng
 * vào dependency queue, tránh CSS render-blocking.
 *
 * Màu thương hiệu: Cam (#E65100) cho Enroll, Xanh lá (#2E7D32) cho Finish.
 */
function lpc_enqueue_custom_button_css() {
    // Đăng ký một style rỗng để gắn inline style vào
    wp_register_style( 'lpc-buttons', false, array(), LPC_VERSION );
    wp_enqueue_style( 'lpc-buttons' );

    $custom_css = "
        /* ── Nút Enroll / Ghi danh ── */
        .learn-press-course .course-buttons .lp-button,
        .lp-button.enroll-course,
        button.lp-button[data-status='enrolled'],
        .learn-press-course button[name='enroll-course'],
        a.lp-button.enroll-course,
        .course-summary .lp-button {
            background-color: #E65100 !important;  /* Cam thương hiệu */
            border-color:     #E65100 !important;
            color:            #ffffff !important;
            border-radius:    6px     !important;
            font-weight:      700     !important;
            transition: background-color 0.25s ease, transform 0.15s ease !important;
        }

        .learn-press-course .course-buttons .lp-button:hover,
        .lp-button.enroll-course:hover,
        button.lp-button[data-status='enrolled']:hover,
        a.lp-button.enroll-course:hover {
            background-color: #BF360C !important;  /* Cam đậm khi hover */
            transform: translateY(-1px) !important;
        }

        /* ── Nút Finish Course / Hoàn thành ── */
        .learn-press-course .lp-button.finish-course,
        button.lp-button.finish-course,
        .lp-button[data-status='finished'],
        input[name='finish-course'],
        button[name='finish-course'] {
            background-color: #2E7D32 !important;  /* Xanh lá thương hiệu */
            border-color:     #2E7D32 !important;
            color:            #ffffff !important;
            border-radius:    6px     !important;
            font-weight:      700     !important;
            transition: background-color 0.25s ease, transform 0.15s ease !important;
        }

        .learn-press-course .lp-button.finish-course:hover,
        button.lp-button.finish-course:hover {
            background-color: #1B5E20 !important;  /* Xanh đậm khi hover */
            transform: translateY(-1px) !important;
        }

        /* ── Nút Continue / Tiếp tục ── */
        .lp-button.continue-course,
        button.lp-button.continue-course {
            background-color: #1565C0 !important;  /* Xanh dương */
            border-color:     #1565C0 !important;
            color:            #ffffff !important;
            border-radius:    6px     !important;
            font-weight:      700     !important;
        }
    ";

    wp_add_inline_style( 'lpc-buttons', $custom_css );
}
add_action( 'wp_enqueue_scripts', 'lpc_enqueue_custom_button_css' );

// ============================================================
// ACTIVATION / DEACTIVATION
// ============================================================

function lpc_activate() {
    flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'lpc_activate' );

function lpc_deactivate() {
    flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'lpc_deactivate' );
