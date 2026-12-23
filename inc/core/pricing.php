<?php
if (!defined('ABSPATH')) {
    exit;
}

function zigurat_pricing_normalize_digits($value)
{
    return strtr((string) $value, array(
        '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
        '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
    ));
}

function zigurat_pricing_money($value)
{
    $normalized = preg_replace('/[^0-9]/', '', zigurat_pricing_normalize_digits($value));
    return max(0, (int) $normalized);
}

function zigurat_pricing_decimal($value)
{
    $normalized = str_replace(array(',', '،', '٫'), '.', zigurat_pricing_normalize_digits($value));
    $normalized = preg_replace('/[^0-9.]/', '', $normalized);
    return max(0, (float) $normalized);
}

/**
 * درصد مشترک بیمه و مالیات را می‌خواند. داده‌های قدیمیِ دارای دو درصد جدا
 * به درصد معادل تبدیل می‌شوند تا نتیجه محاسبات ذخیره‌شده تغییر ناگهانی نکند.
 */
function zigurat_pricing_insurance_tax_percent($data)
{
    $data = is_array($data) ? $data : array();
    if (array_key_exists('insurance_tax_percent', $data)) {
        return min(1000, zigurat_pricing_decimal($data['insurance_tax_percent']));
    }

    $insurance = min(1000, zigurat_pricing_decimal($data['insurance_percent'] ?? 0));
    $tax = min(1000, zigurat_pricing_decimal($data['tax_percent'] ?? 0));
    return min(1000, round(((1 + ($insurance / 100)) * (1 + ($tax / 100)) - 1) * 100, 4));
}

function zigurat_get_lightbox_pricing_settings()
{
    $defaults = array(
        'textile_sqm_rate' => 0,
        'stitching_perimeter_rate' => 0,
        'mdf_sqm_rate' => 0,
        'pvc_sqm_rate' => 0,
        'frameless_bar_rate' => 0,
        'frameless_bar_length' => 6,
        'smd_bar_rate' => 0,
        'smd_current_per_bar' => 1,
        'smd_voltage' => 12,
        'transformer_reserve_percent' => 20,
        'wire_rate' => 0,
        'corner_connector_rate' => 0,
        'transformer_60_rate' => 0,
        'transformer_100_rate' => 0,
        'transformer_120_rate' => 0,
        'transformer_200_rate' => 0,
        'transformer_300_rate' => 0,
        'transformer_400_rate' => 0,
        'updated_at' => '',
        'updated_by' => 0,
    );
    return wp_parse_args(get_option('zigurat_lightbox_pricing', array()), $defaults);
}

function zigurat_save_lightbox_pricing_settings($data)
{
    if (!zigurat_is_manager()) {
        return new WP_Error('forbidden', 'دسترسی به تنظیمات محاسبه قیمت مجاز نیست.');
    }
    $settings = zigurat_get_lightbox_pricing_settings();
    foreach (array('textile_sqm_rate','stitching_perimeter_rate','mdf_sqm_rate','pvc_sqm_rate','frameless_bar_rate','smd_bar_rate','wire_rate','corner_connector_rate') as $key) {
        $settings[$key] = zigurat_pricing_money($data[$key] ?? 0);
    }
    foreach (array('frameless_bar_length','smd_current_per_bar') as $key) {
        $settings[$key] = max(0.1, zigurat_pricing_decimal($data[$key] ?? $settings[$key]));
    }
    $requested_smd_voltage = (int) ($data['smd_voltage'] ?? 12);
    $settings['smd_voltage'] = in_array($requested_smd_voltage, array(12, 24), true) ? $requested_smd_voltage : 12;
    $settings['transformer_reserve_percent'] = min(100, zigurat_pricing_decimal($data['transformer_reserve_percent'] ?? 20));
    foreach (array(400,300,200,120,100,60) as $watts) {
        $settings['transformer_' . $watts . '_rate'] = zigurat_pricing_money($data['transformer_' . $watts . '_rate'] ?? 0);
        unset($settings['transformer_' . $watts . '_capacity']);
    }
    unset($settings['smd_bar_length']);
    unset($settings['smd_watts_per_bar']);
    unset($settings['frameless_waste_percent']);
    $settings['updated_at'] = current_time('mysql');
    $settings['updated_by'] = get_current_user_id();
    update_option('zigurat_lightbox_pricing', $settings, false);
    return $settings;
}

function zigurat_ajax_save_lightbox_pricing_settings()
{
    check_ajax_referer('zigurat_lightbox_rates', 'nonce');
    $result = zigurat_save_lightbox_pricing_settings($_POST);
    if (is_wp_error($result)) {
        wp_send_json_error(array('message' => $result->get_error_message()), 403);
    }
    wp_send_json_success($result);
}
add_action('wp_ajax_zigurat_save_lightbox_rates', 'zigurat_ajax_save_lightbox_pricing_settings');

function zigurat_get_lightbox_last_costs()
{
    $defaults = array(
        'installation_mode' => 'fixed',
        'installation' => 0,
        'travel' => 0,
        'smd_spacing_cm' => 10,
        'back_material' => 'mdf',
        'profit_percent' => 0,
    );
    return wp_parse_args(get_option('zigurat_lightbox_last_costs', array()), $defaults);
}

function zigurat_save_lightbox_last_costs($data)
{
    if (!zigurat_is_manager()) {
        return new WP_Error('forbidden', 'دسترسی به ذخیره هزینه‌ها مجاز نیست.');
    }
    $mode = sanitize_key($data['installation_mode'] ?? 'fixed');
    $back_material = sanitize_key($data['back_material'] ?? 'mdf');
    $costs = array(
        'installation_mode' => in_array($mode, array('fixed', 'perimeter'), true) ? $mode : 'fixed',
        'back_material' => in_array($back_material, array('pvc', 'mdf'), true) ? $back_material : 'mdf',
        'installation' => zigurat_pricing_money($data['installation'] ?? 0),
        'travel' => zigurat_pricing_money($data['travel'] ?? 0),
        'smd_spacing_cm' => max(1, zigurat_pricing_decimal($data['smd_spacing_cm'] ?? 10)),
        'profit_percent' => min(1000, zigurat_pricing_decimal($data['profit_percent'] ?? 0)),
    );
    update_option('zigurat_lightbox_last_costs', $costs, false);
    return $costs;
}

function zigurat_ajax_save_lightbox_last_costs()
{
    check_ajax_referer('zigurat_lightbox_last_costs', 'nonce');
    $result = zigurat_save_lightbox_last_costs($_POST);
    if (is_wp_error($result)) {
        wp_send_json_error(array('message' => $result->get_error_message()), 403);
    }
    wp_send_json_success($result);
}
add_action('wp_ajax_zigurat_save_lightbox_last_costs', 'zigurat_ajax_save_lightbox_last_costs');

/** برآورد برش چهار ضلع فریم‌لس و پرت واقعی باقی‌مانده در شاخه‌ها. */
function zigurat_plan_lightbox_frameless_bars($length, $width, $bar_length)
{
    $bar_length = max(0.1, (float) $bar_length);
    $cuts = array();
    foreach (array((float) $length, (float) $length, (float) $width, (float) $width) as $side) {
        while ($side > $bar_length + 0.000001) {
            $cuts[] = $bar_length;
            $side -= $bar_length;
        }
        if ($side > 0.000001) $cuts[] = $side;
    }
    rsort($cuts, SORT_NUMERIC);
    $remaining = array();
    foreach ($cuts as $cut) {
        $placed = false;
        foreach ($remaining as $index => $space) {
            if ($space + 0.000001 < $cut) continue;
            $remaining[$index] = max(0, $space - $cut);
            $placed = true;
            break;
        }
        if (!$placed) $remaining[] = max(0, $bar_length - $cut);
    }
    return array('bars' => count($remaining), 'waste_m' => array_sum($remaining));
}

/** محاسبه مرجع سمت سرور؛ رابط کاربری همین فرمول را به‌صورت لحظه‌ای اجرا می‌کند. */
function zigurat_calculate_lightbox_price($data, $settings = null)
{
    $settings = is_array($settings) ? $settings : zigurat_get_lightbox_pricing_settings();
    $length = zigurat_pricing_decimal($data['length'] ?? 0);
    $width = zigurat_pricing_decimal($data['width'] ?? 0);
    if ($length <= 0 || $width <= 0) {
        return new WP_Error('invalid_dimensions', 'طول و عرض باید بیشتر از صفر باشند.');
    }

    $area = $length * $width;
    $perimeter = 2 * ($length + $width);
    $textile = (int) round($area * (int) ($settings['textile_sqm_rate'] ?? 0));
    $stitching = (int) round($perimeter * (int) ($settings['stitching_perimeter_rate'] ?? 0));
    $back_material = sanitize_key($data['back_material'] ?? 'mdf');
    $back_material = $back_material === 'pvc' ? 'pvc' : 'mdf';
    $mdf = $back_material === 'mdf' ? (int) round($area * (int) ($settings['mdf_sqm_rate'] ?? 0)) : 0;
    $pvc = $back_material === 'pvc' ? (int) round($area * (int) ($settings['pvc_sqm_rate'] ?? 0)) : 0;
    $bar_length = max(0.1, (float) ($settings['frameless_bar_length'] ?? 6));
    $frameless_plan = zigurat_plan_lightbox_frameless_bars($length, $width, $bar_length);
    $frameless_bars = $frameless_plan['bars'];
    $frameless_waste_m = $frameless_plan['waste_m'];
    $frameless = $frameless_bars * (int) ($settings['frameless_bar_rate'] ?? 0);
    $spacing_cm = max(1, zigurat_pricing_decimal($data['smd_spacing_cm'] ?? 10));
    $smd_rows = (int) ceil(($width * 100) / $spacing_cm);
    $smd_meters = $smd_rows * $length;
    $smd_bars = (int) ceil($smd_meters);
    $smd = $smd_bars * (int) ($settings['smd_bar_rate'] ?? 0);
    $smd_current_per_bar = max(0.1, (float) ($settings['smd_current_per_bar'] ?? 1));
    $smd_voltage = in_array((int) ($settings['smd_voltage'] ?? 12), array(12, 24), true) ? (int) $settings['smd_voltage'] : 12;
    $smd_current = $smd_bars * $smd_current_per_bar;
    $transformer_reserve_percent = min(100, max(0, (float) ($settings['transformer_reserve_percent'] ?? 20)));
    $transformer_required_watts = (int) ceil($smd_current * $smd_voltage * (1 + $transformer_reserve_percent / 100));
    $transformer_types = array();
    foreach (array(400,300,200,120,100,60) as $watts) {
        $transformer_types[] = array(
            'watts' => $watts,
            'capacity' => $watts,
            'rate' => (int) ($settings['transformer_' . $watts . '_rate'] ?? 0),
        );
    }
    $target_capacity = $transformer_required_watts;
    $max_capacity = 1;
    foreach ($transformer_types as &$type) {
        $type['capacity_units'] = (int) $type['capacity'];
        $max_capacity = max($max_capacity, $type['capacity_units']);
    }
    unset($type);
    $prefer_transformer_quantities = function ($candidate, $current) {
        foreach ($candidate as $index => $quantity) {
            if ($quantity !== $current[$index]) return $quantity > $current[$index];
        }
        return false;
    };
    $limit = $target_capacity + $max_capacity - 1;
    $plans = array(0 => array('count' => 0, 'quantities' => array_fill(0, count($transformer_types), 0)));
    for ($capacity = 0; $capacity <= $limit; $capacity++) {
        if (!isset($plans[$capacity])) continue;
        foreach ($transformer_types as $type_index => $type) {
            $next = $capacity + $type['capacity_units'];
            if ($next > $limit) continue;
            $candidate = $plans[$capacity];
            $candidate['count']++;
            $candidate['quantities'][$type_index]++;
            if (!isset($plans[$next]) || $candidate['count'] < $plans[$next]['count'] || ($candidate['count'] === $plans[$next]['count'] && $prefer_transformer_quantities($candidate['quantities'], $plans[$next]['quantities']))) $plans[$next] = $candidate;
        }
    }
    $selected = null;
    for ($capacity = $target_capacity; $capacity <= $limit; $capacity++) {
        if (!isset($plans[$capacity])) continue;
        $candidate = $plans[$capacity];
        if ($selected === null || $candidate['count'] < $selected['count'] || ($candidate['count'] === $selected['count'] && $capacity < $selected['capacity_units']) || ($candidate['count'] === $selected['count'] && $capacity === $selected['capacity_units'] && $prefer_transformer_quantities($candidate['quantities'], $selected['quantities']))) {
            $selected = $candidate + array('capacity_units' => $capacity);
        }
    }
    $transformer_count = $selected ? $selected['count'] : 0;
    $transformer_cost = 0;
    if ($selected) {
        foreach ($selected['quantities'] as $type_index => $quantity) {
            $transformer_cost += $quantity * $transformer_types[$type_index]['rate'];
        }
    }
    $corner_connector_count = 4;
    $corner_connector_count += $length > $bar_length ? 2 : 0;
    $corner_connector_count += $width > $bar_length ? 2 : 0;
    $corner_connectors = $corner_connector_count * (int) ($settings['corner_connector_rate'] ?? 0);
    $wire_length = $length + $width;
    $wire = (int) round($wire_length * (int) ($settings['wire_rate'] ?? 0));
    $installation_mode = sanitize_key($data['installation_mode'] ?? 'fixed');
    $installation_mode = $installation_mode === 'perimeter' ? 'perimeter' : 'fixed';
    $installation_input = zigurat_pricing_money($data['installation'] ?? 0);
    $installation = $installation_mode === 'perimeter' ? (int) round($perimeter * $installation_input) : $installation_input;
    $travel = zigurat_pricing_money($data['travel'] ?? 0);
    $profit_percent = min(1000, zigurat_pricing_decimal($data['profit_percent'] ?? 0));
    $base_price = $textile + $stitching + $mdf + $pvc + $frameless + $smd + $transformer_cost + $wire + $corner_connectors + $installation + $travel;
    $subtotal = $base_price;
    $profit_amount = (int) round($subtotal * $profit_percent / 100);

    return array(
        'area_sqm' => $area,
        'perimeter_m' => $perimeter,
        'textile' => $textile,
        'stitching' => $stitching,
        'back_material' => $back_material,
        'mdf' => $mdf,
        'pvc' => $pvc,
        'frameless_bars' => $frameless_bars,
        'frameless_waste_m' => $frameless_waste_m,
        'frameless' => $frameless,
        'smd_rows' => $smd_rows,
        'smd_meters' => $smd_meters,
        'smd_bars' => $smd_bars,
        'smd_current_per_bar' => $smd_current_per_bar,
        'smd_current' => $smd_current,
        'smd_voltage' => $smd_voltage,
        'smd' => $smd,
        'transformer_count' => $transformer_count,
        'transformer_capacity_watts' => $selected ? $selected['capacity_units'] : 0,
        'transformer_required_watts' => $transformer_required_watts,
        'transformer' => $transformer_cost,
        'wire_length_m' => $wire_length,
        'wire' => $wire,
        'corner_connector_count' => $corner_connector_count,
        'corner_connectors' => $corner_connectors,
        'installation_mode' => $installation_mode,
        'installation_rate_or_amount' => $installation_input,
        'installation' => $installation,
        'travel' => $travel,
        'base_price' => $base_price,
        'extra_costs' => $installation + $travel,
        'subtotal' => $subtotal,
        'profit_percent' => $profit_percent,
        'profit_amount' => $profit_amount,
        'final_price' => $subtotal + $profit_amount,
    );
}

function zigurat_get_composite_pricing_settings()
{
    $defaults = array(
        'iron_rate' => 0,
        'composite_rate' => 0,
        'installer_rate' => 0,
        'supplies_rate' => 0,
        'updated_at' => '',
        'updated_by' => 0,
    );
    return wp_parse_args(get_option('zigurat_composite_pricing', array()), $defaults);
}

function zigurat_save_composite_pricing_settings($data)
{
    if (!zigurat_is_manager()) {
        return new WP_Error('forbidden', 'دسترسی به تنظیمات محاسبه قیمت مجاز نیست.');
    }
    $settings = array(
        'iron_rate' => zigurat_pricing_money($data['iron_rate'] ?? 0),
        'composite_rate' => zigurat_pricing_money($data['composite_rate'] ?? 0),
        'installer_rate' => zigurat_pricing_money($data['installer_rate'] ?? 0),
        'supplies_rate' => zigurat_pricing_money($data['supplies_rate'] ?? 0),
        'updated_at' => current_time('mysql'),
        'updated_by' => get_current_user_id(),
    );
    update_option('zigurat_composite_pricing', $settings, false);
    return $settings;
}

function zigurat_ajax_save_composite_pricing_settings()
{
    check_ajax_referer('zigurat_composite_rates', 'nonce');
    $result = zigurat_save_composite_pricing_settings($_POST);
    if (is_wp_error($result)) {
        wp_send_json_error(array('message' => $result->get_error_message()), 403);
    }
    wp_send_json_success($result);
}
add_action('wp_ajax_zigurat_save_composite_rates', 'zigurat_ajax_save_composite_pricing_settings');

function zigurat_get_composite_last_values()
{
    $defaults = array(
        'length' => 0,
        'width' => 0,
        'drip_depth' => 0,
        'drip_start_fold' => 15,
        'drip_end_fold' => 15,
        'bottom_depth' => 0,
        'side_depth' => 0,
        'side_count' => 2,
        'fold_left' => 4,
        'fold_right' => 4,
        'fold_top' => 4,
        'fold_bottom' => 4,
        'bottom_fold_left' => 4,
        'bottom_fold_right' => 4,
        'bottom_fold_top' => 4,
        'bottom_fold_bottom' => 4,
        'iron_basis' => 'purchased_area',
        'installer_basis' => 'purchased_area',
        'supplies_basis' => 'purchased_area',
        'freight' => 0,
        'bracing_cost' => 0,
        'profit_percent' => 0,
        'insurance_tax_percent' => 0,
    );
    $stored = get_option('zigurat_composite_last_values', array());
    $stored = is_array($stored) ? $stored : array();
    if (!array_key_exists('insurance_tax_percent', $stored)) {
        $stored['insurance_tax_percent'] = zigurat_pricing_insurance_tax_percent($stored);
    }
    return wp_parse_args($stored, $defaults);
}

function zigurat_save_composite_last_values($data)
{
    if (!zigurat_is_manager()) {
        return new WP_Error('forbidden', 'دسترسی به ذخیره مقادیر محاسبه مجاز نیست.');
    }
    $values = array(
        'length' => zigurat_pricing_decimal($data['length'] ?? 0),
        'width' => zigurat_pricing_decimal($data['width'] ?? 0),
        'drip_depth' => zigurat_pricing_decimal($data['drip_depth'] ?? 0),
        'drip_start_fold' => zigurat_pricing_decimal($data['drip_start_fold'] ?? 15),
        'drip_end_fold' => zigurat_pricing_decimal($data['drip_end_fold'] ?? 15),
        'bottom_depth' => zigurat_pricing_decimal($data['bottom_depth'] ?? 0),
        'side_depth' => zigurat_pricing_decimal($data['side_depth'] ?? 0),
        'side_count' => absint($data['side_count'] ?? 2) === 2 ? 2 : 1,
        'fold_left' => zigurat_pricing_decimal($data['fold_left'] ?? 4),
        'fold_right' => zigurat_pricing_decimal($data['fold_right'] ?? 4),
        'fold_top' => zigurat_pricing_decimal($data['fold_top'] ?? 4),
        'fold_bottom' => zigurat_pricing_decimal($data['fold_bottom'] ?? 4),
        'bottom_fold_left' => zigurat_pricing_decimal($data['bottom_fold_left'] ?? 4),
        'bottom_fold_right' => zigurat_pricing_decimal($data['bottom_fold_right'] ?? 4),
        'bottom_fold_top' => zigurat_pricing_decimal($data['bottom_fold_top'] ?? 4),
        'bottom_fold_bottom' => zigurat_pricing_decimal($data['bottom_fold_bottom'] ?? 4),
        'iron_basis' => in_array(($data['iron_basis'] ?? ''), array('visible_area', 'purchased_area'), true) ? $data['iron_basis'] : 'purchased_area',
        'installer_basis' => in_array(($data['installer_basis'] ?? ''), array('visible_area', 'purchased_area'), true) ? $data['installer_basis'] : 'purchased_area',
        'supplies_basis' => in_array(($data['supplies_basis'] ?? ''), array('visible_area', 'purchased_area'), true) ? $data['supplies_basis'] : 'purchased_area',
        'freight' => zigurat_pricing_money($data['freight'] ?? 0),
        'bracing_cost' => zigurat_pricing_money($data['bracing_cost'] ?? 0),
        'profit_percent' => min(1000, zigurat_pricing_decimal($data['profit_percent'] ?? 0)),
        'insurance_tax_percent' => zigurat_pricing_insurance_tax_percent($data),
    );
    update_option('zigurat_composite_last_values', $values, false);
    return $values;
}

function zigurat_ajax_save_composite_last_values()
{
    check_ajax_referer('zigurat_composite_last_values', 'nonce');
    $result = zigurat_save_composite_last_values($_POST);
    if (is_wp_error($result)) {
        wp_send_json_error(array('message' => $result->get_error_message()), 403);
    }
    wp_send_json_success($result);
}
add_action('wp_ajax_zigurat_save_composite_last_values', 'zigurat_ajax_save_composite_last_values');

/** محاسبه مرجع قیمت کامپوزیت؛ درصد مشترک بیمه و مالیات پس از سود اعمال می‌شود. */
function zigurat_calculate_composite_price($data, $settings = null)
{
    $settings = is_array($settings) ? $settings : zigurat_get_composite_pricing_settings();
    $length = zigurat_pricing_decimal($data['length'] ?? 0) / 100;
    $width = zigurat_pricing_decimal($data['width'] ?? 0) / 100;
    if ($length <= 0 || $width <= 0) {
        return new WP_Error('invalid_dimensions', 'طول و عرض باید بیشتر از صفر باشند.');
    }

    $sheet_width = 3200.0;
    $sheet_height = 1250.0;
    $sheet_area = 4.0;
    $cut_gap = 4.0;
    $drip_depth = zigurat_pricing_decimal($data['drip_depth'] ?? 0) / 100;
    $drip_start_fold_mm = zigurat_pricing_decimal($data['drip_start_fold'] ?? 15) * 10;
    $drip_end_fold_mm = zigurat_pricing_decimal($data['drip_end_fold'] ?? 15) * 10;
    $bottom_depth = zigurat_pricing_decimal($data['bottom_depth'] ?? 0) / 100;
    $side_depth = zigurat_pricing_decimal($data['side_depth'] ?? 0) / 100;
    $side_count = absint($data['side_count'] ?? 2) === 1 ? 1 : 2;
    $legacy_allowance = zigurat_pricing_decimal($data['install_allowance'] ?? 8);
    $fold_left = zigurat_pricing_decimal($data['fold_left'] ?? ($legacy_allowance / 2));
    $fold_right = zigurat_pricing_decimal($data['fold_right'] ?? ($legacy_allowance / 2));
    $fold_top = zigurat_pricing_decimal($data['fold_top'] ?? ($legacy_allowance / 2));
    $fold_bottom = zigurat_pricing_decimal($data['fold_bottom'] ?? ($legacy_allowance / 2));
    $horizontal_allowance_mm = ($fold_left + $fold_right) * 10;
    $vertical_allowance_mm = ($fold_top + $fold_bottom) * 10;
    $bottom_horizontal_allowance_mm = (zigurat_pricing_decimal($data['bottom_fold_left'] ?? ($legacy_allowance / 2)) + zigurat_pricing_decimal($data['bottom_fold_right'] ?? ($legacy_allowance / 2))) * 10;
    $bottom_vertical_allowance_mm = (zigurat_pricing_decimal($data['bottom_fold_top'] ?? ($legacy_allowance / 2)) + zigurat_pricing_decimal($data['bottom_fold_bottom'] ?? ($legacy_allowance / 2))) * 10;
    $face_horizontal_rows = max(1, (int) ceil(($width * 1000) / max(1, $sheet_width - $vertical_allowance_mm)));
    $face_horizontal_seams = max(0, $face_horizontal_rows - 1);
    $face_area = $length * $width;
    $area = $face_area + ($length * $drip_depth) + ($length * $bottom_depth) + ($side_count * $width * $side_depth);

    $split_surface = static function ($surface_width, $surface_height, $type, $forced_direction = '', $custom_horizontal_allowance_mm = null, $custom_vertical_allowance_mm = null) use ($sheet_width, $sheet_height, $horizontal_allowance_mm, $vertical_allowance_mm) {
        if ($surface_width <= 0 || $surface_height <= 0) {
            return array();
        }
        $part_horizontal_allowance_mm = $custom_horizontal_allowance_mm === null ? $horizontal_allowance_mm : max(0, $custom_horizontal_allowance_mm);
        $part_vertical_allowance_mm = $custom_vertical_allowance_mm === null ? $vertical_allowance_mm : max(0, $custom_vertical_allowance_mm);
        $usable_sheet_width = max(1, $sheet_width - $part_horizontal_allowance_mm);
        $usable_sheet_height = max(1, $sheet_height - $part_vertical_allowance_mm);
        $rotated_usable_width = max(1, $sheet_height - $part_horizontal_allowance_mm);
        $rotated_usable_height = max(1, $sheet_width - $part_vertical_allowance_mm);
        $variants = $type === 'face'
            ? array($surface_height + $part_vertical_allowance_mm <= $sheet_height
                ? array('columns'=>(int) ceil($surface_width / $usable_sheet_width), 'rows'=>(int) ceil($surface_height / $usable_sheet_height), 'part_width'=>$usable_sheet_width, 'part_height'=>$usable_sheet_height)
                : array('columns'=>(int) ceil($surface_width / $rotated_usable_width), 'rows'=>(int) ceil($surface_height / $rotated_usable_height), 'part_width'=>$rotated_usable_width, 'part_height'=>$rotated_usable_height))
            : ($forced_direction === 'vertical'
                ? array(array('columns'=>(int) ceil($surface_width / $rotated_usable_width), 'rows'=>(int) ceil($surface_height / $rotated_usable_height), 'part_width'=>$rotated_usable_width, 'part_height'=>$rotated_usable_height))
                : ($forced_direction === 'horizontal'
                    ? array(array('columns'=>(int) ceil($surface_width / $usable_sheet_width), 'rows'=>(int) ceil($surface_height / $usable_sheet_height), 'part_width'=>$usable_sheet_width, 'part_height'=>$usable_sheet_height))
                    : array(
                array('columns'=>(int) ceil($surface_width / $usable_sheet_width), 'rows'=>(int) ceil($surface_height / $usable_sheet_height), 'part_width'=>$usable_sheet_width, 'part_height'=>$usable_sheet_height),
                array('columns'=>(int) ceil($surface_width / $rotated_usable_width), 'rows'=>(int) ceil($surface_height / $rotated_usable_height), 'part_width'=>$rotated_usable_width, 'part_height'=>$rotated_usable_height),
                    )));
        foreach ($variants as &$variant) {
            $variant['count'] = $variant['columns'] * $variant['rows'];
            $variant['seams'] = (($variant['columns'] - 1) * $surface_height) + (($variant['rows'] - 1) * $surface_width);
        }
        unset($variant);
        usort($variants, static function ($a, $b) {
            return ($a['count'] <=> $b['count']) ?: ($a['seams'] <=> $b['seams']);
        });
        $chosen = $variants[0];
        $parts = array();
        for ($row = 0; $row < $chosen['rows']; ++$row) {
            for ($column = 0; $column < $chosen['columns']; ++$column) {
                $part_width = min($chosen['part_width'], $surface_width - ($chosen['part_width'] * $column));
                $part_height = min($chosen['part_height'], $surface_height - ($chosen['part_height'] * $row));
                $parts[] = array('type'=>$type, 'width'=>(int) round($part_width + $part_horizontal_allowance_mm), 'height'=>(int) round($part_height + $part_vertical_allowance_mm));
            }
        }
        return $parts;
    };

    $split_drip_surface = static function ($surface_width, $surface_height, $direction) use ($sheet_width, $sheet_height, $drip_start_fold_mm, $drip_end_fold_mm) {
        if ($surface_width <= 0 || $surface_height <= 0) {
            return array();
        }
        $along_capacity = $direction === 'vertical' ? $sheet_height : $sheet_width;
        $cross_capacity = $direction === 'vertical' ? $sheet_width : $sheet_height;
        $columns = max(1, (int) ceil(($surface_width + $drip_start_fold_mm + $drip_end_fold_mm) / $along_capacity));
        $rows = max(1, (int) ceil($surface_height / $cross_capacity));
        $capacities = array();
        for ($column = 0; $column < $columns; ++$column) {
            $capacities[] = max(1, $along_capacity - ($column === 0 ? $drip_start_fold_mm : 0) - ($column === $columns - 1 ? $drip_end_fold_mm : 0));
        }
        $remaining_width = $surface_width;
        $raw_widths = array();
        foreach ($capacities as $column=>$capacity) {
            $remaining_columns = count($capacities) - $column;
            $raw_widths[] = $remaining_width > $capacity ? $capacity : ($remaining_width / $remaining_columns);
            $remaining_width -= end($raw_widths);
        }
        $parts = array();
        $remaining_height = $surface_height;
        for ($row = 0; $row < $rows; ++$row) {
            $part_height = min($cross_capacity, $remaining_height);
            $remaining_height -= $part_height;
            foreach ($raw_widths as $column=>$raw_width) {
                $parts[] = array(
                    'type' => 'drip',
                    'width' => (int) round($raw_width + ($column === 0 ? $drip_start_fold_mm : 0) + ($column === $columns - 1 ? $drip_end_fold_mm : 0)),
                    'height' => (int) round($part_height),
                );
            }
        }
        return $parts;
    };

    $surfaces = array(array('type'=>'face', 'width'=>$length * 1000, 'height'=>$width * 1000));
    for ($side_index = 0; $side_index < $side_count; ++$side_index) {
        $surfaces[] = array('type'=>'side', 'width'=>$width * 1000, 'height'=>$side_depth * 1000);
    }
    $base_parts = array();
    foreach ($surfaces as $surface) {
        if ($surface['type'] === 'side') {
            $base_parts = array_merge($base_parts, $split_surface($surface['width'], $surface['height'], $surface['type'], '', 0, 0));
        } else {
            $base_parts = array_merge($base_parts, $split_surface($surface['width'], $surface['height'], $surface['type']));
        }
    }
    $drip_trials = $drip_depth > 0
        ? array(
            array('direction'=>'vertical', 'parts'=>$split_drip_surface($length * 1000, $drip_depth * 1000, 'vertical')),
            array('direction'=>'horizontal', 'parts'=>$split_drip_surface($length * 1000, $drip_depth * 1000, 'horizontal')),
        )
        : array(array('direction'=>'none', 'parts'=>array()));
    $bottom_trials = $bottom_depth > 0
        ? array(
            array('direction'=>'vertical', 'parts'=>$split_surface($length * 1000, $bottom_depth * 1000, 'bottom', 'vertical', $bottom_horizontal_allowance_mm, $bottom_vertical_allowance_mm)),
            array('direction'=>'horizontal', 'parts'=>$split_surface($length * 1000, $bottom_depth * 1000, 'bottom', 'horizontal', $bottom_horizontal_allowance_mm, $bottom_vertical_allowance_mm)),
        )
        : array(array('direction'=>'none', 'parts'=>array()));

    $place_piece = static function (&$sheet, $piece) use ($cut_gap) {
        $best = null;
        foreach ($sheet['free'] as $space_index=>$space) {
            foreach (array(array($piece['width'],$piece['height']), array($piece['height'],$piece['width'])) as $option) {
                if ($option[0] > $space['width'] || $option[1] > $space['height']) {
                    continue;
                }
                $footprint_width = min($space['width'], $option[0] + $cut_gap);
                $footprint_height = min($space['height'], $option[1] + $cut_gap);
                $score = ($space['width'] * $space['height']) - ($footprint_width * $footprint_height)
                    + min($space['width'] - $footprint_width, $space['height'] - $footprint_height) * 10;
                if ($best === null || $score < $best['score']) {
                    $best = compact('score','space_index','footprint_width','footprint_height');
                }
            }
        }
        if ($best === null) {
            return false;
        }
        $space = $sheet['free'][$best['space_index']];
        array_splice($sheet['free'], $best['space_index'], 1);
        $remaining_width = $space['width'] - $best['footprint_width'];
        $remaining_height = $space['height'] - $best['footprint_height'];
        if ($remaining_width > $remaining_height) {
            $sheet['free'][] = array('x'=>$space['x']+$best['footprint_width'], 'y'=>$space['y'], 'width'=>$remaining_width, 'height'=>$space['height']);
            $sheet['free'][] = array('x'=>$space['x'], 'y'=>$space['y']+$best['footprint_height'], 'width'=>$best['footprint_width'], 'height'=>$remaining_height);
        } else {
            $sheet['free'][] = array('x'=>$space['x']+$best['footprint_width'], 'y'=>$space['y'], 'width'=>$remaining_width, 'height'=>$best['footprint_height']);
            $sheet['free'][] = array('x'=>$space['x'], 'y'=>$space['y']+$best['footprint_height'], 'width'=>$space['width'], 'height'=>$remaining_height);
        }
        $sheet['free'] = array_values(array_filter($sheet['free'], static function ($space) {
            return $space['width'] >= 1 && $space['height'] >= 1;
        }));
        return true;
    };
    $nest_parts = static function ($parts) use ($place_piece, $sheet_width, $sheet_height) {
        usort($parts, static function ($a, $b) {
            return (max($b['width'], $b['height']) <=> max($a['width'], $a['height']))
                ?: (($b['width'] * $b['height']) <=> ($a['width'] * $a['height']));
        });
        $sheets = array();
        foreach ($parts as $piece) {
            $placed = false;
            foreach ($sheets as &$sheet) {
                if ($place_piece($sheet, $piece)) {
                    $placed = true;
                    break;
                }
            }
            unset($sheet);
            if (!$placed) {
                $sheet = array('free'=>array(array('x'=>0.0,'y'=>0.0,'width'=>$sheet_width,'height'=>$sheet_height)));
                if ($place_piece($sheet, $piece)) {
                    $sheets[] = $sheet;
                }
            }
        }
        return array('parts'=>$parts, 'sheets'=>$sheets);
    };
    $chosen_trial = null;
    foreach ($drip_trials as $drip_trial) {
        foreach ($bottom_trials as $bottom_trial) {
            $nested = $nest_parts(array_merge($base_parts, $drip_trial['parts'], $bottom_trial['parts']));
            $trial = array(
                'drip_direction' => $drip_trial['direction'],
                'bottom_direction' => $bottom_trial['direction'],
                'all_parts' => $nested['parts'],
                'sheets' => $nested['sheets'],
            );
            if ($chosen_trial === null || count($trial['sheets']) < count($chosen_trial['sheets'])
                || (count($trial['sheets']) === count($chosen_trial['sheets']) && count($trial['all_parts']) < count($chosen_trial['all_parts']))) {
                $chosen_trial = $trial;
            }
        }
    }
    $parts = $chosen_trial['all_parts'];
    $sheets = $chosen_trial['sheets'];
    $cut_area = array_reduce($parts, static function ($total, $part) {
        return $total + ($part['width'] * $part['height'] / 1000000);
    }, 0.0);
    $sheet_count = count($sheets);
    $purchased_area = $sheet_count * $sheet_area;
    $utilization_percent = $purchased_area > 0 ? ($cut_area / $purchased_area) * 100 : 0;

    $basis_area = static function ($basis) use ($area, $purchased_area) {
        return $basis === 'visible_area' ? $area : $purchased_area;
    };
    $iron_basis = in_array(($data['iron_basis'] ?? ''), array('visible_area', 'purchased_area'), true) ? $data['iron_basis'] : 'purchased_area';
    $installer_basis = in_array(($data['installer_basis'] ?? ''), array('visible_area', 'purchased_area'), true) ? $data['installer_basis'] : 'purchased_area';
    $supplies_basis = in_array(($data['supplies_basis'] ?? ''), array('visible_area', 'purchased_area'), true) ? $data['supplies_basis'] : 'purchased_area';

    $iron_cost = (int) round($basis_area($iron_basis) * max(0, (int) ($settings['iron_rate'] ?? 0)));
    $composite_cost = (int) round($purchased_area * max(0, (int) ($settings['composite_rate'] ?? 0)));
    $installer_cost = (int) round($basis_area($installer_basis) * max(0, (int) ($settings['installer_rate'] ?? 0)));
    $supplies_cost = (int) round($basis_area($supplies_basis) * max(0, (int) ($settings['supplies_rate'] ?? 0)));
    $freight = zigurat_pricing_money($data['freight'] ?? 0);
    $bracing_cost = zigurat_pricing_money($data['bracing_cost'] ?? 0);
    $base_total = $iron_cost + $composite_cost + $installer_cost + $supplies_cost + $freight + $bracing_cost;

    $profit_percent = min(1000, zigurat_pricing_decimal($data['profit_percent'] ?? 0));
    $profit_amount = (int) round($base_total * $profit_percent / 100);
    $after_profit = $base_total + $profit_amount;

    $insurance_tax_percent = zigurat_pricing_insurance_tax_percent($data);
    $insurance_tax_amount = (int) round($after_profit * $insurance_tax_percent / 100);
    $final_price = $after_profit + $insurance_tax_amount;

    return array(
        'length' => $length,
        'width' => $width,
        'side_count' => $side_count,
        'face_area' => $face_area,
        'area' => $area,
        'cut_area' => $cut_area,
        'sheet_count' => $sheet_count,
        'horizontal_seams' => $face_horizontal_seams,
        'drip_direction' => $chosen_trial['drip_direction'],
        'bottom_direction' => $chosen_trial['bottom_direction'],
        'purchased_area' => $purchased_area,
        'utilization_percent' => $utilization_percent,
        'parts' => $parts,
        'iron_basis' => $iron_basis,
        'installer_basis' => $installer_basis,
        'supplies_basis' => $supplies_basis,
        'iron_cost' => $iron_cost,
        'composite_cost' => $composite_cost,
        'installer_cost' => $installer_cost,
        'supplies_cost' => $supplies_cost,
        'freight' => $freight,
        'bracing_cost' => $bracing_cost,
        'base_total' => $base_total,
        'profit_percent' => $profit_percent,
        'profit_amount' => $profit_amount,
        'after_profit' => $after_profit,
        'insurance_tax_percent' => $insurance_tax_percent,
        'insurance_tax_amount' => $insurance_tax_amount,
        'price_per_purchased_square_meter' => $purchased_area > 0 ? (int) round($final_price / $purchased_area) : 0,
        'price_per_visible_square_meter' => $area > 0 ? (int) round($final_price / $area) : 0,
        'price_per_square_meter' => $area > 0 ? (int) round($final_price / $area) : 0,
        'final_price' => $final_price,
    );
}

function zigurat_get_letter_pricing_settings()
{
    $defaults = array(
        'sheet_width_mm' => 1220,
        'sheet_height_mm' => 1830,
        'plexi_sqm_rate' => 0,
        'metal_sheet_07_sqm_rate' => 0,
        'stainless_sheet_sqm_rate' => 0,
        'metal_cut_rate' => 0,
        'active_edge_type' => 'swedish',
        'edge_swedish_material_rate' => 0,
        'edge_swedish_labor_rate' => 0,
        'edge_plastic_material_rate' => 0,
        'edge_plastic_labor_rate' => 0,
        'edge_channelium_material_rate' => 0,
        'edge_channelium_labor_rate' => 0,
        'edge_metal_material_rate' => 0,
        'edge_metal_labor_rate' => 0,
        'edge_stainless_material_rate' => 0,
        'edge_stainless_labor_rate' => 0,
        'metal_powder_coating_rate' => 0,
        'double_layer_labor_rate' => 0,
        'pvc_rate' => 0,
        'plexi_cut_rate' => 0,
        'pvc_cut_rate' => 0,
        'glue_rate' => 0,
        'active_smd_type' => 'block',
        'smd_block_rate' => 0,
        'smd_lens_rate' => 0,
        'smd_roll_rate' => 0,
        'smd_block_units_per_square_meter' => 25,
        'smd_lens_units_per_square_meter' => 25,
        'smd_roll_units_per_square_meter' => 25,
        'smd_block_width_mm' => 75,
        'smd_block_height_mm' => 15,
        'smd_block_led_count' => 3,
        'smd_lens_width_mm' => 75,
        'smd_lens_height_mm' => 15,
        'smd_lens_led_count' => 3,
        'smd_roll_strip_width_mm' => 10,
        'smd_roll_watts_per_meter' => 12,
        'smd_roll_length_m' => 10,
        'smd_roll_cut_interval_mm' => 10,
        'smd_roll_waste_percent' => 10,
        'smd_roll_transformer_reserve_percent' => 20,
        'smd_roll_wall_clearance_mm' => 15,
        'smd_roll_row_spacing_mm' => 50,
        'active_transformer_type' => '400',
        'transformer_60_rate' => 0,
        'transformer_100_rate' => 0,
        'transformer_120_rate' => 0,
        'transformer_200_rate' => 0,
        'transformer_300_rate' => 0,
        'transformer_400_rate' => 0,
        'transformer_60_capacity' => 40,
        'transformer_100_capacity' => 70,
        'transformer_120_capacity' => 90,
        'transformer_200_capacity' => 160,
        'transformer_300_capacity' => 250,
        'transformer_400_capacity' => 330,
        'cut_gap_mm' => 5,
        'sheet_margin_mm' => 10,
        'updated_at' => '',
        'updated_by' => 0,
    );
    $saved = get_option('zigurat_letter_pricing', array());
    if (!is_array($saved)) {
        $saved = array();
    }

    // Convert the previous full-sheet and single-type rates without losing saved values.
    if (!array_key_exists('plexi_sqm_rate', $saved) && !empty($saved['sheet_price'])) {
        $width = max(100, zigurat_pricing_decimal($saved['sheet_width_mm'] ?? 1220));
        $height = max(100, zigurat_pricing_decimal($saved['sheet_height_mm'] ?? 1830));
        $sheet_area = ($width * $height) / 1000000;
        $saved['plexi_sqm_rate'] = $sheet_area > 0 ? (int) round(zigurat_pricing_money($saved['sheet_price']) / $sheet_area) : 0;
    }
    if (!array_key_exists('edge_swedish_material_rate', $saved) && isset($saved['edge_rate'])) {
        $saved['edge_swedish_material_rate'] = zigurat_pricing_money($saved['edge_rate']);
    }
    if (!array_key_exists('edge_swedish_labor_rate', $saved) && isset($saved['build_rate'])) {
        $saved['edge_swedish_labor_rate'] = zigurat_pricing_money($saved['build_rate']);
    }
    if (!array_key_exists('smd_block_rate', $saved) && isset($saved['led_module_rate'])) {
        $saved['smd_block_rate'] = zigurat_pricing_money($saved['led_module_rate']);
    }
    if (!array_key_exists('smd_units_per_square_meter', $saved) && isset($saved['led_modules_per_square_meter'])) {
        $saved['smd_units_per_square_meter'] = zigurat_pricing_decimal($saved['led_modules_per_square_meter']);
    }
    $legacy_smd_density = isset($saved['smd_units_per_square_meter'])
        ? zigurat_pricing_decimal($saved['smd_units_per_square_meter'])
        : 25;
    foreach (array('block', 'lens', 'roll') as $smd_type) {
        $density_key = 'smd_' . $smd_type . '_units_per_square_meter';
        if (!array_key_exists($density_key, $saved)) {
            $saved[$density_key] = $legacy_smd_density;
        }
    }
    if (!array_key_exists('transformer_200_rate', $saved)) {
        $legacy_values = get_option('zigurat_letter_last_values', array());
        if (is_array($legacy_values) && !empty($legacy_values['transformer'])) {
            $saved['transformer_200_rate'] = zigurat_pricing_money($legacy_values['transformer']);
        }
    }
    // Migrate the first transformer defaults to the workshop capacities supplied later.
    $capacity_migrations = array('200' => array(200, 160), '300' => array(300, 250), '400' => array(400, 330));
    foreach ($capacity_migrations as $watts => $values) {
        $key = 'transformer_' . $watts . '_capacity';
        if (!array_key_exists($key, $saved) || (int) $saved[$key] === $values[0]) {
            $saved[$key] = $values[1];
        }
    }
    return wp_parse_args($saved, $defaults);
}

function zigurat_save_letter_pricing_settings($data)
{
    if (!zigurat_is_manager()) {
        return new WP_Error('forbidden', 'دسترسی به تنظیمات محاسبه قیمت مجاز نیست.');
    }
    $sheet_width = min(5000, max(100, zigurat_pricing_decimal($data['sheet_width_mm'] ?? 1220)));
    $sheet_height = min(5000, max(100, zigurat_pricing_decimal($data['sheet_height_mm'] ?? 1830)));
    $edge_types = array('swedish', 'plastic', 'channelium', 'metal', 'stainless');
    $smd_types = array('block', 'lens', 'roll');
    $active_edge_type = sanitize_key($data['active_edge_type'] ?? 'swedish');
    $active_smd_type = sanitize_key($data['active_smd_type'] ?? 'block');
    $transformer_types = array('60', '100', '120', '200', '300', '400');
    $active_transformer_type = sanitize_key($data['active_transformer_type'] ?? '400');
    $settings = array(
        'sheet_width_mm' => $sheet_width,
        'sheet_height_mm' => $sheet_height,
        'plexi_sqm_rate' => zigurat_pricing_money($data['plexi_sqm_rate'] ?? 0),
        'metal_sheet_07_sqm_rate' => zigurat_pricing_money($data['metal_sheet_07_sqm_rate'] ?? 0),
        'stainless_sheet_sqm_rate' => zigurat_pricing_money($data['stainless_sheet_sqm_rate'] ?? 0),
        'metal_cut_rate' => zigurat_pricing_money($data['metal_cut_rate'] ?? 0),
        'active_edge_type' => in_array($active_edge_type, $edge_types, true) ? $active_edge_type : 'swedish',
        'edge_swedish_material_rate' => zigurat_pricing_money($data['edge_swedish_material_rate'] ?? 0),
        'edge_swedish_labor_rate' => zigurat_pricing_money($data['edge_swedish_labor_rate'] ?? 0),
        'edge_plastic_material_rate' => zigurat_pricing_money($data['edge_plastic_material_rate'] ?? 0),
        'edge_plastic_labor_rate' => zigurat_pricing_money($data['edge_plastic_labor_rate'] ?? 0),
        'edge_channelium_material_rate' => zigurat_pricing_money($data['edge_channelium_material_rate'] ?? 0),
        'edge_channelium_labor_rate' => zigurat_pricing_money($data['edge_channelium_labor_rate'] ?? 0),
        'edge_metal_material_rate' => zigurat_pricing_money($data['edge_metal_material_rate'] ?? 0),
        'edge_metal_labor_rate' => zigurat_pricing_money($data['edge_metal_labor_rate'] ?? 0),
        'edge_stainless_material_rate' => zigurat_pricing_money($data['edge_stainless_material_rate'] ?? 0),
        'edge_stainless_labor_rate' => zigurat_pricing_money($data['edge_stainless_labor_rate'] ?? 0),
        'metal_powder_coating_rate' => zigurat_pricing_money($data['metal_powder_coating_rate'] ?? 0),
        'double_layer_labor_rate' => zigurat_pricing_money($data['double_layer_labor_rate'] ?? 0),
        'pvc_rate' => zigurat_pricing_money($data['pvc_rate'] ?? 0),
        'plexi_cut_rate' => zigurat_pricing_money($data['plexi_cut_rate'] ?? 0),
        'pvc_cut_rate' => zigurat_pricing_money($data['pvc_cut_rate'] ?? 0),
        'glue_rate' => zigurat_pricing_money($data['glue_rate'] ?? 0),
        'active_smd_type' => in_array($active_smd_type, $smd_types, true) ? $active_smd_type : 'block',
        'smd_block_rate' => zigurat_pricing_money($data['smd_block_rate'] ?? 0),
        'smd_lens_rate' => zigurat_pricing_money($data['smd_lens_rate'] ?? 0),
        'smd_roll_rate' => zigurat_pricing_money($data['smd_roll_rate'] ?? 0),
        'smd_block_units_per_square_meter' => min(1000, zigurat_pricing_decimal($data['smd_block_units_per_square_meter'] ?? 25)),
        'smd_lens_units_per_square_meter' => min(1000, zigurat_pricing_decimal($data['smd_lens_units_per_square_meter'] ?? 25)),
        'smd_roll_units_per_square_meter' => min(1000, zigurat_pricing_decimal($data['smd_roll_units_per_square_meter'] ?? 25)),
        'smd_block_width_mm' => min(150, max(10, zigurat_pricing_decimal($data['smd_block_width_mm'] ?? 75))),
        'smd_block_height_mm' => min(50, max(5, zigurat_pricing_decimal($data['smd_block_height_mm'] ?? 15))),
        'smd_block_led_count' => min(8, max(1, absint($data['smd_block_led_count'] ?? 3))),
        'smd_lens_width_mm' => min(150, max(10, zigurat_pricing_decimal($data['smd_lens_width_mm'] ?? 75))),
        'smd_lens_height_mm' => min(50, max(5, zigurat_pricing_decimal($data['smd_lens_height_mm'] ?? 15))),
        'smd_lens_led_count' => min(8, max(1, absint($data['smd_lens_led_count'] ?? 3))),
        'smd_roll_strip_width_mm' => min(50, max(2, zigurat_pricing_decimal($data['smd_roll_strip_width_mm'] ?? 10))),
        'smd_roll_watts_per_meter' => min(100, max(0.1, zigurat_pricing_decimal($data['smd_roll_watts_per_meter'] ?? 12))),
        'smd_roll_length_m' => min(100, max(0.1, zigurat_pricing_decimal($data['smd_roll_length_m'] ?? 10))),
        'smd_roll_cut_interval_mm' => min(1000, max(1, zigurat_pricing_decimal($data['smd_roll_cut_interval_mm'] ?? 10))),
        'smd_roll_waste_percent' => min(100, max(0, zigurat_pricing_decimal($data['smd_roll_waste_percent'] ?? 10))),
        'smd_roll_transformer_reserve_percent' => min(50, max(0, zigurat_pricing_decimal($data['smd_roll_transformer_reserve_percent'] ?? 20))),
        'smd_roll_wall_clearance_mm' => min(100, max(0, zigurat_pricing_decimal($data['smd_roll_wall_clearance_mm'] ?? 15))),
        'smd_roll_row_spacing_mm' => min(250, max(10, zigurat_pricing_decimal($data['smd_roll_row_spacing_mm'] ?? 50))),
        'active_transformer_type' => in_array($active_transformer_type, $transformer_types, true) ? $active_transformer_type : '400',
        'transformer_60_rate' => zigurat_pricing_money($data['transformer_60_rate'] ?? 0),
        'transformer_100_rate' => zigurat_pricing_money($data['transformer_100_rate'] ?? 0),
        'transformer_120_rate' => zigurat_pricing_money($data['transformer_120_rate'] ?? 0),
        'transformer_200_rate' => zigurat_pricing_money($data['transformer_200_rate'] ?? 0),
        'transformer_300_rate' => zigurat_pricing_money($data['transformer_300_rate'] ?? 0),
        'transformer_400_rate' => zigurat_pricing_money($data['transformer_400_rate'] ?? 0),
        'transformer_60_capacity' => min(2000, max(1, absint($data['transformer_60_capacity'] ?? 40))),
        'transformer_100_capacity' => min(2000, max(1, absint($data['transformer_100_capacity'] ?? 70))),
        'transformer_120_capacity' => min(2000, max(1, absint($data['transformer_120_capacity'] ?? 90))),
        'transformer_200_capacity' => min(2000, max(1, absint($data['transformer_200_capacity'] ?? 160))),
        'transformer_300_capacity' => min(2000, max(1, absint($data['transformer_300_capacity'] ?? 250))),
        'transformer_400_capacity' => min(2000, max(1, absint($data['transformer_400_capacity'] ?? 330))),
        'cut_gap_mm' => min(50, zigurat_pricing_decimal($data['cut_gap_mm'] ?? 5)),
        'sheet_margin_mm' => min(100, zigurat_pricing_decimal($data['sheet_margin_mm'] ?? 10)),
        'updated_at' => current_time('mysql'),
        'updated_by' => get_current_user_id(),
    );
    update_option('zigurat_letter_pricing', $settings, false);
    return $settings;
}

function zigurat_ajax_save_letter_pricing_settings()
{
    check_ajax_referer('zigurat_letter_rates', 'nonce');
    $result = zigurat_save_letter_pricing_settings($_POST);
    if (is_wp_error($result)) {
        wp_send_json_error(array('message' => $result->get_error_message()), 403);
    }
    wp_send_json_success($result);
}
add_action('wp_ajax_zigurat_save_letter_rates', 'zigurat_ajax_save_letter_pricing_settings');

function zigurat_get_letter_last_values()
{
    $defaults = array(
        'installation' => 0,
        'installation_mode' => 'fixed',
        'travel' => 0,
        'layout_trials' => 10,
        'wire_supplies_rate' => 0,
        'profit_percent' => 0,
        'insurance_tax_percent' => 0,
        'use_transformer' => 1,
        'allow_rotation' => 1,
        'include_pvc' => 1,
        'include_metal_sheet_07' => 0,
        'include_stainless_sheet' => 0,
        'stainless_backing_material' => 'pvc',
        'stainless_backing_stroke_mm' => 10,
        'edge_type' => 'swedish',
        'smd_type' => 'none',
    );
    $saved = get_option('zigurat_letter_last_values', array());
    if (!is_array($saved)) {
        $saved = array();
    }
    if (!isset($saved['smd_type']) && !empty($saved['include_led'])) {
        $saved['smd_type'] = 'block';
    }
    if (!array_key_exists('insurance_tax_percent', $saved)) {
        $saved['insurance_tax_percent'] = zigurat_pricing_insurance_tax_percent($saved);
    }
    return wp_parse_args($saved, $defaults);
}

function zigurat_save_letter_last_values($data)
{
    if (!zigurat_is_manager()) {
        return new WP_Error('forbidden', 'دسترسی به ذخیره مقادیر محاسبه مجاز نیست.');
    }
    $edge_types = array('swedish', 'plastic', 'channelium', 'metal', 'stainless');
    $smd_types = array('none', 'block', 'lens', 'roll');
    $edge_type = sanitize_key($data['edge_type'] ?? 'swedish');
    $stainless_backing_material = sanitize_key($data['stainless_backing_material'] ?? 'pvc');
    $smd_type = sanitize_key($data['smd_type'] ?? 'none');
    $installation_mode = sanitize_key($data['installation_mode'] ?? 'fixed');
    $layout_trials = absint($data['layout_trials'] ?? 10);
    $values = array(
        'installation' => zigurat_pricing_money($data['installation'] ?? 0),
        'installation_mode' => in_array($installation_mode, array('fixed', 'perimeter'), true) ? $installation_mode : 'fixed',
        'travel' => zigurat_pricing_money($data['travel'] ?? 0),
        'layout_trials' => in_array($layout_trials, array(5, 10, 20, 30), true) ? $layout_trials : 10,
        'wire_supplies_rate' => zigurat_pricing_money($data['wire_supplies_rate'] ?? 0),
        'profit_percent' => min(1000, zigurat_pricing_decimal($data['profit_percent'] ?? 0)),
        'insurance_tax_percent' => zigurat_pricing_insurance_tax_percent($data),
        'use_transformer' => !empty($data['use_transformer']) ? 1 : 0,
        'allow_rotation' => 1,
        'include_pvc' => !(in_array($edge_type, array('metal', 'stainless'), true) && $stainless_backing_material === 'plexi') ? 1 : 0,
        'include_metal_sheet_07' => $edge_type === 'metal' ? 1 : 0,
        'include_stainless_sheet' => $edge_type === 'stainless' ? 1 : 0,
        'stainless_backing_material' => in_array($stainless_backing_material, array('pvc', 'plexi'), true) ? $stainless_backing_material : 'pvc',
        'stainless_backing_stroke_mm' => min(100, max(0, zigurat_pricing_decimal($data['stainless_backing_stroke_mm'] ?? 10))),
        'edge_type' => in_array($edge_type, $edge_types, true) ? $edge_type : 'swedish',
        'smd_type' => in_array($smd_type, $smd_types, true) ? $smd_type : 'none',
    );
    update_option('zigurat_letter_last_values', $values, false);
    return $values;
}

function zigurat_ajax_save_letter_last_values()
{
    check_ajax_referer('zigurat_letter_last_values', 'nonce');
    $result = zigurat_save_letter_last_values($_POST);
    if (is_wp_error($result)) {
        wp_send_json_error(array('message' => $result->get_error_message()), 403);
    }
    wp_send_json_success($result);
}
add_action('wp_ajax_zigurat_save_letter_last_values', 'zigurat_ajax_save_letter_last_values');

function zigurat_flexi_roll_widths($value)
{
    $normalized = zigurat_pricing_normalize_digits($value);
    $normalized = str_replace(array('،', ';', '؛', '|', "\r", "\n", "\t"), ',', $normalized);
    $parts = preg_split('/[\s,]+/', $normalized, -1, PREG_SPLIT_NO_EMPTY);
    $widths = array();
    foreach ((array) $parts as $part) {
        $width = zigurat_pricing_decimal($part);
        if ($width > 0 && $width <= 10) {
            $widths[number_format($width, 3, '.', '')] = $width;
        }
    }
    $widths = array_values($widths);
    sort($widths, SORT_NUMERIC);
    return $widths;
}

function zigurat_flexi_roll_widths_text($value)
{
    $widths = zigurat_flexi_roll_widths($value);
    return implode(',', array_map(static function ($width) {
        return rtrim(rtrim(number_format($width, 3, '.', ''), '0'), '.');
    }, $widths));
}

function zigurat_get_flexi_pricing_settings()
{
    $defaults = array(
        'flex_rate'               => 0,
        'roll_widths'             => '1,1.5,2,2.5,3,3.2',
        'separator_rate'          => 0,
        'core_branch_rate'        => 0,
        'tape_rate'               => 0,
        'clip_rate'               => 0,
        'cover_branch_rate'       => 0,
        'installer_rate'          => 0,
        'iron_price_per_kg'       => 0,
        'updated_at'              => '',
        'updated_by'              => 0,
    );
    return wp_parse_args(get_option('zigurat_flexi_pricing', array()), $defaults);
}

function zigurat_save_flexi_pricing_settings($data)
{
    if (!zigurat_is_manager()) {
        return new WP_Error('forbidden', 'دسترسی به تنظیمات محاسبه قیمت مجاز نیست.');
    }
    $roll_widths = zigurat_flexi_roll_widths_text($data['roll_widths'] ?? '');
    if ($roll_widths === '') {
        return new WP_Error('invalid_roll_widths', 'حداقل یک عرض معتبر برای رول فلکسی وارد کنید.');
    }
    $settings = array(
        'flex_rate'               => zigurat_pricing_money($data['flex_rate'] ?? 0),
        'roll_widths'             => $roll_widths,
        'separator_rate'          => zigurat_pricing_money($data['separator_rate'] ?? 0),
        'core_branch_rate'        => zigurat_pricing_money($data['core_branch_rate'] ?? 0),
        'tape_rate'               => zigurat_pricing_money($data['tape_rate'] ?? 0),
        'clip_rate'               => zigurat_pricing_money($data['clip_rate'] ?? 0),
        'cover_branch_rate'       => zigurat_pricing_money($data['cover_branch_rate'] ?? 0),
        'installer_rate'          => zigurat_pricing_money($data['installer_rate'] ?? 0),
        'iron_price_per_kg'       => zigurat_pricing_money($data['iron_price_per_kg'] ?? 0),
        'updated_at'              => current_time('mysql'),
        'updated_by'              => get_current_user_id(),
    );
    update_option('zigurat_flexi_pricing', $settings, false);
    return $settings;
}

function zigurat_ajax_save_flexi_pricing_settings()
{
    check_ajax_referer('zigurat_flexi_rates', 'nonce');
    $result = zigurat_save_flexi_pricing_settings($_POST);
    if (is_wp_error($result)) {
        wp_send_json_error(array('message' => $result->get_error_message()), 400);
    }
    wp_send_json_success($result);
}
add_action('wp_ajax_zigurat_save_flexi_rates', 'zigurat_ajax_save_flexi_pricing_settings');

function zigurat_flexi_iron_types()
{
    return array(
        '20x20'  => array('label' => 'قوطی ۲۰×۲۰', 'branch_weight' => 7),
        '25x25'  => array('label' => 'قوطی ۲۵×۲۵', 'branch_weight' => 9),
        '20x30'  => array('label' => 'قوطی ۲۰×۳۰', 'branch_weight' => 9),
        '30x30'  => array('label' => 'قوطی ۳۰×۳۰', 'branch_weight' => 11),
        '40x40'  => array('label' => 'قوطی ۴۰×۴۰', 'branch_weight' => 15),
        'custom' => array('label' => 'سایز دیگر / سفارشی', 'branch_weight' => 1),
    );
}

function zigurat_flexi_bracing_iron_types()
{
    return array(
        '20x30'  => array('label' => 'قوطی ۲۰×۳۰', 'branch_weight' => 9),
        '40x40'  => array('label' => 'قوطی ۴۰×۴۰', 'branch_weight' => 15),
        '40x80'  => array('label' => 'قوطی ۴۰×۸۰', 'branch_weight' => 39),
        'custom' => array('label' => 'سایز دیگر / سفارشی', 'branch_weight' => 1),
    );
}

function zigurat_get_flexi_last_values()
{
    $defaults = array(
        'length_cm'          => 0,
        'width_cm'           => 0,
        'iron_type'          => '25x25',
        'iron_branch_weight' => 9,
        'bracing_iron_type'          => '40x40',
        'bracing_iron_branch_weight' => 15,
        'flex_margin_cm'      => 10,
        'freight'            => 0,
        'profit_percent'     => 0,
        'insurance_percent'  => 0,
        'tax_percent'        => 0,
    );
    $stored = get_option('zigurat_flexi_last_values', array());
    $stored = is_array($stored) ? $stored : array();
    $values = wp_parse_args($stored, $defaults);
    if (!array_key_exists('iron_branch_weight', $stored)) {
        $types = zigurat_flexi_iron_types();
        $type = isset($types[$values['iron_type']]) ? $values['iron_type'] : 'custom';
        $values['iron_branch_weight'] = $types[$type]['branch_weight'];
    }
    if (!array_key_exists('bracing_iron_branch_weight', $stored)) {
        $types = zigurat_flexi_bracing_iron_types();
        $type = isset($types[$values['bracing_iron_type']]) ? $values['bracing_iron_type'] : 'custom';
        $values['bracing_iron_branch_weight'] = $types[$type]['branch_weight'];
    }
    return $values;
}

function zigurat_save_flexi_last_values($data)
{
    if (!zigurat_is_manager()) {
        return new WP_Error('forbidden', 'دسترسی به ذخیره مقادیر محاسبه مجاز نیست.');
    }
    $types = zigurat_flexi_iron_types();
    $iron_type = sanitize_key($data['iron_type'] ?? '25x25');
    if (!isset($types[$iron_type])) {
        $iron_type = 'custom';
    }
    $bracing_types = zigurat_flexi_bracing_iron_types();
    $bracing_iron_type = sanitize_key($data['bracing_iron_type'] ?? '40x40');
    if (!isset($bracing_types[$bracing_iron_type])) {
        $bracing_iron_type = 'custom';
    }
    $previous = zigurat_get_flexi_last_values();
    $values = array(
        'length_cm'          => zigurat_pricing_decimal($data['length_cm'] ?? $previous['length_cm']),
        'width_cm'           => zigurat_pricing_decimal($data['width_cm'] ?? $previous['width_cm']),
        'iron_type'          => $iron_type,
        'iron_branch_weight' => min(200, zigurat_pricing_decimal($data['iron_branch_weight'] ?? $types[$iron_type]['branch_weight'])),
        'bracing_iron_type'          => $bracing_iron_type,
        'bracing_iron_branch_weight' => min(200, zigurat_pricing_decimal($data['bracing_iron_branch_weight'] ?? $bracing_types[$bracing_iron_type]['branch_weight'])),
        'flex_margin_cm'      => min(10, max(7, zigurat_pricing_decimal($data['flex_margin_cm'] ?? 10))),
        'freight'            => zigurat_pricing_money($data['freight'] ?? 0),
        'profit_percent'     => min(1000, zigurat_pricing_decimal($data['profit_percent'] ?? 0)),
        'insurance_percent'  => min(1000, zigurat_pricing_decimal($data['insurance_percent'] ?? 0)),
        'tax_percent'        => min(1000, zigurat_pricing_decimal($data['tax_percent'] ?? 0)),
    );
    update_option('zigurat_flexi_last_values', $values, false);
    return $values;
}

function zigurat_ajax_save_flexi_last_values()
{
    check_ajax_referer('zigurat_flexi_last_values', 'nonce');
    $result = zigurat_save_flexi_last_values($_POST);
    if (is_wp_error($result)) {
        wp_send_json_error(array('message' => $result->get_error_message()), 403);
    }
    wp_send_json_success($result);
}
add_action('wp_ajax_zigurat_save_flexi_last_values', 'zigurat_ajax_save_flexi_last_values');

function zigurat_flexi_material_plan($length, $width, $roll_widths)
{
    $candidates = array();
    foreach (array(
        array('across' => $width, 'run' => $length, 'direction' => 'length'),
        array('across' => $length, 'run' => $width, 'direction' => 'width'),
    ) as $orientation) {
        foreach ($roll_widths as $roll_width) {
            $strips = max(1, (int) ceil(($orientation['across'] / $roll_width) - 0.0000001));
            $purchased_area = $strips * $roll_width * $orientation['run'];
            $candidates[] = array(
                'roll_width'    => $roll_width,
                'strips'        => $strips,
                'run_length'    => $orientation['run'],
                'direction'     => $orientation['direction'],
                'purchased_area'=> $purchased_area,
            );
        }
    }
    usort($candidates, static function ($first, $second) {
        $strip_compare = $first['strips'] <=> $second['strips'];
        return $strip_compare !== 0 ? $strip_compare : ($first['purchased_area'] <=> $second['purchased_area']);
    });
    return $candidates[0];
}

/** محاسبه مرجع فلکسی با خرید واقعی رول و شاخه‌ها و محاسبه پرت. */
function zigurat_calculate_flexi_price($data, $settings = null)
{
    $settings = is_array($settings) ? wp_parse_args($settings, zigurat_get_flexi_pricing_settings()) : zigurat_get_flexi_pricing_settings();
    $length = zigurat_pricing_decimal($data['length'] ?? 0);
    $width = zigurat_pricing_decimal($data['width'] ?? 0);
    if ($length <= 0 || $width <= 0) {
        return new WP_Error('invalid_dimensions', 'طول و ارتفاع باید بیشتر از صفر باشند.');
    }
    $roll_widths = zigurat_flexi_roll_widths($settings['roll_widths'] ?? '');
    if (!$roll_widths) {
        return new WP_Error('invalid_roll_widths', 'عرض رول‌های فلکسی تعریف نشده است.');
    }

    $area = $length * $width;
    $perimeter = 2 * ($length + $width);
    $flex_margin_cm = min(10, max(7, zigurat_pricing_decimal($data['flex_margin_cm'] ?? 10)));
    $flex_margin_m = $flex_margin_cm / 100;
    $flex_print_length = $length + (2 * $flex_margin_m);
    $flex_print_width = $width + (2 * $flex_margin_m);
    $flex_print_area = $flex_print_length * $flex_print_width;
    $flex_extra_area = max(0, $flex_print_area - $area);
    $material = zigurat_flexi_material_plan($flex_print_length, $flex_print_width, $roll_widths);
    $material['waste_area'] = max(0, $material['purchased_area'] - $flex_print_area);
    $flex_cost = (int) round($material['purchased_area'] * (int) $settings['flex_rate']);

    $separator_branch_length = 3.0;
    $separator_branches = max(1, (int) ceil(($perimeter / $separator_branch_length) - 0.0000001));
    $separator_purchased_length = $separator_branches * $separator_branch_length;
    $separator_waste = max(0, $separator_purchased_length - $perimeter);
    $separator_cost = (int) round($separator_purchased_length * (int) $settings['separator_rate']);

    $core_branch_length = 1.8;
    $core_branches = max(1, (int) ceil(($perimeter / $core_branch_length) - 0.0000001));
    $core_purchased_length = $core_branches * $core_branch_length;
    $core_waste = max(0, $core_purchased_length - $perimeter);
    $core_cost = $core_branches * (int) $settings['core_branch_rate'];

    $tape_length = $perimeter;
    $tape_cost = (int) round($tape_length * (int) $settings['tape_rate']);
    $clip_count = max(1, (int) ceil(($perimeter / 0.15) - 0.0000001));
    $clip_cost = $clip_count * (int) $settings['clip_rate'];

    $cover_branch_length = 2.5;
    $cover_branches = max(1, (int) ceil(($perimeter / $cover_branch_length) - 0.0000001));
    $cover_purchased_length = $cover_branches * $cover_branch_length;
    $cover_waste = max(0, $cover_purchased_length - $perimeter);
    $cover_cost = $cover_branches * (int) $settings['cover_branch_rate'];
    $installer_cost = (int) round($area * (int) $settings['installer_rate']);

    $types = zigurat_flexi_iron_types();
    $iron_type = sanitize_key($data['iron_type'] ?? '25x25');
    if (!isset($types[$iron_type])) {
        $iron_type = 'custom';
    }
    $iron_branch_length = 6.0;
    $iron_branch_weight = min(200, zigurat_pricing_decimal($data['iron_branch_weight'] ?? $types[$iron_type]['branch_weight']));
    $length_braces = $length > 1.5
        ? max(1, (int) ceil($length - 0.0000001) - 1)
        : 0;
    $width_braces = $width > 2
        ? max(1, (int) ceil(($width / 2) - 0.0000001) - 1)
        : 0;
    $iron_length = $perimeter + ($length_braces * $width) + ($width_braces * $length);
    $iron_branches = max(1, (int) ceil(($iron_length / $iron_branch_length) - 0.0000001));
    $iron_purchased_length = $iron_branches * $iron_branch_length;
    $iron_waste = max(0, $iron_purchased_length - $iron_length);
    $iron_weight = $iron_branches * $iron_branch_weight;
    $iron_cost = (int) round($iron_weight * (int) $settings['iron_price_per_kg']);

    $bracing_types = zigurat_flexi_bracing_iron_types();
    $bracing_iron_type = sanitize_key($data['bracing_iron_type'] ?? '40x40');
    if (!isset($bracing_types[$bracing_iron_type])) {
        $bracing_iron_type = 'custom';
    }
    $bracing_iron_length = min(10000, max(0, zigurat_pricing_decimal($data['bracing_iron_length'] ?? 0)));
    $bracing_iron_branch_weight = min(200, zigurat_pricing_decimal($data['bracing_iron_branch_weight'] ?? $bracing_types[$bracing_iron_type]['branch_weight']));
    $bracing_iron_branches = $bracing_iron_length > 0
        ? (int) ceil(($bracing_iron_length / $iron_branch_length) - 0.0000001)
        : 0;
    $bracing_iron_purchased_length = $bracing_iron_branches * $iron_branch_length;
    $bracing_iron_waste = max(0, $bracing_iron_purchased_length - $bracing_iron_length);
    $bracing_iron_weight = $bracing_iron_branches * $bracing_iron_branch_weight;
    $bracing_iron_cost = (int) round($bracing_iron_weight * (int) $settings['iron_price_per_kg']);

    $freight = zigurat_pricing_money($data['freight'] ?? 0);
    $base_total = $flex_cost + $separator_cost + $core_cost + $tape_cost + $clip_cost + $cover_cost + $installer_cost + $iron_cost + $bracing_iron_cost + $freight;
    $profit_percent = min(1000, zigurat_pricing_decimal($data['profit_percent'] ?? 0));
    $profit_amount = (int) round($base_total * $profit_percent / 100);
    $after_profit = $base_total + $profit_amount;
    $insurance_percent = min(1000, zigurat_pricing_decimal($data['insurance_percent'] ?? 0));
    $insurance_amount = (int) round($after_profit * $insurance_percent / 100);
    $after_insurance = $after_profit + $insurance_amount;
    $tax_percent = min(1000, zigurat_pricing_decimal($data['tax_percent'] ?? 0));
    $tax_amount = (int) round($after_insurance * $tax_percent / 100);
    $final_price = $after_insurance + $tax_amount;

    return array(
        'length' => $length, 'width' => $width, 'area' => $area, 'perimeter' => $perimeter,
        'flex_margin_cm' => $flex_margin_cm, 'flex_print_length' => $flex_print_length, 'flex_print_width' => $flex_print_width,
        'flex_print_area' => $flex_print_area, 'flex_extra_area' => $flex_extra_area,
        'material' => $material, 'flex_cost' => $flex_cost,
        'separator_branches' => $separator_branches, 'separator_purchased_length' => $separator_purchased_length, 'separator_waste' => $separator_waste, 'separator_cost' => $separator_cost,
        'core_branches' => $core_branches, 'core_purchased_length' => $core_purchased_length, 'core_waste' => $core_waste, 'core_cost' => $core_cost,
        'tape_length' => $tape_length, 'tape_cost' => $tape_cost, 'clip_count' => $clip_count, 'clip_cost' => $clip_cost,
        'cover_branches' => $cover_branches, 'cover_purchased_length' => $cover_purchased_length, 'cover_waste' => $cover_waste, 'cover_cost' => $cover_cost,
        'installer_cost' => $installer_cost,
        'iron_type' => $iron_type, 'iron_type_label' => $types[$iron_type]['label'], 'iron_branch_weight' => $iron_branch_weight,
        'length_braces' => $length_braces, 'width_braces' => $width_braces, 'iron_length' => $iron_length,
        'iron_branches' => $iron_branches, 'iron_purchased_length' => $iron_purchased_length, 'iron_waste' => $iron_waste, 'iron_weight' => $iron_weight,
        'iron_length_per_square_meter' => $iron_purchased_length / $area, 'iron_weight_per_square_meter' => $iron_weight / $area, 'iron_cost' => $iron_cost,
        'bracing_iron_type' => $bracing_iron_type, 'bracing_iron_type_label' => $bracing_types[$bracing_iron_type]['label'],
        'bracing_iron_length' => $bracing_iron_length, 'bracing_iron_branch_weight' => $bracing_iron_branch_weight,
        'bracing_iron_branches' => $bracing_iron_branches, 'bracing_iron_purchased_length' => $bracing_iron_purchased_length,
        'bracing_iron_waste' => $bracing_iron_waste, 'bracing_iron_weight' => $bracing_iron_weight, 'bracing_iron_cost' => $bracing_iron_cost,
        'freight' => $freight, 'base_total' => $base_total,
        'profit_percent' => $profit_percent, 'profit_amount' => $profit_amount,
        'insurance_percent' => $insurance_percent, 'insurance_amount' => $insurance_amount,
        'tax_percent' => $tax_percent, 'tax_amount' => $tax_amount,
        'price_per_square_meter' => (int) round($final_price / $area), 'final_price' => $final_price,
    );
}
