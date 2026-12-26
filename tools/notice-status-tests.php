<?php
define('ABSPATH', __DIR__);
function add_action(...$args) {}
function get_post_meta(...$args) { return $GLOBALS['notices']; }
function ziggurat_manual_targets($project) { return $GLOBALS['targets']; }
function sanitize_text_field($value) { return $value; }
function ziggurat_bot_debug_clean($value) { return $value; }
require __DIR__ . '/../plugins/ziggurat-rubika-projects/sheet-status.php';
function expect($actual, $expected, $label) {
    if ($actual !== $expected) throw new Exception($label . ': ' . json_encode($actual));
}
expect(ziggurat_sheet_status_tone(['sent', 'sent']), 'sent', 'All destinations delivered');
expect(ziggurat_sheet_status_tone(['sent', 'queued']), 'pending', 'Pending destination');
expect(ziggurat_sheet_status_tone(['upload_error', 'queued']), 'error', 'Stopped destination has precedence');
expect(ziggurat_sheet_status_tone(['sent', 'never']), 'neutral', 'No false all-delivered state');
expect(ziggurat_sheet_status_tone([]), 'neutral', 'No recipients');
$GLOBALS['targets'] = [['name'=>'Installer', 'provider'=>'rubika', 'type'=>'installer', 'group'=>'test-group', 'ready'=>true]];
$base = ['provider'=>'rubika', 'recipient_type'=>'installer', 'group'=>'test-group', 'kind'=>'created', 'event'=>'a', 'created_at'=>'2026-12-21T10:00:00+00:00', 'updated_at'=>'2026-12-21T10:00:01+00:00', 'status'=>'upload_error'];
$GLOBALS['notices'] = [$base, array_merge($base, ['kind'=>'work_received', 'status'=>'sent', 'created_at'=>'2026-12-21T10:01:00+00:00'])];
$report = ziggurat_sheet_status_report(['id'=>1], [], []);
expect($report['tone'], 'error', 'Accounting message must not hide failed image');
$GLOBALS['notices'][] = array_merge($base, ['kind'=>'saved', 'status'=>'sent', 'event'=>'b', 'created_at'=>'2026-12-21T10:02:00+00:00']);
expect(ziggurat_sheet_status_report(['id'=>1], [], [])['tone'], 'sent', 'Successful retry supersedes failure');
$GLOBALS['notices'] = [array_merge($base, ['status'=>'waiting_image'])];
$cron = [1800000000=>['ziggurat_rubika_send_project'=>[['args'=>[1,2,'test-group','rubika','created','a',0]]]]];
$report = ziggurat_sheet_status_report(['id'=>1], $cron, []);
expect($report['targets'][0]['attempt'], 3, 'Actual queued attempt');
expect($report['targets'][0]['next_attempt_at'], gmdate('c', 1800000000), 'Actual cron date');
expect(isset($report['targets'][0]['group']), false, 'Group not exposed');
$GLOBALS['notices'] = [array_merge($base, ['status'=>'retrying', 'attempts_completed'=>2, 'max_attempts'=>5, 'last_failure'=>'upload_error'])];
$report = ziggurat_sheet_status_report(['id'=>1], $cron, []);
expect($report['tone'], 'pending', 'Retry must remain yellow');
expect($report['targets'][0]['attempts_completed'], 2, 'Completed attempts visible');
expect($report['targets'][0]['last_failure'], 'upload_error', 'Retry reason visible');
$GLOBALS['targets'][0]['ready'] = false;
expect(ziggurat_sheet_status_report(['id'=>1], [], [])['tone'], 'error', 'Missing credential is configuration failure');
echo "14 status checks passed\n";
