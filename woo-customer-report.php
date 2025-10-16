<?php
/*
Plugin Name: Woo Customer Report
Plugin URI: https://aryanplv.ir
Description: نمایش گزارش مشتری‌ها و سفارش‌ها با فیلتر وضعیت، تعداد و تاریخ
Version: 1.0
Author: نام شما
Author URI: https://aryanplv.ir
License: GPL-2.0-or-later
Text Domain: woo-customer-report
*/

// ======== تابع اصلی با پشتیبانی از فیلتر وضعیت، تعداد، تاریخ و کاربران مهمان ========
function get_filtered_customers($status_filter = '', $min_orders = 1, $start_date = '', $end_date = '') {
    global $wpdb;

    $wpdb->query("SET SESSION group_concat_max_len = 10000");

    $status_condition = '';
    if (!empty($status_filter)) {
        $status_condition = $wpdb->prepare("AND p.post_status = %s", $status_filter);
    }

    $date_condition = '';
    if (!empty($start_date)) {
        $date_condition .= $wpdb->prepare(" AND p.post_date >= %s", $start_date . ' 00:00:00');
    }
    if (!empty($end_date)) {
        $date_condition .= $wpdb->prepare(" AND p.post_date <= %s", $end_date . ' 23:59:59');
    }

    $query = "
        SELECT 
            CASE 
                WHEN cu.meta_value > 0 THEN cu.meta_value
                ELSE CONCAT(
                    'guest_',
                    COALESCE(NULLIF(ph.meta_value, ''), p.ID)
                )
            END AS unique_id,
            MAX(cu.meta_value) AS user_id,
            COUNT(p.ID) AS order_count,
            GROUP_CONCAT(DISTINCT p.post_status) AS statuses,
            MAX(ph.meta_value) AS phone,
            MAX(fn.meta_value) AS first_name,
            MAX(ln.meta_value) AS last_name
        FROM {$wpdb->posts} p
        LEFT JOIN {$wpdb->postmeta} cu ON cu.post_id = p.ID AND cu.meta_key = '_customer_user'
        LEFT JOIN {$wpdb->postmeta} ph ON ph.post_id = p.ID AND ph.meta_key = '_billing_phone'
        LEFT JOIN {$wpdb->postmeta} fn ON fn.post_id = p.ID AND fn.meta_key = '_billing_first_name'
        LEFT JOIN {$wpdb->postmeta} ln ON ln.post_id = p.ID AND ln.meta_key = '_billing_last_name'
        WHERE p.post_type = 'shop_order'
        $status_condition
        $date_condition
        GROUP BY unique_id
        HAVING order_count >= %d
        ORDER BY order_count DESC
    ";

    $results = $wpdb->get_results($wpdb->prepare($query, $min_orders));

    $customers = [];
    foreach ($results as $row) {
        $user = $row->user_id ? get_userdata($row->user_id) : null;

        $statuses = str_replace(
            ['wc-completed', 'wc-deliver', 'wc-processing', 'wc-cancelled'],
            ['تکمیل‌شده', 'تحویل‌شده', 'در حال پردازش', 'لغوشده'],
            $row->statuses
        );

        $name = trim($row->first_name . ' ' . $row->last_name);
        if (empty($name) && $user) $name = $user->display_name;
        if (empty($name)) $name = '—';

        $role = $user ? implode(', ', $user->roles) : 'مهمان';

        $customers[] = [
            'name'        => $name,
            'phone'       => $row->phone ?: '—',
            'order_count' => $row->order_count,
            'statuses'    => $statuses,
            'role'        => $role,
        ];
    }

    return $customers;
}

// ======== تابع برای دریافت تمام سفارش‌ها ========
function get_all_orders($status_filter = '', $start_date = '', $end_date = '') {
    global $wpdb;

    $status_condition = '';
    if (!empty($status_filter)) {
        $status_condition = $wpdb->prepare("AND p.post_status = %s", $status_filter);
    }

    $date_condition = '';
    if (!empty($start_date)) {
        $date_condition .= $wpdb->prepare(" AND p.post_date >= %s", $start_date . ' 00:00:00');
    }
    if (!empty($end_date)) {
        $date_condition .= $wpdb->prepare(" AND p.post_date <= %s", $end_date . ' 23:59:59');
    }

    $query = "
        SELECT 
            p.ID as order_id,
            p.post_date,
            cu.meta_value AS user_id,
            ph.meta_value AS phone,
            fn.meta_value AS first_name,
            ln.meta_value AS last_name,
            p.post_status
        FROM {$wpdb->posts} p
        LEFT JOIN {$wpdb->postmeta} cu ON cu.post_id = p.ID AND cu.meta_key = '_customer_user'
        LEFT JOIN {$wpdb->postmeta} ph ON ph.post_id = p.ID AND ph.meta_key = '_billing_phone'
        LEFT JOIN {$wpdb->postmeta} fn ON fn.post_id = p.ID AND fn.meta_key = '_billing_first_name'
        LEFT JOIN {$wpdb->postmeta} ln ON ln.post_id = p.ID AND ln.meta_key = '_billing_last_name'
        WHERE p.post_type = 'shop_order'
        $status_condition
        $date_condition
        ORDER BY p.post_date DESC
    ";

    return $wpdb->get_results($query);
}

// ======== شورت‌کد با قابلیت نمایش همه سفارش‌ها بدون ستون ایمیل =========
add_shortcode('filter_customers', function() {
    $status_filter = isset($_GET['status_filter']) ? sanitize_text_field($_GET['status_filter']) : '';
    $min_orders   = isset($_GET['min_orders']) ? intval($_GET['min_orders']) : 1;
    $start_date   = isset($_GET['start_date']) ? sanitize_text_field($_GET['start_date']) : '';
    $end_date     = isset($_GET['end_date']) ? sanitize_text_field($_GET['end_date']) : '';

    $show_all_orders = isset($_GET['show_all_orders']) && $_GET['show_all_orders'] == '1';

    ob_start(); ?>

    <form method="get" style="margin-bottom:20px;background:#f9f9f9;padding:10px;border-radius:8px;">
        <label>وضعیت سفارش:
            <select name="status_filter">
                <option value="">همه وضعیت‌ها</option>
                <option value="wc-completed" <?php selected($status_filter, 'wc-completed'); ?>>تکمیل‌شده</option>
                <option value="wc-deliver" <?php selected($status_filter, 'wc-deliver'); ?>>تحویل‌شده</option>
                <option value="wc-processing" <?php selected($status_filter, 'wc-processing'); ?>>در حال پردازش</option>
                <option value="wc-cancelled" <?php selected($status_filter, 'wc-cancelled'); ?>>لغوشده</option>
            </select>
        </label>

        <label style="margin-right:10px;">
            حداقل تعداد سفارش:
            <input type="number" name="min_orders" value="<?php echo esc_attr($min_orders); ?>" min="1" style="width:60px;">
        </label>

        <label>از تاریخ:
            <input type="date" name="start_date" value="<?php echo esc_attr($start_date); ?>">
        </label>
        <label>تا تاریخ:
            <input type="date" name="end_date" value="<?php echo esc_attr($end_date); ?>">
        </label>

        <button type="submit" style="background:#2271b1;color:#fff;padding:6px 15px;border:none;border-radius:5px;cursor:pointer;">🔍 فیلتر</button>

        <a href="?export_customers_csv=1&status_filter=<?php echo esc_attr($status_filter); ?>&min_orders=<?php echo esc_attr($min_orders); ?>&start_date=<?php echo esc_attr($start_date); ?>&end_date=<?php echo esc_attr($end_date); ?>" style="background:#16a34a;color:#fff;padding:6px 15px;border-radius:5px;text-decoration:none;margin-right:10px;">⬇️ دانلود CSV</a>

        <a href="?show_all_orders=1&status_filter=<?php echo esc_attr($status_filter); ?>&start_date=<?php echo esc_attr($start_date); ?>&end_date=<?php echo esc_attr($end_date); ?>" style="background:#f59e0b;color:#fff;padding:6px 15px;border-radius:5px;text-decoration:none;margin-left:10px;">📄 نمایش همه سفارش‌ها</a>
    </form>

    <?php if ($show_all_orders) :
        $orders = get_all_orders($status_filter, $start_date, $end_date);
        if(empty($orders)): ?>
            <p>هیچ سفارشی یافت نشد.</p>
        <?php else: ?>
            <table class="customer-table" style="width:100%;border-collapse:collapse;font-family:sans-serif;">
                <tr>
                    <th>#</th>
                    <th>شماره سفارش</th>
                    <th>نام مشتری</th>
                    <th>شماره موبایل</th>
                    <th>وضعیت</th>
                    <th>تاریخ سفارش</th>
                </tr>
                <?php $i=1; foreach($orders as $o):
                    $name = trim($o->first_name . ' ' . $o->last_name);
                    if(empty($name) && $o->user_id){
                        $user = get_userdata($o->user_id);
                        $name = $user ? $user->display_name : '—';
                    }
                    if(empty($name)) $name='—';

                    $statuses = str_replace(
                        ['wc-completed', 'wc-deliver', 'wc-processing', 'wc-cancelled'],
                        ['تکمیل‌شده', 'تحویل‌شده', 'در حال پردازش', 'لغوشده'],
                        $o->post_status
                    );
                    ?>
                    <tr>
                        <td><?php echo $i++; ?></td>
                        <td><?php echo $o->order_id; ?></td>
                        <td><?php echo esc_html($name); ?></td>
                        <td><?php echo esc_html($o->phone ?: '—'); ?></td>
                        <td><?php echo esc_html($statuses); ?></td>
                        <td><?php echo esc_html($o->post_date); ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif;
    else:
        $customers = get_filtered_customers($status_filter, $min_orders, $start_date, $end_date);

        if(empty($customers)): ?>
            <p>هیچ مشتری یافت نشد.</p>
        <?php else:
            $total_customers = count($customers);
            $total_orders = array_sum(array_column($customers,'order_count')); ?>
            <div style="margin-bottom:15px;padding:10px;background:#e0f2fe;border-radius:8px;text-align:center;">
                <strong>📊 تعداد کل مشتری‌ها:</strong> <?php echo number_format($total_customers); ?> نفر &nbsp; | &nbsp;
                <strong>🛒 مجموع سفارش‌ها:</strong> <?php echo number_format($total_orders); ?> عدد
            </div>
            <table class="customer-table">
                <tr>
                    <th>#</th>
                    <th>نام</th>
                    <th>شماره موبایل</th>
                    <th>نقش</th>
                    <th>تعداد سفارش</th>
                    <th>وضعیت‌ها</th>
                </tr>
                <?php $i=1; foreach($customers as $c): ?>
                    <tr>
                        <td><?php echo $i++; ?></td>
                        <td><?php echo esc_html($c['name']); ?></td>
                        <td><?php echo esc_html($c['phone']); ?></td>
                        <td><?php echo esc_html($c['role']); ?></td>
                        <td><?php echo esc_html($c['order_count']); ?></td>
                        <td class="statuses" title="<?php echo esc_attr($c['statuses']); ?>"><?php echo esc_html($c['statuses']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif;
    endif;

    return ob_get_clean();
});
