<?php
function uw_condition(){return 'Wrong / Replaced Item Received';}
function uw_wrong($row){return ($row['condition']??'')===uw_condition();}
function uw_claim_options(){return ['For Investigation','For Filing of Claim','Claim Filed','Approved','Rejected'];}
function uw_details($item){
 if(!uw_wrong($item))return [];
 if(!ix_cases_ready())throw new Exception('Ask Admin to enable Wrong Item / Claims Cases first.');
 $description=trim((string)($item['actual_description']??''));$remarks=trim((string)($item['case_remarks']??''));$claims=$item['claims_status']??'For Investigation';
 if(mb_strlen($description)<3||mb_strlen($description)>500)throw new Exception('Describe the actual wrong / replaced item received (3–500 characters).');
 if(mb_strlen($remarks)<3||mb_strlen($remarks)>2000)throw new Exception('Enter wrong-item / claims remarks (3–2000 characters).');
 if(!in_array($claims,uw_claim_options(),true))throw new Exception('Select a valid wrong-item claims status.');
 return ['actual_description'=>$description,'case_remarks'=>$remarks,'claims_status'=>$claims];
}
function uw_preflight($rows){
 $parcels=[];foreach($rows as $r)if(uw_wrong($r)){$key=$r['platform'].'|'.mb_strtoupper(trim($r['receipt_reference']?:($r['tracking_no']??'')));$status=$r['claims_status']??'';if(isset($parcels[$key])&&$parcels[$key]!==$status)throw new Exception('Wrong items in the same physical parcel must use the same initial claims status.');$parcels[$key]=$status;}
}
function uw_case_links($caseId){$q=om_query("SELECT details_json FROM return_investigation_events WHERE case_id=? AND event_type='Unified return custody' ORDER BY id LIMIT 1",[$caseId]);$v=$q->fetchColumn();return $v?json_decode($v,true):null;}
function uw_find_cases($platform,$orders){
 if(!ix_cases_ready())return [];$out=[];foreach(om_query("SELECT e.case_id,e.details_json FROM return_investigation_events e JOIN return_investigations c ON c.id=e.case_id WHERE c.platform=? AND e.event_type='Unified return custody'",[$platform]) as $r){$d=json_decode($r['details_json'],true);foreach($d['entries']??[] as $entry)if(in_array((string)$entry['order'],array_map('strval',$orders),true)){$out[$r['case_id']]=ix_case($r['case_id']);break;}}return array_values($out);
}
function uw_create_cases($batch,$rows){
 uw_preflight($rows);$groups=[];foreach($rows as $i=>$r)if(uw_wrong($r))$groups[$r['platform'].'|'.mb_strtoupper(trim($r['receipt_reference']?:$r['tracking_no']))][]=$i;
 foreach($groups as $indices){$first=$rows[$indices[0]];$pl=$first['platform'];$tracking=mb_strtoupper(trim($first['receipt_reference']?:$first['tracking_no']));if($tracking==='')throw new Exception('Verify the wrong-item parcel reference before posting.');if(om_query('SELECT id FROM return_investigations WHERE platform=? AND tracking_no=? FOR UPDATE',[$pl,$tracking])->fetchColumn())throw new Exception('This parcel already has a Wrong Item / Claims Case. Open the existing case; no second receipt.');
  $description=[];$reason=[];$entries=[];$qty=0;foreach($indices as $i){$r=$rows[$i];uw_details($r);$qty+=(int)$r['qty'];$description[]=$r['order'].': '.$r['actual_description'].' × '.$r['qty'];$reason[]=$r['case_remarks'];$entries[]=['row'=>(int)$r['row'],'order'=>(string)$r['order'],'expected_product_id'=>(int)$r['product_id'],'expected_sku'=>$r['sku']??'','qty'=>(int)$r['qty'],'actual_description'=>$r['actual_description'],'remarks'=>$r['case_remarks']];}
  $path=$batch['stored_path']?:null;if($path){$real=realpath(__DIR__.'/'.$path);$root=realpath(__DIR__.'/uploads/return_attachments');if(!$real||!$root||!str_starts_with(str_replace('\\','/',$real),str_replace('\\','/',$root).'/')||!in_array(strtolower(pathinfo($real,PATHINFO_EXTENSION)),['pdf','png','jpg','jpeg'],true))throw new Exception('Wrong-item evidence must be a saved PDF / image return attachment.');}
  $o=or_find_reference($pl,om_shops()[$pl],$first['order']);$ref=next_ref('CASE').'-'.bin2hex(random_bytes(3));$status=$first['claims_status']==='For Investigation'?'For Investigation':'For Claims';$desc=mb_substr(implode('; ',$description),0,500);$notes=implode('; ',array_unique($reason));
  om_query('INSERT INTO return_investigations(case_ref,platform,order_no,order_record_id,tracking_no,actual_product_id,actual_description,received_qty,received_date,status,reason,evidence_path,created_by) VALUES(?,?,?,?,?,NULL,?,?,?,?,?,?,?)',[$ref,$pl,$first['order'],$o['id']??null,$tracking,$desc,$qty,$first['date'],$status,$notes,$path,current_user()['id']]);$case=(int)db()->lastInsertId();
  $details=['source_batch'=>(int)$batch['id'],'batch_ref'=>$batch['batch_ref'],'entries'=>$entries,'initial_claims'=>$first['claims_status'],'attachment'=>$path,'stock_effect'=>'Custody only. No inflow, non-sellable or platform stock credit to any expected SKU.'];om_query('INSERT INTO return_investigation_events(case_id,event_type,user_id,details_json) VALUES(?,?,?,?)',[$case,'Unified return custody',current_user()['id'],json_encode($details)]);
  foreach($indices as $i){$rows[$i]['wrong_case_id']=$case;$rows[$i]['wrong_case_ref']=$ref;}$orders=array_unique(array_column($entries,'order'));foreach($orders as $number){$original=or_find_reference($pl,om_shops()[$pl],$number);om_event($original['id']??null,null,'Wrong return item received',['platform'=>$pl,'order'=>(string)$number,'reference'=>$ref,'source_batch'=>$batch['id'],'tracking'=>$tracking,'stock_changed'=>false]);}audit('Wrong return item recorded','Return',$ref,'Unified return '.$batch['batch_ref'].'; custody only; no stock credit.');
 }return $rows;
}
function uw_save_claims($rows){
 $orders=[];foreach($rows as $r)if(uw_wrong($r))$orders[$r['platform'].'|'.$r['order']]=$r;
 foreach($orders as $r){$input=['platform'=>$r['platform'],'order'=>$r['order']];$t=rf_target($input);$s=rf_state($t);$claim=$r['claims_status']==='For Investigation'?'Not Yet Assessed':$r['claims_status'];$remarks=$r['wrong_case_ref'].'; '.$r['case_remarks'];
  if(rf_claim_settled($s['saved'])&&$claim!=='Approved')throw new Exception('This order already has a paid / resolved claim. Review its existing resolution before receiving another parcel.');
  if($claim==='Rejected'&&!in_array($s['claims'],['Claim Filed','Approved','Rejected'],true)){rf_save($input+['revision'=>$s['event_id'],'inspection'=>'Inspected','claims'=>'Claim Filed','remarks'=>$remarks,'physical_ack'=>1]);$s=rf_state(rf_target($input));}
  rf_save($input+['revision'=>$s['event_id'],'inspection'=>'Inspected','claims'=>$claim,'remarks'=>$remarks,'physical_ack'=>1]);
 }
}
function uw_evidence_root($case){$link=uw_case_links($case['id']);if($link){$b=return_batch($link['source_batch']);if(!in_array($b['status'],['Posted','Reversed'],true)||$b['stored_path']!==$case['evidence_path'])throw new Exception('Linked receipt evidence changed.');return realpath(__DIR__.'/uploads/return_attachments');}return realpath(__DIR__.'/uploads/return_investigations');}
function uw_case_label($case){$link=uw_case_links($case['id']);if(!$link)return $case['status'];$statuses=[];$resolved=true;$journal=rf_journal();foreach(array_unique(array_column($link['entries'],'order')) as $order){$s=$journal[hash('sha256',$case['platform'].'|'.$order)]??[];$statuses[]=$s['claims']??'Not Yet Assessed';$resolved=$resolved&&rf_claim_settled($s);}if($resolved)return 'Resolved / Claim Approved';$statuses=array_unique($statuses);return count($statuses)===1?($statuses[0]==='Not Yet Assessed'?'For Investigation':$statuses[0]):'Claims In Progress';}
function uw_case_panel($case){$link=uw_case_links($case['id']);if(!$link)return;echo '<div class="card"><h3>Linked Return Entry</h3><a class="btn secondary" href="?page=manual_receiving&amp;id='.(int)$link['source_batch'].'">'.e($link['batch_ref']).'</a><p>Wrong items are held in custody. Original SKUs have no stock credit.</p>';foreach(array_unique(array_column($link['entries'],'order')) as $order){$t=rf_target(['platform'=>$case['platform'],'order'=>$order]);$s=rf_state($t);echo '<p><b>'.e($order).'</b> · '.e($s['claims']).' · '.(rf_claim_settled($s['saved'])?'Resolved / Seller Paid':'Follow-up').'</p>'.rf_link($case['platform'],$order);}echo '</div>';}
