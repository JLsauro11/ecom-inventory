<?php
// Receiving evidence closes the warehouse case. No inventory ledger is written here.
function prc_issue($t,$saved){
 if($t['wrong']||in_array($saved['claims']??'',['For Filing of Claim','Claim Filed','Rejected'],true)||($saved['inspection']??'')==='For Inspection'||!empty($saved['claims_required'])||!empty($saved['stock_reconciliation']))return true;
 foreach($t['receipts'] as $r){foreach(json_decode($r['rows_json']??'[]',true)?:[] as $line)if((string)($line['order']??'')===(string)$t['order']&&(wis_row($line)||uw_wrong($line)))return true;}
 return false;
}
function prc_totals($t,$saved=null){
 $o=$t['o'];if(!$o||$o['posting']!=='Posted')return null;
 $saved=$saved??(rf_journal()[$t['key']]??[]);if(prc_issue($t,$saved)||rf_claim_settled($saved))return null;
 $original=om_existing_totals($o['id']);if(!$original)return null;$actual=[];$latest=null;
 foreach(array_merge($t['receipts'],$t['legacy']) as $r){
  if(isset($r['batch_status'])&&$r['batch_status']!=='Posted')return null;
  if(!isset($r['batch_status'])&&!empty($r['batch_id'])&&om_query('SELECT status FROM inflow_batches WHERE id=?',[$r['batch_id']])->fetchColumn()!=='Confirmed')return null;
  $pid=(int)$r['product_id'];$qty=(int)$r['qty'];if($qty<=0||!isset($original[$pid]))return null;$actual[$pid]=($actual[$pid]??0)+$qty;
  if(isset($r['batch_status'])&&(!$latest||(int)$r['batch_id']>(int)$latest['batch_id']))$latest=$r;
 }
 if(!$actual)return null;
 $expected=$original;$courier=in_array(oa_reported($o)['status'],['Cancelled','Failed Delivery'],true);
 if(!$courier){
  $scope=ri_scope($o);if(!empty($scope['totals']))$expected=$scope['totals'];
  // A verified partial selection completes only the selected customer-return units.
  // Courier failures still require every original dispatched unit.
  if($latest){$rows=array_values(array_filter(json_decode($latest['rows_json']??'[]',true)?:[],fn($r)=>(string)($r['order']??'')===(string)$t['order']));$first=$rows[0]??[];
   if(($first['quantity_policy']??0)==1&&($first['quantity_mode']??'')==='partial'&&mb_strlen(trim($first['quantity_reason']??''))>=3){
    $batchTotals=[];foreach($rows as $r){foreach(['quantity_policy','quantity_mode','expected_quantities','quantity_reason'] as $key)if(($r[$key]??null)!==($first[$key]??null))return null;$pid=(int)($r['product_id']??0);$batchTotals[$pid]=($batchTotals[$pid]??0)+(int)($r['qty']??0);}
    $verified=$first['expected_quantities']??[];ksort($batchTotals,SORT_NUMERIC);ksort($verified,SORT_NUMERIC);if($batchTotals!=$verified)return null;
    // An explicit platform/item scope is not silently reduced by a parcel receipt.
    if(!$scope||($scope['source']??'')==='ICO selected items')$expected=$actual;
   }
  }
 }
 foreach($expected as $pid=>$qty)if(!is_numeric($qty)||(int)$qty<=0||(int)$qty>($original[$pid]??0))return null;
 ksort($actual,SORT_NUMERIC);ksort($expected,SORT_NUMERIC);if($actual!=$expected)return null;
 return $expected;
}
function prc_closed($o){$saved=rf_journal()[hash('sha256',$o['platform'].'|'.$o['order_no'])]??[];return !empty($saved['posted_return_auto_closed'])&&$o['monitoring']==='Resolved'&&$o['aftersales_resolution']==='Receipt Linked'&&(bool)prc_totals(rf_target(['platform'=>$o['platform'],'order'=>$o['order_no']]),$saved);}
function prc_close_order($order,$batch=null){
 if(!can_action('return_confirm'))return false;
 // Keep the established courier and corrected wrong-item workflows intact.
 if(in_array(oa_reported($order)['status'],['Cancelled','Failed Delivery'],true))return false;
 return process_transaction(function()use($order,$batch){
  $o=om_order($order['id'],true);$reported=om_query("SELECT details_json FROM om_events WHERE order_id=? AND event_type='Platform status reported' ORDER BY id DESC LIMIT 1",[$o['id']])->fetchColumn();if($reported)$GLOBALS['OA_REPORTS'][$o['id']]=json_decode($reported,true)?:[];else unset($GLOBALS['OA_REPORTS'][$o['id']]);if(in_array(oa_reported($o)['status'],['Cancelled','Failed Delivery'],true))return false;
  unset($GLOBALS['RF_JOURNAL'],$GLOBALS['RI_SCOPES']);$t=rf_target(['platform'=>$o['platform'],'order'=>$o['order_no']]);$saved=rf_journal()[$t['key']]??[];$totals=prc_totals($t,$saved);if(!$totals)return false;
  if(prc_closed($o)&&($saved['accepted_received_totals']??[])==$totals&&empty($o['exception_text']))return true;
  $scope=ri_scope($o);if(($scope['totals']??null)!=$totals||empty($scope['closed_return']))ri_save($o,['source'=>'Posted return receiving','totals'=>$totals,'file_totals'=>$scope['file_totals']??om_existing_totals($o['id']),'previous_scope'=>$scope,'closed_return'=>true,'verified_by'=>current_user()['id'],'verified_at'=>date('Y-m-d H:i:s'),'stock_changed'=>false]);
  om_query("UPDATE om_orders SET monitoring='Resolved',aftersales_resolution='Receipt Linked',exception_text='',revision=revision+1 WHERE id=?",[$o['id']]);om_query('UPDATE om_alerts SET resolved=1 WHERE order_id=?',[$o['id']]);
  $d=$saved;unset($d['event_id'],$d['actor'],$d['recorded_at']);$d=array_replace($d,['key'=>$t['key'],'platform'=>$t['platform'],'order'=>$t['order'],'inspection'=>'Inspected','claims'=>'Not Applicable','claims_required'=>false,'case_status'=>'Resolved','return_closed'=>true,'posted_return_auto_closed'=>true,'accepted_received_totals'=>$totals,'return_decision'=>'Returned / Closed','entry_mode'=>'Expected return quantities match posted inspected receipts. No additional receiving or stock posting.','stock_changed'=>false]);
  $d['remarks']=$saved['remarks']??'Expected returned items received, inspected and posted through Inflow.';$d['attachment']=$saved['attachment']??null;if($batch!==null)$d['return_batch_id']=(int)$batch;
  om_event($o['id'],null,'Return follow-up workflow',$d);om_event($o['id'],null,'Posted return automatically closed',['receipt_totals'=>$totals,'previous_monitoring'=>$o['monitoring'],'last_platform_status'=>oa_reported($o)['status'],'return_batch_id'=>$batch,'stock_changed'=>false]);audit('Close posted return','Return',$o['order_no'],'Verified posted receiving; no stock addition.');unset($GLOBALS['RF_JOURNAL'],$GLOBALS['GMT_RECEIPTS']);return true;
 });
}
function prc_sync_existing(){
 if(!can_action('return_confirm'))return;
 // Only orders with real receipts and an unfinished warehouse resolution are probed.
 $sql="SELECT DISTINCT o.* FROM om_orders o JOIN (SELECT r.platform COLLATE utf8mb4_unicode_ci platform,r.original_ref COLLATE utf8mb4_unicode_ci ref FROM posted_returns r JOIN return_batches b ON b.id=r.batch_id WHERE r.reversed=0 AND b.status='Posted' UNION SELECT source_platform COLLATE utf8mb4_unicode_ci,reference_no COLLATE utf8mb4_unicode_ci FROM inflows WHERE type='Customer Return - Good' AND reversed_by_request IS NULL UNION SELECT platform COLLATE utf8mb4_unicode_ci,order_id COLLATE utf8mb4_unicode_ci FROM non_sellable WHERE origin='Customer Return' AND reversed_by_request IS NULL) x ON (x.platform=o.platform COLLATE utf8mb4_unicode_ci OR COALESCE(x.platform,'')='') AND x.ref=o.order_no COLLATE utf8mb4_unicode_ci WHERE o.posting='Posted' AND (o.monitoring<>'Resolved' OR o.aftersales_resolution<>'Receipt Linked') ORDER BY o.id";
 foreach(om_query($sql) as $o)prc_close_order($o);
}
