<?php
/**
 * Plugin Name: Ziggurat SMD Learning Samples
 * Description: Private, consent-based collection of reviewed SMD counting photos from TabloYar.
 * Version: 1.0.0
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) exit;

final class Ziggurat_SMD_Learning {
    private const TABLE_SUFFIX = 'ziggurat_smd_samples';
    private const MAX_BYTES = 8388608;
    private const API_NAMESPACE = 'ziggurat-smd/v1';

    public static function boot(): void {
        add_action('rest_api_init', [self::class, 'routes']);
        add_action('admin_menu', [self::class, 'admin_menu']);
        add_action('admin_post_ziggurat_smd_view', [self::class, 'view_image']);
        add_action('admin_post_ziggurat_smd_delete', [self::class, 'delete_sample']);
    }

    private static function table(): string {
        global $wpdb;
        return $wpdb->prefix . self::TABLE_SUFFIX;
    }

    private static function storage_dir(): string {
        // Keep source photos beside, not inside, the public WordPress document root.
        return dirname(rtrim(ABSPATH, '/\\')) . '/ziggurat-private/smd-training';
    }

    public static function activate(): void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            image_path varchar(255) NOT NULL,
            image_sha256 char(64) NOT NULL,
            module_count smallint(5) unsigned NOT NULL DEFAULT 0,
            marks_json longtext NOT NULL,
            model_version varchar(80) NOT NULL DEFAULT '',
            consented_at datetime NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY image_sha256 (image_sha256),
            KEY created_at (created_at)
        ) {$charset};");

        $directory = self::storage_dir();
        if (!wp_mkdir_p($directory)) return;
        file_put_contents($directory . '/index.php', "<?php\n// Private SMD training samples.\n");
        file_put_contents($directory . '/.htaccess', "Require all denied\nDeny from all\n");
    }

    public static function routes(): void {
        register_rest_route(self::API_NAMESPACE, '/sample', [
            'methods' => 'POST',
            'callback' => [self::class, 'receive'],
            'permission_callback' => '__return_true',
        ]);
    }

    public static function receive(WP_REST_Request $request) {
        global $wpdb;
        if (!is_ssl()) return new WP_Error('https_required', 'HTTPS is required.', ['status' => 400]);
        if ((string)$request->get_param('consent') !== '1') {
            return new WP_Error('consent_required', 'Explicit consent is required.', ['status' => 400]);
        }

        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $rate_key = 'zig_smd_rate_' . substr(hash_hmac('sha256', $ip, wp_salt('auth')), 0, 32);
        $daily_count = (int)get_transient($rate_key);
        if ($daily_count >= 30) return new WP_Error('rate_limit', 'Daily upload limit reached.', ['status' => 429]);

        $file = $request->get_file_params()['image'] ?? null;
        if (!is_array($file) || !empty($file['error']) || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return new WP_Error('image_required', 'A valid image is required.', ['status' => 400]);
        }
        if ((int)$file['size'] < 1 || (int)$file['size'] > self::MAX_BYTES) {
            return new WP_Error('image_size', 'Image exceeds the 8 MB limit.', ['status' => 413]);
        }
        $image_info = @getimagesize($file['tmp_name']);
        if (!$image_info || ($image_info['mime'] ?? '') !== 'image/jpeg' ||
            (int)$image_info[0] > 12000 || (int)$image_info[1] > 12000 ||
            (int)$image_info[0] * (int)$image_info[1] > 40000000) {
            return new WP_Error('image_type', 'Only JPEG images are accepted.', ['status' => 415]);
        }

        $marks_raw = $request->get_param('marks');
        $marks = is_string($marks_raw) ? json_decode(wp_unslash($marks_raw), true) : $marks_raw;
        if (!is_array($marks) || count($marks) > 500) {
            return new WP_Error('invalid_marks', 'Reviewed module centers are required.', ['status' => 400]);
        }
        $clean_marks = [];
        foreach ($marks as $point) {
            if (!is_array($point) || count($point) < 2 || !is_numeric($point[0]) || !is_numeric($point[1])) {
                return new WP_Error('invalid_marks', 'Invalid point coordinates.', ['status' => 400]);
            }
            $x = (float)$point[0]; $y = (float)$point[1];
            if ($x < 0 || $x > 1 || $y < 0 || $y > 1) {
                return new WP_Error('invalid_marks', 'Point coordinates must be normalized.', ['status' => 400]);
            }
            $clean_marks[] = [round($x, 6), round($y, 6)];
        }

        $sha = hash_file('sha256', $file['tmp_name']);
        $table = self::table();
        $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE image_sha256 = %s LIMIT 1", $sha));
        if ($existing) {
            set_transient($rate_key, $daily_count + 1, DAY_IN_SECONDS);
            return new WP_REST_Response(['success' => true, 'duplicate' => true], 200);
        }

        $directory = self::storage_dir();
        if (!is_dir($directory) && !wp_mkdir_p($directory)) {
            return new WP_Error('storage_unavailable', 'Private storage is unavailable.', ['status' => 500]);
        }
        $filename = wp_generate_uuid4() . '.jpg';
        $destination = $directory . '/' . $filename;
        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            return new WP_Error('storage_failed', 'Could not store image.', ['status' => 500]);
        }

        $now = current_time('mysql', true);
        $inserted = $wpdb->insert($table, [
            'image_path' => $filename,
            'image_sha256' => $sha,
            'module_count' => count($clean_marks),
            'marks_json' => wp_json_encode($clean_marks),
            'model_version' => sanitize_text_field((string)$request->get_param('model_version')),
            'consented_at' => $now,
            'created_at' => $now,
        ], ['%s', '%s', '%d', '%s', '%s', '%s', '%s']);
        if (!$inserted) {
            @unlink($destination);
            return new WP_Error('database_failed', 'Could not store sample metadata.', ['status' => 500]);
        }
        set_transient($rate_key, $daily_count + 1, DAY_IN_SECONDS);
        return new WP_REST_Response(['success' => true], 201);
    }

    public static function admin_menu(): void {
        add_management_page('نمونه‌های شمارش اس‌ام‌دی', 'نمونه‌های اس‌ام‌دی', 'manage_options', 'ziggurat-smd-samples', [self::class, 'admin_page']);
    }

    public static function admin_page(): void {
        if (!current_user_can('manage_options')) return;
        global $wpdb;
        $table = self::table();
        $rows = $wpdb->get_results("SELECT id, module_count, model_version, created_at FROM {$table} ORDER BY id DESC LIMIT 100");
        echo '<div class="wrap"><h1>نمونه‌های شمارش اس‌ام‌دی</h1>';
        echo '<p>عکس‌های ارسالی فقط با رضایت کاربر ذخیره می‌شوند. مراکز علامت‌گذاری‌شده و تعداد نهایی کنار عکس نگه‌داری می‌شوند؛ پیش از آموزش، نمونه‌ها را بازبینی و برای آموزش تشخیص، کادر دقیق ماژول‌ها را تکمیل کنید.</p>';
        echo '<table class="widefat striped"><thead><tr><th>تصویر</th><th>تعداد بازبینی‌شده</th><th>نسخهٔ مدل</th><th>تاریخ UTC</th><th>عملیات</th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $view = wp_nonce_url(admin_url('admin-post.php?action=ziggurat_smd_view&id=' . (int)$row->id), 'ziggurat_smd_view_' . (int)$row->id);
            echo '<tr><td><a href="' . esc_url($view) . '" target="_blank" rel="noopener">نمایش خصوصی</a></td><td>' . esc_html((string)$row->module_count) . '</td><td>' . esc_html($row->model_version) . '</td><td>' . esc_html($row->created_at) . '</td><td>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="ziggurat_smd_delete"><input type="hidden" name="id" value="' . (int)$row->id . '">';
            wp_nonce_field('ziggurat_smd_delete_' . (int)$row->id);
            echo '<button type="submit" class="button-link-delete">حذف نمونه</button></form></td></tr>';
        }
        if (!$rows) echo '<tr><td colspan="5">هنوز نمونه‌ای دریافت نشده است.</td></tr>';
        echo '</tbody></table></div>';
    }

    public static function view_image(): void {
        if (!current_user_can('manage_options')) wp_die('دسترسی مجاز نیست.', '', ['response' => 403]);
        $id = absint($_GET['id'] ?? 0);
        check_admin_referer('ziggurat_smd_view_' . $id);
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT image_path FROM ' . self::table() . ' WHERE id = %d', $id));
        $path = $row ? self::storage_dir() . '/' . basename($row->image_path) : '';
        if (!$row || !is_file($path)) wp_die('نمونه پیدا نشد.', '', ['response' => 404]);
        nocache_headers();
        header('Content-Type: image/jpeg');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline; filename="smd-sample.jpg"');
        readfile($path);
        exit;
    }

    public static function delete_sample(): void {
        if (!current_user_can('manage_options')) wp_die('دسترسی مجاز نیست.', '', ['response' => 403]);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('روش درخواست مجاز نیست.', '', ['response' => 405]);
        $id = absint($_POST['id'] ?? 0);
        check_admin_referer('ziggurat_smd_delete_' . $id);
        global $wpdb;
        $table = self::table();
        $row = $wpdb->get_row($wpdb->prepare("SELECT image_path FROM {$table} WHERE id = %d", $id));
        if ($row) {
            @unlink(self::storage_dir() . '/' . basename($row->image_path));
            $wpdb->delete($table, ['id' => $id], ['%d']);
        }
        wp_safe_redirect(admin_url('tools.php?page=ziggurat-smd-samples'));
        exit;
    }
}

register_activation_hook(__FILE__, [Ziggurat_SMD_Learning::class, 'activate']);
Ziggurat_SMD_Learning::boot();
