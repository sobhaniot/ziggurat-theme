<?php
// Isolated sender simulation: no network or WordPress database is used.
define('ABSPATH', __DIR__);
$GLOBALS['meta']=[];$GLOBALS['jobs']=[];$GLOBALS['events']=[];$GLOBALS['sent_calls']=0;
function get_post_meta($id,$key,$single=true){return $GLOBALS['meta'][$key]??'';}
function update_post_meta($id,$key,$value){$GLOBALS['meta'][$key]=$value;if(strpos($key,'_ziggurat_rubika_notice_')===0){$GLOBALS['meta']['_ziggurat_bot_notice_details'][$key]['status']=$value;$GLOBALS['meta']['_ziggurat_bot_notice_details'][$key]['updated_at']=gmdate('c');}return true;}
function wp_next_scheduled($hook,$args){foreach($GLOBALS['jobs'] as $j)if($j['args']===$args)return $j['time'];return false;}
function wp_schedule_single_event($time,$hook,$args,$error=false){$GLOBALS['jobs'][]=['time'=>$time,'args'=>$args];return true;}
function ziggurat_bot_debug_event($type,$details){$GLOBALS['events'][]=[$type,$details];}
function ziggurat_sheet_notice_kind($kind){return in_array($kind,['created','saved','started','finished','company_started','company_saved','company_finished','daily'],true);}
function ziggurat_bot_token($provider){return 'test';}
function zigurat_workflow_project_record($id){return ['id'=>$id,'title'=>'Test','client'=>'Company','stage'=>'production','notes'=>'Task','work_items'=>[]];}
function add_option(...$args){return true;}function delete_option(...$args){}
function get_option($key,$default=[]){return $default;}
function ziggurat_bot_group_option($p){return 'groups';}
function ziggurat_rubika_company_group($name,$provider){return 'group';}
function ziggurat_browser_render_file($key){return __FILE__;}
function ziggurat_browser_render_company_key($p,$f){return 'cache';}
function wp_strip_all_tags($v){return strip_tags($v);}
function wp_json_encode($v){return json_encode($v);}
function wp_remote_post($url,$options){if(strpos($url,'requestSendFile')!==false)return ['status'=>200,'body'=>json_encode(['status'=>'OK','data'=>['upload_url'=>'https://example.test/upload']])];$GLOBALS['sent_calls']++;return $GLOBALS['send_result'];}
function wp_remote_retrieve_body($r){return $r['body']??'';}
function wp_remote_retrieve_response_code($r){return $r['status']??0;}
function is_wp_error($v){return $v instanceof Exception;}
function ziggurat_bot_upload_image(...$args){return $GLOBALS['upload_result'];}
function ziggurat_bot_debug_clean($s){return $s;}
require __DIR__.'/../plugins/ziggurat-rubika-projects/retry-notices.php';
$src=file_get_contents(__DIR__.'/../plugins/ziggurat-rubika-projects/ziggurat-rubika-projects.php');
$start=strpos($src,"add_action('ziggurat_rubika_send_project', function (")+strlen("add_action('ziggurat_rubika_send_project', ");
$end=strpos($src,'}, 10, 7);',$start);
$worker=eval('return '.substr($src,$start,$end-$start+1).';');
$key='_ziggurat_rubika_notice_'.hash('sha256','rubika:group:event');
function reset_case(){global $key;$GLOBALS['meta']=['_ziggurat_bot_notice_details'=>[$key=>['provider'=>'rubika','recipient_type'=>'company','group'=>'group','kind'=>'company_started','event'=>'event','created_at'=>gmdate('c')]]];$GLOBALS['jobs']=[];$GLOBALS['sent_calls']=0;}
function expect($condition,$name){if(!$condition)throw new Exception($name);}
reset_case();$GLOBALS['upload_result']=[200,['status'=>'SERVER_ERROR']];
foreach([60,180,600,1800] as $attempt=>$delay){$GLOBALS['jobs']=[];$before=time();$worker(1,$attempt,'group','rubika','company_started','event',0);expect($GLOBALS['meta'][$key]==='retrying','Failure must wait in yellow');expect(count($GLOBALS['jobs'])===1,'Exactly one retry');expect(abs($GLOBALS['jobs'][0]['time']-$before-$delay)<=1,'Delay '.$delay);expect($GLOBALS['jobs'][0]['args'][1]===$attempt+1,'Attempt increments');}
$GLOBALS['jobs']=[];$worker(1,4,'group','rubika','company_started','event',0);expect($GLOBALS['meta'][$key]==='upload_error','Stop after fifth total attempt');expect(!$GLOBALS['jobs'],'No sixth attempt');expect($GLOBALS['sent_calls']===0,'Failed upload never calls send');
reset_case();$GLOBALS['upload_result']=[401,['status'=>'INVALID_TOKEN']];$worker(1,0,'group','rubika','company_started','event',0);expect(!$GLOBALS['jobs'],'Permanent error must stop');
reset_case();$GLOBALS['upload_result']=[200,['data'=>['file_id'=>'test-file']]];$GLOBALS['send_result']=new Exception('Timeout');$worker(1,0,'group','rubika','company_started','event',0);expect($GLOBALS['meta'][$key]==='delivery_unknown'&&!$GLOBALS['jobs'],'Ambiguous send must not repeat');
reset_case();$GLOBALS['send_result']=['status'=>200,'body'=>json_encode(['status'=>'OK','data'=>['message_id'=>'test-message']])];$worker(1,1,'group','rubika','company_started','event',0);$worker(1,1,'group','rubika','company_started','event',0);expect($GLOBALS['sent_calls']===1,'Duplicate worker must not resend success');expect($GLOBALS['meta']['_ziggurat_bot_notice_details'][$key]['attempts_completed']===2,'Successful attempt counter');
reset_case();$GLOBALS['send_result']=['status'=>429,'body'=>json_encode(['status'=>'TOO_MANY_REQUESTS'])];$worker(1,0,'group','rubika','company_started','event',0);expect($GLOBALS['meta'][$key]==='retrying'&&count($GLOBALS['jobs'])===1,'Rate limit retries');
reset_case();$GLOBALS['meta']['_ziggurat_bot_notice_details']['newer']=['provider'=>'rubika','recipient_type'=>'company','group'=>'group','kind'=>'company_saved'];$worker(1,1,'group','rubika','company_started','event',0);expect($GLOBALS['meta'][$key]==='superseded'&&$GLOBALS['sent_calls']===0,'New request cancels old retry');
echo "Sender tests passed: 4 delays, 5-attempt cap, no duplicate/superseded delivery, permanent rejection, ambiguous send, rate limit.\n";
