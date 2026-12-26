<?php
/**
 * Plugin Name: VietVision Vietnamese UI & Storefront Polish
 * Description: Việt hóa giao diện cửa hàng WooCommerce (Topbar, nút bấm, nhãn thanh toán, Footer 4 cột VietVision Security).
 */

if (!defined('ABSPATH')) {
    exit;
}

// 1. Thanh thông tin (Topbar) phía trên đầu trang web (Hotline, địa chỉ, đồng bộ Odoo)
add_action('storefront_before_header', function () {
    echo '<div class="vv-topbar">'
       . '<div class="col-full vv-topbar-inner">'
       . '<span><strong>Hotline:</strong> 028 3896 8686 (Khảo sát 0đ) &nbsp;|&nbsp; <strong>Email:</strong> sales-b2c@your-instance.odoo.com</span>'
       . '<span>128 Võ Văn Ngân, TP. Thủ Đức, TP.HCM &nbsp;|&nbsp; <em>Đồng bộ trực tiếp Odoo 20 CRM</em></span>'
       . '</div></div>';
}, 5);

// 2. Dịch các nút bấm và chữ tiếng Anh mặc định của WooCommerce sang tiếng Việt
add_filter('woocommerce_product_add_to_cart_text', function () {
    return 'Thêm vào giỏ';
});
add_filter('woocommerce_product_single_add_to_cart_text', function () {
    return 'Thêm vào giỏ hàng';
});
add_filter('woocommerce_order_button_text', function () {
    return 'Đặt hàng ngay';
});

add_filter('gettext', function ($translated, $text, $domain) {
    static $map = [
        'Search products&hellip;' => 'Tìm camera, đầu ghi, phụ kiện...',
        'Search products…'       => 'Tìm camera, đầu ghi, phụ kiện...',
        'Search'                 => 'Tìm kiếm',
        'View cart'              => 'Xem giỏ hàng',
        'Proceed to checkout'    => 'Tiến hành thanh toán',
        'Update cart'            => 'Cập nhật giỏ hàng',
        'Apply coupon'           => 'Áp dụng mã',
        'Coupon code'            => 'Mã giảm giá',
        'Subtotal'               => 'Tạm tính',
        'Total'                  => 'Tổng cộng',
        'Product'                => 'Sản phẩm',
        'Price'                  => 'Đơn giá',
        'Quantity'               => 'Số lượng',
        'Cart totals'            => 'Tổng thanh toán',
        'Billing details'        => 'Thông tin khách hàng & Lắp đặt',
        'Your order'             => 'Đơn hàng của bạn',
        'Additional information' => 'Ghi chú lắp đặt',
        'Order notes'            => 'Ghi chú đơn hàng',
        'Place order'            => 'Đặt hàng ngay',
        'Related products'       => 'Sản phẩm liên quan',
        'Description'            => 'Mô tả chi tiết',
        'Reviews (%d)'           => 'Đánh giá (%d)',
        'Showing all %d results' => 'Hiển thị tất cả %d sản phẩm',
        'Showing the single result' => 'Hiển thị 1 sản phẩm',
        'Default sorting'        => 'Sắp xếp mặc định',
        'Sort by popularity'     => 'Phổ biến nhất',
        'Sort by latest'         => 'Mới nhất',
        'Sort by price: low to high' => 'Giá: Thấp đến Cao',
        'Sort by price: high to low' => 'Giá: Cao đến Thấp',
        'Home'                   => 'Trang chủ',
        'Add to cart'            => 'Thêm vào giỏ',
        'Sale!'                  => 'Ưu đãi!',
        'Category:'              => 'Danh mục:',
        'SKU:'                   => 'Mã SKU:',
        'Your cart is currently empty.' => 'Giỏ hàng của bạn đang trống.',
        'Return to shop'         => 'Quay lại Cửa hàng Camera',
        'Order received'         => 'Đã tiếp nhận đơn hàng',
        'Thank you. Your order has been received.' => 'Cảm ơn quý khách! Đơn hàng đã được tiếp nhận và đồng bộ sang hệ thống Odoo CRM của VietVision Security.',
    ];
    if (isset($map[$text])) {
        return $map[$text];
    }
    return $translated;
}, 20, 3);

add_filter('ngettext', function ($translated, $single, $plural, $number, $domain) {
    if ($single === '%d item' || $plural === '%d items') {
        return sprintf('%d sản phẩm', $number);
    }
    return $translated;
}, 20, 5);

// 3. Ẩn cột sidebar bên phải ở trang chi tiết sản phẩm để bố cục rộng, gọn hơn
add_action('wp', function () {
    if (function_exists('is_product') && is_product()) {
        remove_action('storefront_sidebar', 'storefront_get_sidebar', 10);
    }
});
add_action('wp_head', function () {
    if (function_exists('is_product') && is_product()) {
        echo '<style>.single-product .content-area{width:100%!important;float:none!important;margin-right:0!important;}</style>';
    }
});

// 4. Thay chân trang (Footer) mặc định thành Footer 4 cột của VietVision Security
add_action('init', function () {
    remove_action('storefront_footer', 'storefront_credit', 20);
});

add_action('storefront_footer', function () {
    echo '<div class="vv-footer-grid">'
       . '<div>'
       . '<h4>VIETVISION SECURITY</h4>'
       . '<p>Công ty TNHH Giải pháp An ninh Tầm Nhìn Việt — Chuyên cung cấp thiết bị Camera IP, Đầu ghi NVR và dịch vụ thi công lắp đặt trọn gói.</p>'
       . '<p><strong>Trụ sở:</strong> 128 Võ Văn Ngân, P. Bình Thọ, TP. Thủ Đức, TP.HCM<br><strong>Hotline:</strong> 028 3896 8686</p>'
       . '</div>'
       . '<div>'
       . '<h4>DANH MỤC SẢN PHẨM</h4>'
       . '<ul>'
       . '<li><a href="/?product_cat=camera-ip-wifi">Camera IP &amp; Wifi</a></li>'
       . '<li><a href="/?product_cat=dau-ghi-hinh-nvr">Đầu ghi hình NVR PoE</a></li>'
       . '<li><a href="/?product_cat=o-cung-phu-kien">Ổ cứng &amp; Phụ kiện</a></li>'
       . '<li><a href="/?product_cat=dich-vu-lap-dat">Dịch vụ Khảo sát &amp; Lắp đặt</a></li>'
       . '</ul>'
       . '</div>'
       . '<div>'
       . '<h4>HỖ TRỢ &amp; CHÍNH SÁCH</h4>'
       . '<ul>'
       . '<li><a href="/?pagename=giai-phap-lap-dat">Giải pháp &amp; Bảng giá</a></li>'
       . '<li><a href="/?pagename=gioi-thieu">Giới thiệu &amp; Quy trình</a></li>'
       . '<li><a href="/?pagename=chinh-sach-bao-hanh">Chính sách Bảo hành 24T</a></li>'
       . '<li><a href="/?page_id=13">Đăng ký Khảo sát miễn phí</a></li>'
       . '</ul>'
       . '</div>'
       . '<div>'
       . '<h4>HỆ THỐNG CRM ĐỒNG BỘ</h4>'
       . '<p>Website kết nối trực tiếp với <strong>Odoo 20 Enterprise CRM</strong> thông qua REST JSON-2 API &amp; Webhook:</p>'
       . '<p>• Form liên hệ → Tự động tạo Lead<br>• Đơn WooCommerce → Tự động tạo Sale Order (WC-xxx)<br>• Bảo hành điện tử theo Serial</p>'
       . '</div>'
       . '</div>'
       . '<div class="vv-footer-bottom">© 2026 VietVision Security (Nhóm 14 - EC213.R11 UIT). Hệ thống demo đồ án CRM.</div>';
}, 20);
