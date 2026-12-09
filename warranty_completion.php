<?php
// Targeted, admin-executed correction authorized for these four historical cases only.
function wc_completion_targets(){return [
 'WRT-20261126-142007-492-b7be23'=>['type'=>'Component Only','qty'=>2],
 'WRT-20261126-141516-927-1de6af'=>['type'=>'Component Only','qty'=>2],
 'WRT-20261126-140510-956-802ed7'=>['type'=>'Whole Part','qty'=>1],
 'WRT-20261126-135901-767-bc57b8'=>['type'=>'Component Only','qty'=>1]
];}
function wc_completion_rows($lock=false){wc_require();$out=[];foreach(wc_completion_targets() as $ref=>$expected){$r=studio_query('SELECT * FROM warranty_cases WHERE case_ref=?'.($lock?' FOR UPDATE':''),[$ref])->fetch();if(!$r)throw new Exception('Confirmed case not found: '.$ref.'. No cases changed.');if($r['claim_type']!==$expected['type']||(int)$r['requested_qty']!==$expected['qty']||(int)$r['approved_qty']!==$expected['qty'])throw new Exception('Confirmed case details differ: '.$ref.'. Review this record; no cases changed.');if(!in_array($r['status'],['Approved','Received','Replacement Released','Closed'],true))throw new Exception('Case is not eligible for this completion correction: '.$ref);$out[]=$r;}return $out;}
function wc_completion_apply(){wc_require('wc_confirmed_close');if(access_profile()!=='Admin')throw new Exception('Admin access required.');return process_transaction(function(){
 $rows=wc_completion_rows(true);$count=0;foreach($rows as $r){if($r['status']==='Closed')continue;
 studio_query("UPDATE warranty_cases SET status='Closed',closed_by=?,revision=revision+1 WHERE id=?",[current_user()['id'],$r['id']]);
 wc_event($r['id'],'Case closed - confirmed prior handover',['repair_key'=>'warranty-completion-20261209-four','previous_status'=>$r['status'],'qty'=>(int)$r['approved_qty'],'remarks'=>'Owner confirmed that replacements for all four listed cases were already given to customers. Historical completion recorded now; actual handover date was not supplied. No new receiving, replacement release or stock posting was performed. Existing receipt, release, approval and source records remain unchanged.','stock_changed'=>false]);unset($_SESSION['wc_preview'][$r['id']]);$count++;
 }return $count;
 });}
function wc_completion_notice(){
 try{$rows=wc_completion_rows();}catch(Throwable $e){
 $refs=array_keys(wc_completion_targets());$present=(int)studio_query('SELECT COUNT(*) FROM warranty_cases WHERE case_ref IN ('.implode(',',array_fill(0,count($refs),'?')).')',$refs)->fetchColumn();
 if($present||isset($_GET['completion']))echo '<section class="card"><h3>Confirmed Warranty Completion - Needs Checking</h3><p>'.e($e->getMessage()).'</p><p>No cases or stocks were changed. Ask Admin to review these exact case references.</p></section>';return;
 }
 $open=array_filter($rows,fn($r)=>$r['status']!=='Closed');if(!$open){if(isset($_GET['completion']))echo '<section class="card"><h3>All four confirmed warranty cases are Closed</h3><p>History is preserved. No new stock posting.</p></section>';return;}
 echo '<section class="card"><h3>Record Completed Warranty Replacements</h3><p>The owner confirmed that replacements for these four cases were already given to customers. This correction closes their follow-ups only; it does not receive, deduct or add stock.</p><ul>';foreach($open as $r)echo '<li>'.e($r['case_ref'].' · '.$r['customer_name']).'</li>';echo '</ul>';
 if(access_profile()==='Admin'){wc_form('wc_confirmed_close');wc_button('Close Confirmed Cases - No Stock Posting');echo '</form>';}else echo '<p><strong>Admin action required:</strong> Sign in as Admin to record the confirmed completion. Do not receive or release these items again.</p>';echo '</section>';
}
function wc_closed_notice($r){if($r['status']!=='Closed')return false;echo '<section class="card"><strong class="badge" style="background:#e6f5ed;color:#14643b">Closed</strong><p>This warranty case is complete. Evidence and history are available below; no further receiving or replacement actions are required.</p></section>';return true;}
