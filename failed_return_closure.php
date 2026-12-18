<?php
// Receipt-backed closure only. This module never posts or changes inventory quantities.
function rf_failed_return_totals($t){
 $o=$t['o'];if(prc_issue($t,rf_journal()[$t['key']]??[]))return null;if(!$o||$o['posting']!=='Posted'||!in_array(oa_reported($o)['status'],['Cancelled','Failed Delivery'],true)||$t['wrong'])return null;
 $expected=om_existing_totals($o['id']);if(!$expected||array_filter($expected,fn($q)=>(int)$q<=0))return null;$actual=[];
 foreach(array_merge($t['receipts'],$t['legacy']) as $r){
  // Modern receipts are already filtered to Posted batches and non-reversed rows by rf_target.
  if(isset($r['batch_status'])&&$r['batch_status']!=='Posted')return null;
  if(!isset($r['batch_status'])&&!empty($r['batch_id'])&&om_query('SELECT status FROM inflow_batches WHERE id=?',[$r['batch_id']])->fetchColumn()!=='Confirmed')return null;
  $pid=(int)$r['product_id'];$qty=(int)$r['qty'];if($qty<=0||!isset($expected[$pid]))return null;$actual[$pid]=($actual[$pid]??0)+$qty;
 }
 ksort($actual,SORT_NUMERIC);ksort($expected,SORT_NUMERIC);
 if($actual!=$expected)return null;return $expected;
}
function rf_failed_return_close_order($order,$batch=null){
 if(!can_action('return_confirm'))return false;
 return process_transaction(function()use($order,$batch){
  $o=om_order($order['id'],true);if($o['posting']!=='Posted'||!in_array(oa_reported($o)['status'],['Cancelled','Failed Delivery'],true))return false;
  unset($GLOBALS['RF_JOURNAL']);$t=rf_target(['platform'=>$o['platform'],'order'=>$o['order_no']]);$totals=rf_failed_return_totals($t);if(!$totals)return false;
  $saved=rf_journal()[$t['key']]??[];if(rf_claim_settled($saved))return false;
  $status=oa_reported($o)['status'];$decision='Completed — '.$status.' return received';
  $closed=($saved['case_status']??'')==='Resolved'&&!empty($saved['failed_return_auto_closed'])&&($saved['accepted_received_totals']??null)==$totals&&($saved['closed_platform_status']??'')===$status;
  if($closed&&$o['monitoring']==='Resolved'&&$o['aftersales_resolution']==='Receipt Linked'&&$o['exception_text']===''&&$o['platform_status']===$status)return true;
  om_query("UPDATE om_orders SET status_changed_at=IF(platform_status<>?,NOW(),status_changed_at),platform_status=?,monitoring='Resolved',aftersales_resolution='Receipt Linked',exception_text='',revision=revision+1 WHERE id=?",[$status,$status,$o['id']]);
  om_query('UPDATE om_alerts SET resolved=1 WHERE order_id=?',[$o['id']]);
  $d=$saved;unset($d['event_id'],$d['actor'],$d['recorded_at']);
  $d=array_replace($d,['key'=>$t['key'],'platform'=>$o['platform'],'order'=>$o['order_no'],'inspection'=>'Inspected','case_status'=>'Resolved','return_closed'=>true,'failed_return_auto_closed'=>true,'closed_platform_status'=>$status,'accepted_received_totals'=>$totals,'return_decision'=>$decision,'entry_mode'=>'Automatic closure: all original dispatched SKU quantities have posted return receipts.','stock_effect'=>'No stock change; actual receiving was already posted.','stock_changed'=>false]);
  if(isset($saved['event_id']))$d['related_return_event_id']=$saved['event_id'];
  if(empty($d['claims'])||in_array($d['claims'],['Not Yet Assessed','Not Applicable'],true))$d['claims']='Not Applicable';
  $d['remarks']=$saved['remarks']??'Complete actual return received and inspected through posted Inflow.';$d['attachment']=$saved['attachment']??null;
  if($batch!==null)$d['return_batch_id']=(int)$batch;
  om_event($o['id'],null,'Return follow-up workflow',$d);unset($GLOBALS['RF_JOURNAL']);
  om_event($o['id'],null,'Cancelled / failed delivery return automatically closed',['platform_status'=>$status,'case_status'=>'Resolved','receipt_totals'=>$totals,'previous_monitoring'=>$o['monitoring'],'stock_changed'=>false]);
  audit('Close completed courier return','Return',$o['order_no'],$decision.'; existing posted receipts retained; no stock posting.');return true;
 });
}
function rf_sync_failed_returns(){
 if(!can_action('return_confirm'))return;
 // Include cases without an old customer-acceptance journal. Reuse the request's status snapshot.
 $journal=rf_journal();$probe=om_query('SELECT * FROM om_orders ORDER BY id LIMIT 1')->fetch();if(!$probe)return;oa_reported($probe);
 $ids=[];foreach($GLOBALS['OA_REPORTS']??[] as $id=>$report)if(in_array($report['status']??'',['Cancelled','Failed Delivery'],true))$ids[]=(int)$id;
 $candidates=[];foreach(array_chunk($ids,400) as $batch){$marks=implode(',',array_fill(0,count($batch),'?'));foreach(om_query("SELECT * FROM om_orders WHERE posting='Posted' AND id IN ($marks)",$batch) as $o)$candidates[$o['id']]=$o;}
 foreach(om_query("SELECT * FROM om_orders WHERE posting='Posted' AND platform_status IN ('Cancelled','Failed Delivery')") as $o)$candidates[$o['id']]=$o;
 foreach($candidates as $o){
  if(!in_array(oa_reported($o)['status'],['Cancelled','Failed Delivery'],true))continue;
  $saved=$journal[hash('sha256',$o['platform'].'|'.$o['order_no'])]??[];
  if(rf_claim_settled($saved))continue;
  if(!empty($saved['failed_return_auto_closed'])&&($saved['case_status']??'')==='Resolved'&&($saved['closed_platform_status']??'')===oa_reported($o)['status']&&$o['monitoring']==='Resolved'&&$o['aftersales_resolution']==='Receipt Linked'&&$o['exception_text']===''&&$o['platform_status']===oa_reported($o)['status'])continue;
  $t=rf_target(['platform'=>$o['platform'],'order'=>$o['order_no']]);if(rf_failed_return_totals($t))rf_failed_return_close_order($o);
 }
}
