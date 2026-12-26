<?php
if (!defined('ABSPATH')) exit;

/** Only image notices affect the execution-sheet indicator, not accounting messages. */
function ziggurat_sheet_notice_kind($kind) {
    return in_array($kind, ['created', 'started', 'saved', 'daily', 'finished', 'company_started', 'company_saved', 'company_finished'], true);
}

function ziggurat_sheet_status_tone($statuses) {
    $pending = ['queued', 'waiting_image', 'scheduling', 'retrying'];
    $failed = ['render_error', 'queue_error', 'send_error', 'upload_error', 'destination_changed', 'destination_unverified', 'delivery_unknown', 'configuration_error'];
    if (array_intersect($failed, $statuses)) return 'error';
    if (array_intersect($pending, $statuses)) return 'pending';
    return $statuses && count(array_filter($statuses, static function ($s) { return $s === 'sent'; })) === count($statuses) ? 'sent' : 'neutral';
}

function ziggurat_sheet_status_report($project, $cron, $events) {
    $details = (array) get_post_meta($project['id'], '_ziggurat_bot_notice_details', true);
    $rows = [];
    foreach (ziggurat_manual_targets($project) as $target) {
        $latest = null;
        foreach ($details as $notice) {
            if (!is_array($notice) || !ziggurat_sheet_notice_kind($notice['kind'] ?? '')
                || ($notice['provider'] ?? '') !== $target['provider']
                || ($notice['recipient_type'] ?? '') !== $target['type']
                || ($notice['group'] ?? '') !== $target['group']) continue;
            if (!$latest || strcmp($notice['created_at'] ?? '', $latest['created_at'] ?? '') >= 0) $latest = $notice;
        }
        $row = ['name' => $target['name'], 'provider' => $target['provider'], 'type' => $target['type'],
            'status' => $latest['status'] ?? 'never', 'updated_at' => $latest['updated_at'] ?? '',
            'next_attempt_at' => '', 'attempt' => 0, 'error_code' => '', 'description' => '',
            'attempts_completed' => (int) ($latest['attempts_completed'] ?? 0),
            'max_attempts' => (int) ($latest['max_attempts'] ?? 5), 'last_failure' => $latest['last_failure'] ?? ''];
        if (!$target['ready']) $row['status'] = 'configuration_error';
        if ($latest) {
            foreach ($cron as $timestamp => $hooks) {
                foreach ($hooks['ziggurat_rubika_send_project'] ?? [] as $job) {
                    $args = $job['args'];
                    if ((int) ($args[0] ?? 0) === $project['id'] && ($args[2] ?? '') === $target['group']
                        && ($args[3] ?? '') === $target['provider'] && ($args[5] ?? '') === ($latest['event'] ?? '')
                        && in_array($row['status'], ['queued', 'waiting_image', 'scheduling', 'retrying'], true)) {
                        if (!$row['next_attempt_at'] || $timestamp < strtotime($row['next_attempt_at'])) {
                            $row['next_attempt_at'] = gmdate('c', $timestamp);
                            $row['attempt'] = (int) ($args[1] ?? 0) + 1;
                        }
                    }
                }
            }
            foreach (array_reverse($events) as $event) {
                $info = $event['details'] ?? [];
                if ((int) ($info['project_id'] ?? 0) !== $project['id'] || ($info['provider'] ?? '') !== $target['provider']
                    || strcmp($event['time'] ?? '', $latest['created_at'] ?? '') < 0
                    || strcmp($event['time'] ?? '', $latest['updated_at'] ?? '9999') > 0) continue;
                if (isset($info['kind']) && $info['kind'] !== ($latest['kind'] ?? '')) continue;
                // Upload failures lack a recipient id, so never attribute them to company rows.
                if (!isset($info['kind']) && $target['type'] !== 'installer') continue;
                if (!in_array($event['type'] ?? '', ['upload_ticket_error', 'upload_result_error', 'delivery_result'], true)) continue;
                $row['error_code'] = sanitize_text_field((string) ($info['error_code'] ?? ''));
                $row['description'] = ziggurat_bot_debug_clean($info['description'] ?? '');
                break;
            }
        }
        if ($row['status'] === 'sent') { $row['error_code'] = ''; $row['description'] = ''; }
        $rows[] = $row;
    }
    return ['id' => $project['id'], 'tone' => ziggurat_sheet_status_tone(array_column($rows, 'status')), 'targets' => $rows];
}

add_action('wp_ajax_ziggurat_sheet_status', static function () {
    check_ajax_referer('zigurat_workflow_projects', 'nonce');
    if (!zigurat_is_manager()) wp_send_json_error(['message' => 'دسترسی مجاز نیست.'], 403);
    $ids = array_slice(array_values(array_unique(array_filter(array_map('absint', (array) ($_POST['project_ids'] ?? []))))), 0, 150);
    update_meta_cache('post', $ids);
    $cron = (array) _get_cron_array();
    $events = (array) get_option('ziggurat_bot_debug_events', []);
    $reports = [];
    foreach ($ids as $id) {
        $post = get_post($id);
        if (!$post || $post->post_type !== 'zig_work_project' || $post->post_status !== 'private') continue;
        $record = ['id' => $id, 'client' => (string) get_post_meta($id, '_zigurat_work_project_client', true),
            'work_items' => zigurat_workflow_project_work_items($id)];
        $reports[] = ziggurat_sheet_status_report($record, $cron, $events);
    }
    nocache_headers();
    wp_send_json_success(['projects' => $reports]);
});

add_action('wp_enqueue_scripts', static function () {
    if (!function_exists('zigurat_is_manager') || !zigurat_is_manager() || !wp_script_is('zigurat-project-handoff', 'enqueued')) return;
    wp_enqueue_script('ziggurat-sheet-status', plugin_dir_url(__FILE__) . 'sheet-status.js', ['ziggurat-manual-notices'], '1.17.0', true);
    wp_enqueue_style('ziggurat-sheet-status', plugin_dir_url(__FILE__) . 'sheet-status.css', [], '1.16.0');
}, 102);
