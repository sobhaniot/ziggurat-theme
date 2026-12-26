<?php
if (!defined('ABSPATH')) exit;

/** Failures before sendFile are safe to retry; an ambiguous send is not. */
function ziggurat_notice_transient_failure($http_status, $code = '') {
    $code = strtoupper((string) $code);
    if (in_array($code, ['INVALID_TOKEN', 'UNAUTHORIZED', 'FORBIDDEN', 'INVALID_INPUT', 'INVALID_FILE', 'INVALID_CHAT_ID', 'ACCESS_DENIED'], true)) return false;
    if (in_array((int) $http_status, [400, 401, 403, 404, 413, 415], true)) return false;
    return (int) $http_status === 0 || (int) $http_status === 429 || (int) $http_status >= 500
        || in_array($code, ['SERVER_ERROR', 'TOO_MANY_REQUESTS', 'RATE_LIMIT_EXCEEDED', 'HTTP_REQUEST_FAILED'], true);
}

function ziggurat_notice_retry_or_stop($id, $key, $attempt, $group, $provider, $kind, $event, $only_partner, $failure, $retryable) {
    $delays = [60, 180, 600, 1800];
    $attempt = max(0, (int) $attempt);
    $details = (array) get_post_meta($id, '_ziggurat_bot_notice_details', true);
    $details[$key]['attempts_completed'] = $attempt + 1;
    $details[$key]['max_attempts'] = count($delays) + 1;
    $details[$key]['last_failure'] = $failure;
    $details[$key]['next_attempt_at'] = '';
    $status = $failure;
    if ($retryable && isset($delays[$attempt])) {
        $args = [$id, $attempt + 1, $group, $provider, $kind, $event, $only_partner];
        $timestamp = wp_next_scheduled('ziggurat_rubika_send_project', $args);
        if (!$timestamp) {
            $timestamp = time() + $delays[$attempt];
            $scheduled = wp_schedule_single_event($timestamp, 'ziggurat_rubika_send_project', $args, true);
            if ($scheduled !== true) { $timestamp = false; $status = 'queue_error'; }
        }
        if ($timestamp) {
            $status = $failure === 'render_error' ? 'waiting_image' : 'retrying';
            $details[$key]['next_attempt_at'] = gmdate('c', $timestamp);
        }
    }
    update_post_meta($id, '_ziggurat_bot_notice_details', $details);
    update_post_meta($id, $key, $status);
    ziggurat_bot_debug_event('retry_status', ['project_id'=>$id, 'provider'=>$provider, 'kind'=>$kind,
        'attempts_completed'=>$attempt + 1, 'status'=>$status, 'last_failure'=>$failure,
        'next_attempt_at'=>$details[$key]['next_attempt_at']]);
}

function ziggurat_notice_delivered($id, $key, $attempt) {
    $details = (array) get_post_meta($id, '_ziggurat_bot_notice_details', true);
    $details[$key]['attempts_completed'] = max(0, (int) $attempt) + 1;
    $details[$key]['max_attempts'] = 5;
    $details[$key]['next_attempt_at'] = '';
    $details[$key]['last_failure'] = '';
    update_post_meta($id, '_ziggurat_bot_notice_details', $details);
    update_post_meta($id, $key, 'sent');
}

/** A newer image request supersedes a queued older image for the same recipient. */
function ziggurat_notice_is_superseded($details, $key) {
    $current = $details[$key] ?? null;
    if (!$current || ($current['kind'] ?? '') === 'work_received') return false;
    $after = false;
    foreach ($details as $entry_key => $entry) {
        if ($entry_key === $key) { $after = true; continue; }
        if (!$after || !is_array($entry) || !ziggurat_sheet_notice_kind($entry['kind'] ?? '')) continue;
        if (($entry['provider'] ?? '') === ($current['provider'] ?? '')
            && ($entry['recipient_type'] ?? '') === ($current['recipient_type'] ?? '')
            && ($entry['group'] ?? '') === ($current['group'] ?? '')) return true;
    }
    return false;
}
