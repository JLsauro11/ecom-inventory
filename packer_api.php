<?php
require __DIR__.'/lib.php';require_login();header('Cache-Control: private, no-store');header('Content-Type: application/json; charset=utf-8');
try{pk_require();if(isset($_REQUEST['expected_user'])&&(int)$_REQUEST['expected_user']!==current_user()['id']){http_response_code(409);echo pk_json(['ok'=>false,'error'=>'Account changed. Refresh this page before continuing.','account_changed'=>true]);exit;}$a=$_REQUEST['action']??'boot';$post=$_SERVER['REQUEST_METHOD']==='POST';$read=['boot','lookup','detail','list','performance','rewards','settings','people','diagnostics','photo_followups','workspace','daily'];if(!in_array($a,$read,true)||($a==='lookup'&&$post)){if(!$post)throw new Exception('Use POST.');verify_csrf();}session_write_close();$r=null;
 switch($a){
 case 'boot':$r=['user'=>current_user(),'manager'=>pk_manager(),'admin'=>access_profile()==='Admin','ready'=>pk_ready(),'csrf'=>csrf_token(),'gd'=>extension_loaded('gd'),'https'=>(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')||in_array($_SERVER['SERVER_NAME']??'',['127.0.0.1','localhost'],true)];if(pk_ready()){$r['totals']=pk_totals($_GET['month']??date('Y-m'));if(pk_manager())$r['indexed']=(int)om_query('SELECT COUNT(*) FROM pk_orders')->fetchColumn();}break;
 case 'setup':pk_setup();$r=['message'=>'Module enabled. Index existing orders next.'];break;
 case 'index':$r=pk_index_batch((int)($_POST['after']??0));break;
 case 'device':$d=pk_device($_POST['device']??'',$_POST['alias']??'Phone');$r=['id'=>(int)$d['id'],'alias'=>$d['alias_name']];break;
 case 'workspace':$r=pk_workspace_data($_GET);break;
 case 'daily':$r=pk_daily_accomplishment($_GET['date']??date('Y-m-d'));break;
 case 'quick_lookup':$r=pk_quick_lookup($_POST['q']??'');break;
 case 'mobile_prepare':pk_mobile_indexes();$r=['message'=>'Mobile database indexes ready. Prepare existing search references next.'];break;
 case 'lookup':$r=pk_lookup(($post?$_POST:$_GET)['q']??'',$post);foreach($r as &$v){$t=om_query('SELECT t.id,t.revision,t.owner_id,t.completed_at,u.name owner_name FROM pk_tasks t LEFT JOIN users u ON u.id=t.owner_id WHERE parcel_key=?',[$v['key']])->fetch();$v['task']=$t?:null;}unset($v);break;
 case 'preview':$r=pk_order_preview($_POST['key']??'',$_POST['q']??'');break;
 case 'diagnostics':$r=pk_lookup_diagnostics();break;
 case 'claim':$r=['id'=>pk_claim($_POST['key']??'',$_POST['q']??'',$_POST['revision']??null,!empty($_POST['take']))];break;
 case 'photo_followups':$r=pk_photo_followups((int)($_GET['page']??1));break;
 case 'list':$r=pk_list($_GET);break;
 case 'detail':pk_need();$r=pk_detail((int)($_GET['id']??0));break;
 case 'upload':$r=pk_upload($_POST,$_FILES['photo']??null);break;
 case 'credit':pk_credit((int)$_POST['id'],(int)$_POST['to'],$_POST['reason']??'');$r=['message'=>'Credit correction recorded.'];break;
 case 'supersede':pk_supersede((int)$_POST['id'],$_POST['reason']??'');$r=['message'=>'Photo correction recorded. Original preserved.'];break;
 case 'people':pk_require(true);$r=array_values(array_filter(om_query("SELECT id,name,role FROM users WHERE active=1 AND approval_status='Approved' ORDER BY name")->fetchAll(),fn($u)=>in_array(access_role_profile($u['role']),['Fulfillment Packer','Operations Lead','Admin'],true)));break;
 case 'performance':pk_require(true);$r=pk_performance($_GET);$r['users']=om_query("SELECT id,name FROM users WHERE active=1 AND role IN ('Fulfillment Packer','Admin','Operations Lead') ORDER BY name")->fetchAll();break;
 case 'rewards':pk_require(true);pk_need();$month=$_GET['month']??date('Y-m');pk_period(['month'=>$month]);$c=om_query('SELECT * FROM pk_cycles WHERE month_key=?',[$month])->fetch();$r=$c?json_decode($c['report_json'],true):pk_reward_preview($month);$r['digest']=$c['digest']??'';$r['cycles']=om_query('SELECT month_key,status,validated_at,approved_at FROM pk_cycles ORDER BY month_key DESC')->fetchAll();break;
 case 'validate':$r=pk_reward_validate($_POST['month']??'');break;
 case 'finalize':$r=pk_reward_finalize($_POST['month']??'',$_POST['digest']??'');break;
 case 'incident':pk_incident($_POST);$r=['message'=>'Incident recorded for supervisor validation.'];break;
 case 'incident_decide':pk_incident_decide((int)$_POST['id'],$_POST['decision']??'',$_POST['reason']??'');$r=['message'=>'Incident decision recorded.'];break;
 case 'settings':pk_require(true,true);$r=['index_after'=>(int)setting('pk_reference_index_after','0'),'rules'=>pk_rules(),'retention_days'=>(int)setting('pk_retention_days','0'),'devices'=>om_query('SELECT d.id,d.alias_name,d.user_id,u.name,d.created_at,d.last_seen_at,d.revoked_at FROM pk_devices d JOIN users u ON u.id=d.user_id ORDER BY d.id DESC LIMIT 100')->fetchAll(),'archive'=>pk_retention_candidates(),'photo_storage'=>pk_root(),'gd'=>extension_loaded('gd'),'scanner'=>is_file(__DIR__.'/assets/packer_scanner.js')];break;
 case 'rules':pk_save_rules($_POST);$r=['message'=>'New rules version approved by Admin.'];break;
 case 'retention':pk_require(true,true);$days=filter_var($_POST['days']??'',FILTER_VALIDATE_INT);if($days===false||($days!==0&&$days<30)||$days>3650)throw new Exception('Use 0 to retain indefinitely, or 30–3650 days.');set_setting('pk_retention_days',(string)$days);pk_event(null,'Retention policy approved',['days'=>$days,'automatic_deletion'=>false]);$r=['message'=>'Policy saved. Archiving still requires reviewed selection.'];break;
 case 'archive':pk_archive($_POST['ids']??[],!empty($_POST['ack']));$r=['message'=>'Selected media archived. Metadata and history retained.'];break;
 case 'revoke':pk_require(true,true);process_transaction(function(){om_query('UPDATE pk_devices SET revoked_at=NOW() WHERE id=? AND revoked_at IS NULL',[(int)$_POST['id']]);pk_event(null,'Device revoked',['device'=>(int)$_POST['id']]);});$r=['message'=>'Device registration revoked.'];break;
 default:throw new Exception('Unknown packing action.');
 }echo pk_json(['ok'=>true,'data'=>$r]);
}catch(Throwable $e){http_response_code(400);$message=$e instanceof PDOException?'The record could not be saved. Retry or contact Admin.':$e->getMessage();$diagnostic=null;if($e instanceof PDOException&&in_array($a??'',['lookup','preview','quick_lookup'],true)){$diagnostic=pk_lookup_diagnostic($e);$message='Order search is unavailable. Admin diagnostic reference: '.$diagnostic;}echo pk_json(['ok'=>false,'error'=>$message,'diagnostic'=>$diagnostic]);}
