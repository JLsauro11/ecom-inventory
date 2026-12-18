<?php
// Reference linking is reviewed with the status; the original booking remains the stock identity.
function am_manual_references($o,$input,$snapshot,$reason){
 $before=or_info($o);$assigned=$input['assigned_order_id']??$before['assigned_order_id'];$tracking=$input['tracking_add']??'';
 if(!is_scalar($assigned)||!is_scalar($tracking))throw new Exception('Enter the assigned Order ID and tracking references as text.');
 if(mb_strlen((string)$tracking)>2000)throw new Exception('Use up to 2000 characters for tracking references.');
 $assigned=trim((string)$assigned);$tracking=implode("\n",or_tracking((string)$tracking));
 if(!or_booking($o)&&($assigned!==''||$tracking!==''))throw new Exception('These manual reference fields are for Advance Fulfillment bookings. Use Tracking Numbers for a regular order.');
 $normalized=['assigned_order_id'=>$assigned,'tracking_add'=>$tracking];$after=$before;
 if($assigned!=='')$after['assigned_order_id']=$assigned;$after['tracking_numbers']=array_values(array_unique(array_merge($before['tracking_numbers'],or_tracking($tracking))));
 $plan=null;if($after!==$before){
  om_require();
  foreach(or_tracking_owners($o['platform'],$o['shop'],or_tracking($tracking)) as $owner)if((int)$owner['id']!==(int)$o['id'])throw new Exception('Tracking is already linked to another order / booking. Verify the parcel before linking.');
  $plan=or_reference_plan($o['id'],$normalized+['reason'=>$reason,'preview_at'=>$snapshot]);$after=$plan['after'];
 }
 return ['input'=>$normalized,'before'=>$before,'after'=>$after,'plan'=>$plan];
}
function am_manual_draft($o){
 $p=$_SESSION['oi_manual']['plan']??null;if(!$p||!isset($p['snapshot'])||(int)($p['order_id']??0)!==(int)$o['id']||(int)($p['user_id']??0)!==(int)current_user()['id']||(int)($p['order_revision']??-1)!==(int)$o['revision']||strtotime($p['snapshot'])<time()-900)return [];
 return $p['input'];
}
function am_manual_fields($o,$draft=[]){
 if(!or_booking($o))return;$r=or_info($o);
 echo '<fieldset class="am-references"><legend>Advance Fulfillment References</legend><div class="am-reference-grid"><div><span class="muted small">Booking SN · Retained</span><strong>'.e($o['order_no']).'</strong></div>';
 if(om_allowed())echo '<label>Assigned Order ID · If available<input type="text" name="assigned_order_id" maxlength="100" autocomplete="off" value="'.e($draft['assigned_order_id']??$r['assigned_order_id']).'" placeholder="Actual platform Order ID"></label><label class="am-tracking">Add Tracking Number(s)<textarea name="tracking_add" rows="2" maxlength="2000" placeholder="One per line; blank keeps existing tracking">'.e($draft['tracking_add']??'').'</textarea></label>';
 elseif($r['assigned_order_id']!=='')echo '<div><span class="muted small">Assigned Order ID</span><strong>'.e($r['assigned_order_id']).'</strong></div>';
 echo '</div><p class="small muted">'.($r['tracking_numbers']?'Tracking on record: '.e(implode(' / ',$r['tracking_numbers'])).'. ':'').'Booking, assigned Order ID, status and stock history stay on this same record. Reference changes are included in the review.</p></fieldset>';
}
function am_manual_preview($p){
 $r=$p['references']??null;if(!$r||($r['before']['reference_type']??'')!=='Booking')return;
 echo '<h3>Advance Fulfillment References</h3>';om_table(['Reference','Before','On confirmation'],[['Booking SN',$r['before']['booking_sn'],$r['after']['booking_sn']],['Assigned Order ID',$r['before']['assigned_order_id']?:'Not linked',$r['after']['assigned_order_id']?:'Not linked'],['Tracking Numbers',implode(' / ',$r['before']['tracking_numbers'])?:'Not recorded',implode(' / ',$r['after']['tracking_numbers'])?:'Not recorded']]);
 echo '<p class="small muted">No second order will be created. Reference linking itself does not add, reserve or deduct stock.</p>';
}
