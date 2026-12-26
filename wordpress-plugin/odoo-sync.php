<?php
/**
 * Plugin Name: VietVision Odoo 20 Sync (JSON-2 & Webhook)
 * Description: Đẩy Lead từ Contact Form 7 và Đơn hàng từ WooCommerce sang Odoo 20.0+e.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Đọc biến môi trường từ Docker/.env (ví dụ ODOO_URL, ODOO_API_KEY, ODOO_WP_WEBHOOK_URL)
 */
function vv_cfg(string $key): string {
    if (defined($key)) {
        return (string) constant($key);
    }
    $v = getenv($key);
    return $v !== false ? (string) $v : '';
}

/**
 * Hàm dùng chung gửi lệnh HTTP POST chuẩn Odoo 20 JSON-2 API (/json/2/<model>/<method>)
 */
function vv_odoo_json2(string $model, string $method, array $payload) {
    $url = rtrim(vv_cfg('ODOO_URL'), '/') . "/json/2/{$model}/{$method}";
    $key = vv_cfg('ODOO_API_KEY');
    if (!$url || !$key) {
        return null;
    }
    $res = wp_remote_post($url, [
        'timeout' => 25,
        'headers' => [
            'Authorization' => 'bearer ' . $key,
            'Content-Type'  => 'application/json',
        ],
        'body' => wp_json_encode($payload),
    ]);
    if (is_wp_error($res)) {
        update_option('vv_last_sync_err', $res->get_error_message());
        return null;
    }
    $code = wp_remote_retrieve_response_code($res);
    $body = wp_remote_retrieve_body($res);
    if ($code >= 400) {
        update_option('vv_last_sync_err', "HTTP $code on $model/$method: " . substr($body, 0, 300));
    }
    return json_decode($body, true);
}

/**
 * KHỐI 0: Tự động dựng sẵn trang web VietVision, Form CF7, COD & 5 sản phẩm khớp SKU bên Odoo.
 * Dùng cờ vv_seeded_v2 để chỉ chạy đúng 1 lần đầu tiên khi mới bật WordPress.
 */
add_action('init', function () {
    // Bỏ qua nếu dữ liệu mẫu đã được dựng trước đó
    if (get_option('vv_seeded_v2') === '1') {
        return;
    }
    if (!function_exists('wc_get_page_id') || !post_type_exists('wpcf7_contact_form')) {
        return;
    }

    update_option('blogname', 'VietVision Security - Camera An Ninh');
    update_option('woocommerce_currency', 'VND');
    update_option('woocommerce_default_country', 'VN');
    update_option('woocommerce_cod_settings', [
        'enabled' => 'yes',
        'title'   => 'Thanh toán khi nhận hàng / Lắp đặt (COD)',
        'description' => 'Thanh toán trực tiếp sau khi lắp đặt và nghiệm thu camera.',
    ]);

    // Ensure WooCommerce pages exist and Checkout uses Classic [woocommerce_checkout]
    if (class_exists('WC_Install')) {
        WC_Install::create_pages();
    }
    $chk_id = function_exists('wc_get_page_id') ? (int) wc_get_page_id('checkout') : 0;
    if ($chk_id > 0) {
        wp_update_post(['ID' => $chk_id, 'post_content' => '[woocommerce_checkout]']);
    }

    // Create CF7 form
    $form_id = wp_insert_post([
        'post_type'   => 'wpcf7_contact_form',
        'post_status' => 'publish',
        'post_title'  => 'Tư vấn lắp đặt Camera VietVision',
    ]);
    $cf7_tpl = "<label>Họ và tên (*)\n [text* your-name]</label>\n"
             . "<label>Email (*)\n [email* your-email]</label>\n"
             . "<label>Số điện thoại (*)\n [tel* your-phone]</label>\n"
             . "<label>Tiêu đề nhu cầu\n [text your-subject]</label>\n"
             . "<label>Mô tả chi tiết\n [textarea your-message]</label>\n"
             . "[submit \"Gửi yêu cầu tư vấn\"]";
    update_post_meta($form_id, '_form', $cf7_tpl);

    // Create Contact page
    $contact_id = wp_insert_post([
        'post_type'    => 'page',
        'post_status'  => 'publish',
        'post_title'   => 'Liên hệ tư vấn Camera VietVision',
        'post_name'    => 'lien-he',
        'post_content' => '[contact-form-7 id="' . $form_id . '" title="Tư vấn lắp đặt Camera VietVision"]',
    ]);
    update_option('vv_contact_page_id', (int) $contact_id);

    // Seed 5 products matching Odoo default_code = SKU
    $products = [
        ['Camera IP Hikvision 4MP ColorVu ban đêm có màu', 'VV-IP-02', 1950000],
        ['Đầu ghi hình NVR 4 kênh PoE Hikvision', 'VV-NVR-01', 2450000],
        ['Camera IP Hikvision 2MP PoE chống nước IP67', 'VV-IP-01', 1350000],
        ['Camera Wifi Ezviz C6N 2MP xoay 360', 'VV-WIFI-01', 650000],
        ['Dịch vụ thi công lắp đặt & cấu hình xem từ xa (1 điểm)', 'VV-SRV-02', 450000],
    ];
    $pids = [];
    foreach ($products as [$title, $sku, $price]) {
        $pid = wp_insert_post([
            'post_type'   => 'product',
            'post_status' => 'publish',
            'post_title'  => $title,
        ]);
        update_post_meta($pid, '_sku', $sku);
        update_post_meta($pid, '_regular_price', (string) $price);
        update_post_meta($pid, '_price', (string) $price);
        update_post_meta($pid, '_stock_status', 'instock');
        wp_set_object_terms($pid, 'simple', 'product_type');
        $pids[] = $pid;
    }
    update_option('vv_seeded_pids', $pids);
    flush_rewrite_rules(true);
    update_option('vv_seeded_v2', '1');
}, 30);

add_action('template_redirect', function () {
    // Tạo trang chẩn đoán nhanh tại http://localhost:8080/?vv_diag=1 (kiểm tra link & lỗi sync gần nhất)
    if (isset($_GET['vv_diag'])) {
        header('Content-Type: application/json; charset=utf-8');
        $cid = (int) get_option('vv_contact_page_id');
        $recent_orders = function_exists('wc_get_orders') ? wc_get_orders(['limit' => 3, 'return' => 'ids']) : [];
        echo wp_json_encode([
            'contact_url'  => $cid ? get_permalink($cid) : home_url('/?page_id=' . $cid),
            'shop_url'     => function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/?post_type=product'),
            'checkout_url' => function_exists('wc_get_page_permalink') ? wc_get_page_permalink('checkout') : home_url('/?page_id=' . wc_get_page_id('checkout')),
            'product_ids'  => get_option('vv_seeded_pids', []),
            'wc_orders'    => $recent_orders,
            'last_sync_err'=> get_option('vv_last_sync_err', ''),
        ]);
        exit;
    }
});

/**
 * KHỐI 1: Khách gửi Form Contact Form 7 (/lien-he/) -> Bắn Webhook [VV-WH1] & tạo Lead trên Odoo
 */
add_filter('wpcf7_skip_mail', '__return_true'); // Bỏ qua bước gửi email SMTP mặc định của WP
add_action('wpcf7_before_send_mail', function ($contact_form) {
    $submission = WPCF7_Submission::get_instance();
    if (!$submission) {
        return;
    }
    $data = $submission->get_posted_data();
    $name    = sanitize_text_field(is_array($data['your-name'] ?? '') ? implode(' ', $data['your-name']) : ($data['your-name'] ?? 'Khách Website'));
    $email   = strtolower(trim(sanitize_email($data['your-email'] ?? '')));
    $phone   = sanitize_text_field($data['your-phone'] ?? '');
    $subject = sanitize_text_field($data['your-subject'] ?? 'Yêu cầu tư vấn Camera từ Website');
    $message = sanitize_textarea_field($data['your-message'] ?? '');

    // Bước 1a: Gửi JSON sang Automation Rule "On webhook" [VV-WH1] trên Odoo
    $wh_url = vv_cfg('ODOO_WP_WEBHOOK_URL');
    if ($wh_url) {
        wp_remote_post($wh_url, [
            'timeout' => 20,
            'headers' => ['Content-Type' => 'application/json'],
            'body'    => wp_json_encode([
                '_model'  => 'crm.lead',
                'name'    => $name,
                'email'   => $email,
                'phone'   => $phone,
                'subject' => $subject,
                'message' => $message,
            ]),
        ]);
    }

    // Bước 1b: Gọi JSON-2 API kiểm tra chống trùng Lead/Khách hàng và tạo Lead đủ trường (Source = Website WordPress)
    if ($email) {
        $ex = vv_odoo_json2('crm.lead', 'search_read', [
            'domain' => [['email_from', '=', $email]],
            'fields' => ['id'],
            'limit'  => 1,
        ]);
        if (is_array($ex) && !empty($ex[0]['id'])) {
            return;
        }
        // Tìm khách hàng (res.partner) theo email; có rồi thì dùng lại, chưa có mới tạo mới
    $partner_id = false;
        $fp = vv_odoo_json2('res.partner', 'search_read', [
            'domain' => [['email', '=', $email]],
            'fields' => ['id'],
            'limit'  => 1,
        ]);
        if (is_array($fp) && !empty($fp[0]['id'])) {
            $partner_id = (int) $fp[0]['id'];
        } else {
            $cp = vv_odoo_json2('res.partner', 'create', [
                'vals_list' => [['name' => $name, 'email' => $email, 'phone' => $phone, 'city' => 'TP. Hồ Chí Minh']],
            ]);
            if (is_array($cp) && !empty($cp[0])) {
                $partner_id = (int) $cp[0];
            }
        }
        $src = vv_odoo_json2('utm.source', 'search_read', [
            'domain' => [['name', '=', 'Website WordPress']],
            'fields' => ['id'],
            'limit'  => 1,
        ]);
        $src_id = (is_array($src) && !empty($src[0]['id'])) ? (int) $src[0]['id'] : false;
        $vals = [
            'name'         => $subject ?: ('Yêu cầu từ Website: ' . $name),
            'type'         => 'lead',
            'contact_name' => $name,
            'email_from'   => $email,
            'phone'        => $phone,
            'description'  => $message,
        ];
        if ($partner_id) {
            $vals['partner_id'] = $partner_id;
        }
        if ($src_id) {
            $vals['source_id'] = $src_id;
        }
        vv_odoo_json2('crm.lead', 'create', ['vals_list' => [$vals]]);
    }
});

/**
 * KHỐI 2: Khách đặt đơn WooCommerce -> Tự tạo Đơn bán (Sale Order) mã WC-<số đơn> trên Odoo
 * Khớp khách hàng theo email (chống trùng) và khớp sản phẩm theo SKU = Internal Reference (default_code)
 */
add_action('init', function () {
    // Đảm bảo trang Thanh toán dùng shortcode [woocommerce_checkout] để bắt sự kiện ổn định
    if (function_exists('wc_get_page_id')) {
        $chk_id = (int) wc_get_page_id('checkout');
        if ($chk_id > 0 && get_option('vv_classic_chk') !== '1') {
            wp_update_post(['ID' => $chk_id, 'post_content' => '[woocommerce_checkout]']);
            update_option('vv_classic_chk', '1');
        }
    }
});

add_action('woocommerce_checkout_order_processed', 'vv_sync_wc_order_to_odoo', 20, 1);
add_action('woocommerce_store_api_checkout_order_processed', function ($order) {
    if ($order && is_object($order)) {
        vv_sync_wc_order_to_odoo($order->get_id());
    }
}, 20, 1);
add_action('woocommerce_order_status_changed', function ($order_id) {
    vv_sync_wc_order_to_odoo($order_id);
}, 20, 1);
add_action('woocommerce_thankyou', 'vv_sync_wc_order_to_odoo', 20, 1);

function vv_sync_wc_order_to_odoo($order_id) {
    if (!$order_id) {
        return;
    }
    $order = wc_get_order($order_id);
    // Kiểm tra khóa chống đẩy trùng: nếu đơn này đã đồng bộ sang Odoo rồi thì dừng
    if (!$order || $order->get_meta('_vv_synced_odoo') === '1') {
        return;
    }

    $email = strtolower(trim((string) $order->get_billing_email()));
    $name  = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
    $phone = trim((string) $order->get_billing_phone());
    if (!$name) {
        $name = $email ?: 'Khách WooCommerce';
    }

    // Tìm khách hàng (res.partner) theo email; có rồi thì dùng lại, chưa có mới tạo mới
    $partner_id = false;
    if ($email) {
        $found = vv_odoo_json2('res.partner', 'search_read', [
            'domain' => [['email', '=', $email]],
            'fields' => ['id'],
            'limit'  => 1,
        ]);
        if (is_array($found) && !empty($found[0]['id'])) {
            $partner_id = (int) $found[0]['id'];
        } else {
            $created = vv_odoo_json2('res.partner', 'create', [
                'vals_list' => [[
                    'name'  => $name,
                    'email' => $email,
                    'phone' => $phone,
                    'city'  => 'TP. Hồ Chí Minh',
                ]],
            ]);
            if (is_array($created) && !empty($created[0])) {
                $partner_id = (int) $created[0];
            }
        }
    }
    if (!$partner_id) {
        return;
    }

    // Duyệt từng sản phẩm trong giỏ hàng, lấy SKU khớp với default_code (Internal Reference) trên Odoo
    $order_lines = [];
    foreach ($order->get_items() as $item) {
        $product = $item->get_product();
        if (!$product) {
            continue;
        }
        $sku = trim((string) $product->get_sku());
        if (!$sku) {
            continue;
        }
        $p_res = vv_odoo_json2('product.product', 'search_read', [
            'domain' => [['default_code', '=', $sku]],
            'fields' => ['id'],
            'limit'  => 1,
        ]);
        if (is_array($p_res) && !empty($p_res[0]['id'])) {
            $order_lines[] = [0, 0, [
                'product_id'      => (int) $p_res[0]['id'],
                'product_uom_qty' => (float) $item->get_quantity(),
            ]];
        }
    }

    if (empty($order_lines)) {
        return;
    }

    // Tạo Đơn bán (sale.order) trên Odoo với Customer Reference = WC-<order_id>
    $so_res = vv_odoo_json2('sale.order', 'create', [
        'vals_list' => [[
            'partner_id'       => $partner_id,
            'client_order_ref' => 'WC-' . $order_id,
            'order_line'       => $order_lines,
        ]],
    ]);
    // Đánh dấu đơn hàng đã đồng bộ xong để tránh tạo trùng khi khách F5 trang
    if (is_array($so_res) && !empty($so_res[0])) {
        $order->update_meta_data('_vv_synced_odoo', '1');
        $order->save();
    }
}
