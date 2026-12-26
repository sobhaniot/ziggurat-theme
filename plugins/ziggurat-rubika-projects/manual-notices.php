<?php
if (!defined('ABSPATH')) exit;

function ziggurat_manual_targets($project) {
    $targets = [];
    $partners = array_column(zigurat_workflow_project_partners(), 'name', 'id');
    foreach (['rubika', 'bale'] as $provider) {
        $groups = (array) get_option(ziggurat_bot_group_option($provider), []);
        foreach ($project['work_items'] as $item) {
            foreach ($item['partner_ids'] as $id) {
                $group = (string) ($groups[$id] ?? '');
                if ($group === '' || !isset($partners[$id])) continue;
                $key = hash('sha256', $provider . ':installer:' . $group);
                if (!isset($targets[$key])) $targets[$key] = ['key' => $key, 'provider' => $provider, 'type' => 'installer', 'names' => [], 'group' => $group];
                $targets[$key]['names'][$id] = $partners[$id];
            }
        }
        $group = ziggurat_rubika_company_group($project['client'] ?? '', $provider);
        if ($group !== '') {
            $key = hash('sha256', $provider . ':company:' . $group);
            $targets[$key] = ['key' => $key, 'provider' => $provider, 'type' => 'company', 'names' => [$project['client']], 'group' => $group];
        }
    }
    $details = (array) get_post_meta($project['id'], '_ziggurat_bot_notice_details', true);
    foreach ($targets as &$target) {
        $target['name'] = implode('، ', $target['names']);
        $target['ready'] = ziggurat_bot_token($target['provider']) !== '';
        $target['status'] = 'never';
        foreach ($details as $notice) {
            if (($notice['provider'] ?? '') === $target['provider']
                && ($notice['recipient_type'] ?? '') === $target['type']
                && ($notice['group'] ?? '') === $target['group']) $target['status'] = $notice['status'] ?? 'queued';
        }
    }
    unset($target);
    return $targets;
}

add_action('wp_ajax_ziggurat_manual_notice', static function () {
    check_ajax_referer('zigurat_workflow_projects', 'nonce');
    if (!zigurat_is_manager()) wp_send_json_error(['message' => 'دسترسی مجاز نیست.'], 403);
    $project = zigurat_workflow_project_record(absint($_POST['project_id'] ?? 0));
    if (!$project || !empty($project['archived'])) wp_send_json_error(['message' => 'کارت در دسترس نیست.'], 404);
    $targets = ziggurat_manual_targets($project);
    $mode = sanitize_key($_POST['mode'] ?? 'list');
    if ($mode === 'send') {
        $selected = isset($_POST['targets']) && is_array($_POST['targets']) ? array_map('sanitize_key', wp_unslash($_POST['targets'])) : [];
        if (!$selected || array_diff($selected, array_keys($targets))) wp_send_json_error(['message' => 'گیرندهٔ معتبر انتخاب کنید.'], 400);
        $selected = array_values(array_unique($selected));
        foreach ($selected as $key) {
            if (!$targets[$key]['ready']) wp_send_json_error(['message' => 'توکن پیام‌رسان گیرنده ثبت نشده است.'], 400);
            if (in_array($targets[$key]['status'], ['sent', 'queued', 'waiting_image', 'scheduling', 'retrying'], true) && empty($_POST['confirm_repeat'])) {
                wp_send_json_error(['message' => 'ارسال قبلی یا پیام در صف وجود دارد؛ ارسال دوباره را تأیید کنید.'], 409);
            }
        }
        $request = sanitize_key($_POST['request_id'] ?? '');
        if (!preg_match('/^[a-f0-9-]{36}$/D', $request)) wp_send_json_error(['message' => 'شناسهٔ درخواست معتبر نیست.'], 400);
        $claim = 'ziggurat_manual_' . hash('sha256', $project['id'] . ':' . $request);
        if (!add_option($claim, ['time' => time(), 'targets' => $selected], '', false)) {
            $previous = (array) get_option($claim, []);
            if (($previous['targets'] ?? []) !== $selected) wp_send_json_error(['message' => 'درخواست قبلاً با گیرنده‌های دیگری ثبت شده است.'], 409);
        } else {
            foreach ($selected as $key) {
                $target = $targets[$key];
                $kind = $target['type'] === 'company' ? 'company_saved' : 'saved';
                if (($project['stage'] ?? '') !== 'production' && ziggurat_handoff_completion_date($project['id']) !== 'ثبت نشده') {
                    $kind = $target['type'] === 'company' ? 'company_finished' : 'finished';
                }
                $event = $request . '-' . $key;
                $meta = '_ziggurat_rubika_notice_' . hash('sha256', $target['provider'] . ':' . $target['group'] . ':' . $event);
                $details = (array) get_post_meta($project['id'], '_ziggurat_bot_notice_details', true);
                $details[$meta] = ['provider' => $target['provider'], 'recipient_type' => $target['type'], 'group' => $target['group'],
                    'kind' => $kind, 'event' => $event, 'created_at' => gmdate('c'), 'manual' => true];
                update_post_meta($project['id'], '_ziggurat_bot_notice_details', array_slice($details, -80, null, true));
                $job = wp_schedule_single_event(time(), 'ziggurat_rubika_send_project',
                    [$project['id'], 0, $target['group'], $target['provider'], $kind, $event, 0], true);
                update_post_meta($project['id'], $meta, $job === true ? 'queued' : 'queue_error');
            }
        }
        spawn_cron();
        $targets = ziggurat_manual_targets($project);
    }
    $public = [];
    foreach ($targets as $target) {
        unset($target['group'], $target['names']);
        $public[] = $target;
    }
    wp_send_json_success(['title' => $project['title'], 'targets' => $public]);
});

add_action('wp_enqueue_scripts', static function () {
    if (!function_exists('zigurat_is_manager') || !zigurat_is_manager() || !wp_script_is('zigurat-project-handoff', 'enqueued')) return;
    wp_enqueue_script('ziggurat-manual-notices', plugin_dir_url(__FILE__) . 'manual-notices.js', ['zigurat-project-handoff'], '1.17.0', true);
    wp_enqueue_style('ziggurat-manual-notices', plugin_dir_url(__FILE__) . 'manual-notices.css', [], '1.14.6');
}, 101);
