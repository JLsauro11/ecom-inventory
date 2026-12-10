<?php
// A verified team dispatch error is different from an unidentified wrong return.
// The original dispatch is retained. Three linked ledger legs correct it and receive the actual SKU.
function wis_row($r){return ($r['condition']??'')==='Wrong Item Sent';}
function wis_details($r){
 if(!wis_row($r))return [];
 $pid=whole_number($r['actual_product_id']??0,'Actual returned Product / SKU',1);
 $p=active_product($pid);$condition=$r['actual_condition']??'';
 if(!in_array($condition,['Good Item','Damaged / Leak','For Repackaging'],true))throw new Exception('Choose the actual returned item condition.');
 if($pid===(int)($r['product_id']??0))throw new Exception('Wrong Item Sent requires a different actual SKU. Use the normal return condition for the original SKU.');
 $note=trim((string)($r['wrong_sent_remarks']??''));if(mb_strlen($note)<3||mb_strlen($note)>2000)throw new Exception('Explain the verified wrong item sent (3–2000 characters).');
 if(empty($r['wrong_sent_ack']))throw new Exception('Confirm this is a verified team dispatch error, not an unidentified / replaced parcel.');
 if($condition==='For Repackaging')packaging_require();
 return ['actual_product_id'=>$pid,'actual_sku'=>$p['master_sku'],'actual_name'=>$p['name'],'actual_condition'=>$condition,'wrong_sent_remarks'=>$note,'wrong_sent_ack'=>true];
}
function wis_product_ids($rows){$ids=array_map('intval',array_column($rows,'product_id'));foreach($rows as $r)if(wis_row($r))$ids[]=(int)($r['actual_product_id']??0);$ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);return $ids;}
function wis_plan($rows){
 $delta=[];$stock=[];$legs=[];
 foreach($rows as $r)if(wis_row($r)){
  $d=wis_details($r);if(($r['source_mode']??'')!=='original')throw new Exception('Wrong Item Sent requires the exact original dispatched order. Unrecorded orders must use investigation custody.');
  $expected=(int)$r['product_id'];$actual=$d['actual_product_id'];$q=(int)$r['qty'];$pl=$r['platform'];
  $legs[]=['row'=>$r['row'],'expected'=>$expected,'actual'=>$actual,'qty'=>$q,'condition'=>$d['actual_condition']];
  $delta[$pl][$expected]=($delta[$pl][$expected]??0)+$q;
  $delta[$pl][$actual]=($delta[$pl][$actual]??0)-($d['actual_condition']==='Good Item'?0:$q);
 }
 foreach($delta as $pl=>$items){ksort($items,SORT_NUMERIC);foreach($items as $pid=>$change){check_platform_alignment($pid);$s=stock_row($pid);$available=platform_qty($pl,$pid);$reserved=om_reserved($pid,$pl);if($change<0&&($available+$change<$reserved||$s['current']+$change<$s['reserved']))throw new Exception('Actual SKU '.$s['master_sku'].' has insufficient unreserved stock for the verified dispatch correction. Reconcile the stock discrepancy first; no return has been posted.');$stock[$pl.'|'.$pid]=['sellable'=>$s['current'],'non_sellable'=>$s['nonsellable'],'physical'=>$s['physical'],'platform'=>$available,'reserved'=>$reserved];}}
 return ['delta'=>$delta,'stock'=>$stock,'legs'=>$legs];
}
function wis_description($r){if(!wis_row($r))return '';return ($r['actual_sku']??'').' · '.($r['actual_name']??'').' × '.(int)$r['qty'].' · '.($r['actual_condition']??'').'; '.($r['wrong_sent_remarks']??'');}
function wis_post($b,$rows){
 $plan=wis_plan($rows);$uid=current_user()['id'];
 foreach($rows as &$r)if(wis_row($r)){
  $d=wis_details($r);$pid=(int)$r['product_id'];$actual=$d['actual_product_id'];$qty=(int)$r['qty'];$ref=$b['batch_ref'].'-WIS-'.$r['row'];$pl=$r['platform'];$date=$r['date'];
  $dispatch=om_query("SELECT id,qty,txn_date FROM outflows WHERE platform=? AND order_id=? AND product_id=? AND type='Order' AND reversed_by_request IS NULL ORDER BY id FOR UPDATE",[$pl,$r['order'],$pid])->fetchAll();
  if(!$dispatch)throw new Exception('Original dispatch is no longer available. Reopen the return review.');
  $note='Wrong Item Sent; order '.$r['order'].'; '.$ref.'; expected '.$r['sku'].'; actual '.$d['actual_sku'].'; '.$d['wrong_sent_remarks'];
  om_query("INSERT INTO inflows(txn_date,reference_no,source_name,source_platform,product_id,source_qty,source_uom,qty,type,remarks,user_id) VALUES(?,?,?,?,?,?,'pc',?,'Wrong Item Sent Correction',?,?)",[$date,$ref,$r['order'],$pl,$pid,$qty,$qty,$note,$uid]);$restore=(int)db()->lastInsertId();
  om_query("INSERT INTO outflows(txn_date,platform,order_id,product_id,qty,type,remarks,user_id) VALUES(?,?,?,?,?,'Wrong Item Sent Correction',?,?)",[$date,$pl,$r['order'],$actual,$qty,$note,$uid]);$dispatchCorrection=(int)db()->lastInsertId();
  $receipt=null;$ns=null;$good=$d['actual_condition']==='Good Item';
  if($good){om_query("INSERT INTO inflows(txn_date,reference_no,source_name,source_platform,product_id,source_qty,source_uom,qty,type,remarks,user_id) VALUES(?,?,?,?,?,?,'pc',?,'Wrong Item Sent Return',?,?)",[$date,$ref,$r['order'],$pl,$actual,$qty,$qty,$note,$uid]);$receipt=(int)db()->lastInsertId();}
  else{om_query("INSERT INTO non_sellable(txn_date,platform,order_id,product_id,qty,condition_type,action_type,status,origin,sellable_deducted,remarks,user_id) VALUES(?,?,?,?,?,?,'Return Order',?,'Order Return',0,?,?)",[$date,$pl,$b['batch_ref'],$actual,$qty,$d['actual_condition'],$d['actual_condition']==='For Repackaging'?'Pending':'Recorded',$note,$uid]);$ns=(int)db()->lastInsertId();if($d['actual_condition']==='For Repackaging')packaging_initialize($ns);}
  // Scope completion belongs to the original order/SKU; stock receipt belongs to the actual SKU.
  // Keep stock IDs in the immutable row journal, not misleading original-SKU receipt links.
  om_query('INSERT INTO posted_returns(batch_id,platform,original_ref,product_id,qty,good_qty,damaged_qty,txn_date,user_id,dedupe_key) VALUES(?,?,?,?,?,0,0,?,?,?)',[$b['id'],$pl,$r['order'],$pid,$qty,$date,$uid,hash('sha256','return|'.$b['id'].'|'.$r['row'])]);
  $r['wrong_sent_posting']=['version'=>1,'reference'=>$ref,'scope_receipt_id'=>(int)db()->lastInsertId(),'original_dispatch_ids'=>array_map('intval',array_column($dispatch,'id')),'restore_inflow_id'=>$restore,'actual_dispatch_outflow_id'=>$dispatchCorrection,'actual_return_inflow_id'=>$receipt,'actual_non_sellable_id'=>$ns,'posted_by'=>$uid,'posted_at'=>date(DATE_ATOM)];
  $o=or_find_reference($pl,om_shops()[$pl],$r['order']);om_event($o['id']??null,null,'Wrong item sent — corrected and received',['return_batch_id'=>(int)$b['id'],'row'=>$r['row'],'order'=>$r['order'],'platform'=>$pl,'tracking'=>$r['receipt_reference'],'expected_product_id'=>$pid,'actual_product_id'=>$actual,'expected_sku'=>$r['sku'],'actual_sku'=>$d['actual_sku'],'actual_condition'=>$d['actual_condition'],'qty'=>$qty,'remarks'=>$d['wrong_sent_remarks'],'movements'=>$r['wrong_sent_posting'],'original_dispatch_retained'=>true]);
  if($ns)audit('Non-Sellable entry details','Non-Sellable','NS-'.$ns,json_encode(['wrong_item_sent'=>['order'=>$r['order'],'platform'=>$pl,'batch_id'=>(int)$b['id'],'batch_ref'=>$b['batch_ref'],'batch_status'=>'Posted','tracking'=>$r['tracking_no'],'parcel'=>$r['receipt_reference'],'damage_type'=>'Wrong item sent return','condition_remarks'=>$d['wrong_sent_remarks'],'verification'=>'Verified team dispatch error; expected '.$r['sku'].'; actual '.$d['actual_sku']]]));
 }unset($r);
 // Apply the net allocation delta once per SKU. Avoid temporary false negative-stock alerts.
 foreach($plan['delta'] as $pl=>$items){ksort($items,SORT_NUMERIC);foreach($items as $pid=>$delta){if($delta)change_platform_stock($pl,$pid,$delta,$b['batch_ref'],$rows[0]['date']);check_platform_alignment($pid);}}
 return $rows;
}
function wis_packer_record($b,$rows){
 $groups=[];foreach($rows as $r)if(wis_row($r))$groups[$r['platform'].'|'.$r['order']][]=$r;
 foreach($groups as $items){$r=$items[0];$o=or_find_reference($r['platform'],om_shops()[$r['platform']],$r['order']);$tasks=[];
  if($o&&pk_ready())$tasks=om_query('SELECT t.* FROM pk_tasks t JOIN pk_members m ON m.task_id=t.id WHERE m.order_id=? AND t.completed_at IS NOT NULL ORDER BY t.id FOR UPDATE',[$o['id']])->fetchAll();
  // Never attribute a past parcel to the current owner or invent a packer when evidence is absent.
  $task=count($tasks)===1?$tasks[0]:null;$credited=$task?(int)$task['credited_id']:0;
  $detail=['return_batch_id'=>(int)$b['id'],'order'=>$r['order'],'items'=>array_map('wis_description',$items),'task_id'=>$task['id']??null,'credited_packer_id'=>$credited?:null,'credited_packer'=>$credited?rs8_user_name($credited):'No unique completed packing record','qualification'=>'Actual return removes the parcel delivery qualification once. Packed accomplishment / photos remain.','additional_penalty'=>'Requires existing Operations Lead / Admin incident review.'];
  if($task&&$credited){$ref='WIS-'.$b['id'].'-'.$task['id'];$incident=om_query("SELECT id FROM pk_incidents WHERE task_id=? AND category='Wrong item' AND status IN ('Pending','Approved') LIMIT 1",[$task['id']])->fetchColumn();if(!$incident){om_query("INSERT INTO pk_incidents(incident_ref,task_id,responsible_id,stage,category,reason,created_by) VALUES(?,?,?,'Packed','Wrong item',?,?)",[$ref,$task['id'],$credited,implode('; ',$detail['items']).'; Order '.$r['order'].'; '.$b['batch_ref'],current_user()['id']]);$incident=(int)db()->lastInsertId();}$detail['incident_id']=(int)$incident;pk_event($task['id'],'Wrong item sent return linked',$detail);}
  om_event($o['id']??null,null,'Wrong item sent — packing record',$detail);
 }
}
function wis_finish($b,$rows){
 wis_packer_record($b,$rows);$orders=[];foreach($rows as $r)if(wis_row($r))$orders[$r['platform'].'|'.$r['order']]=$r;
 foreach($orders as $r){$o=or_find_reference($r['platform'],om_shops()[$r['platform']],$r['order']);if(!$o||oa_reported($o)['status']!=='Return / Refund'||!oa_received_complete($o))continue;unset($GLOBALS['RF_JOURNAL']);$t=rf_target(['platform'=>$r['platform'],'order'=>$r['order']]);$s=rf_state($t);if(rf_claim_settled($s['saved'])||!empty($s['saved']['return_closed']))continue;rf_save(['platform'=>$r['platform'],'order'=>$r['order'],'revision'=>$s['event_id'],'case_action'=>'accept_return_close','return_complete_ack'=>1,'remarks'=>'Verified Wrong Item Sent; actual items inspected and received. '.$b['batch_ref'].'; '.$r['wrong_sent_remarks']]);}
}
function wis_reversal_guard($plan){
 if(($plan['type']??'')==='Return'){$b=return_batch($plan['id']);if(array_filter(json_decode($b['rows_json'],true)?:[],'wis_row'))throw new Exception('This return contains a linked Wrong Item Sent correction. Individual reversal would break its three stock legs; preserve the linked journal and use a reviewed inventory correction.');}
 foreach(array_merge($plan['inflows']??[],$plan['outflows']??[]) as $r)if(str_starts_with($r['type']??'','Wrong Item Sent'))throw new Exception('Wrong Item Sent stock legs cannot be reversed individually. Review the linked return and correction journal.');
}
function wis_history_html($r){if(!wis_row($r))return '';return '<div class="wis-history"><strong>Wrong Item Sent</strong><p>Actual return: '.e(wis_description($r)).'</p><small>Expected SKU restored by correction; actual SKU dispatch corrected and received once.</small><a class="btn ghost sm" href="?page=product_detail&amp;id='.(int)$r['actual_product_id'].'&amp;from='.e($r['date']).'&amp;to='.e($r['date']).'">Actual SKU movements</a></div>';}
function wis_receipt_line($r){$raw=$r['rows_json']??om_query('SELECT rows_json FROM return_batches WHERE id=?',[$r['batch_id']])->fetchColumn();foreach(json_decode($raw?:'[]',true)?:[] as $line)if(wis_row($line)&&hash('sha256','return|'.$r['batch_id'].'|'.$line['row'])===$r['dedupe_key'])return $line;return null;}
function wis_project_receipt($r){$line=wis_receipt_line($r);if(!$line)return $r;$r['wis_line']=$line;$r['product_id']=(int)$line['actual_product_id'];$r['good_qty']=$line['actual_condition']==='Good Item'?(int)$r['qty']:0;$r['damaged_qty']=$line['actual_condition']==='Damaged / Leak'?(int)$r['qty']:0;$r['repackaging_qty']=$line['actual_condition']==='For Repackaging'?(int)$r['qty']:0;$r['master_sku']=$line['actual_sku'];$r['name']=$line['actual_name'];return $r;}
function wis_movement_index($products,$index){
 $ids=array_values(array_unique(array_map('intval',$products)));if(!$ids)return $index;$marks=implode(',',array_fill(0,count($ids),'?'));
 $sql="SELECT details_json FROM om_events WHERE event_type='Wrong item sent — corrected and received' AND (JSON_EXTRACT(details_json,'$.actual_product_id') IN ($marks) OR JSON_EXTRACT(details_json,'$.expected_product_id') IN ($marks))";
 foreach(om_query($sql,array_merge($ids,$ids)) as $ev){$d=json_decode($ev['details_json'],true);$fields=or_fields_for_ref($d['order'],$d['platform']);$entry=[$fields[0],$fields[1],$fields[2],$d['tracking']?:$fields[3],$d['order']];foreach(['restore_inflow_id'=>'inflows','actual_return_inflow_id'=>'inflows','actual_dispatch_outflow_id'=>'outflows','actual_non_sellable_id'=>'non_sellable'] as $key=>$table)if($d['movements'][$key]??null)$index[$table.'|'.$d['movements'][$key]]=[$entry];}
 return $index;
}
function wis_packing_event_html($d){$h='<p><b>Order '.e($d['order']??'').'</b> · Packed by '.e($d['credited_packer']??'Not recorded').'</p><ul>';foreach($d['items']??[] as $item)$h.='<li>'.e($item).'</li>';return $h.'</ul><p class="pk-note">Actual return recorded. Delivery success credit is removed once; packing photos and packed accomplishment remain.</p>'.(access_page_allowed('inflow')?'<a href="index.php?page=manual_receiving&amp;id='.(int)($d['return_batch_id']??0).'">Return / stock correction history</a>':'');}
