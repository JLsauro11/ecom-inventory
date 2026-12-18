<?php
// Trusted, role-aware routes only. Opening a link never stages or posts inventory.
function rn_url($params){return 'index.php?'.http_build_query($params);}
function rn_order_url($o){return rn_url(['page'=>'order_monitor','platform'=>$o['platform'],'order_id'=>(int)$o['id']]);}
function rn_receive_url($o){return rn_url(['page'=>'inflow','entry'=>'manual','manual_view'=>'receive','platform'=>$o['platform'],'ur_order_id'=>(int)$o['id']]);}
function rn_receipt_url($id){return rn_url(['page'=>'order_return','id'=>(int)$id]);}
function rn_closed($o){return $o&&$o['monitoring']==='Resolved'&&(rf_order_claim_settled($o)||rf_order_return_completed($o)||$o['aftersales_resolution']==='Refund Only');}
function rn_link($url,$label,$primary=false){return '<a class="btn '.($primary?'secondary':'ghost').' sm" href="'.e($url).'">'.e($label).'</a>';}
function rn_receive_link($o){if(!can_action('return_confirm')||!access_page_allowed('inflow')||$o['posting']!=='Posted'||rn_closed($o)||oa_received_complete($o))return '';return rn_link(rn_receive_url($o),'Receive Return',true);}
function rn_case_link($pl,$no){
 if(!access_page_allowed('return_followup'))return '';$saved=rf_journal()[hash('sha256',$pl.'|'.$no)]??[];
 $closed=rf_claim_settled($saved)||!empty($saved['return_closed'])||($saved['case_status']??'')==='Resolved';
 return rn_link(rn_url(['page'=>'return_followup','platform'=>$pl,'order'=>(string)$no]),$closed?'Return History':'Return Case');
}
function rn_order_links($o){
 $html=rn_receive_link($o);$saved=rf_journal()[hash('sha256',$o['platform'].'|'.$o['order_no'])]??[];if($saved||oa_deferred(oa_reported($o)['status'])||$o['aftersales_resolution']!=='')$html.=rn_case_link($o['platform'],$o['order_no']);return $html;
}
function rn_case_back($t){if($t['o']&&access_page_allowed('order_monitor'))return rn_link(rn_order_url($t['o']),'Back to Order');if(access_page_allowed('inflow'))return rn_link(rn_url(['page'=>'inflow','entry'=>'manual','manual_view'=>'followup','platform'=>$t['platform']]),'Back to Follow-ups');return '';}
function rn_batch_links($b,$groups){
 echo '<nav class="om-actions" aria-label="Return process links">';if(access_page_allowed('inflow'))echo rn_link(rn_url(['page'=>'inflow','entry'=>'manual','manual_view'=>$b['status']==='Posted'?'history':'receive','platform'=>reset($groups)[0]['platform']??'Shopee']),$b['status']==='Posted'?'Return Batch History':'Return Entry');
 $many=count($groups)>1;if($many)echo '<details><summary>Linked Orders · '.count($groups).'</summary>';
 foreach($groups as $no=>$items){$pl=$items[0]['platform'];$o=om_find($pl,om_shops()[$pl],(string)$no);echo '<div class="om-actions"><span>'.e((string)$no).'</span>';if($o&&access_page_allowed('order_monitor'))echo rn_link(rn_order_url($o),'Original Order');if($b['status']==='Posted')echo rn_case_link($pl,(string)$no);echo '</div>';}
 if($many)echo '</details>';
 echo '</nav>';
}
function rn_form_edit_id($draft){return (int)($_GET['ur_edit']??(!empty($_GET['ur_order_id'])?0:($draft['editing_id']??0)));}
function rn_normalize_receive_route(){if(empty($_GET['ur_order_id'])&&isset($_GET['pending_order'])&&is_scalar($_GET['pending_order'])&&ctype_digit((string)$_GET['pending_order'])&&(int)$_GET['pending_order']>0){$_GET['ur_order_id']=(int)$_GET['pending_order'];$_GET['manual_view']='receive';}}
function rn_form_closed_notice($o){if(!rn_closed($o))return false;echo '<section class="card"><h3>Return Closed</h3><p>This return is complete. View its existing history and receipts.</p><div class="om-actions">';if(access_page_allowed('order_monitor'))echo rn_link(rn_order_url($o),'Original Order');echo rn_case_link($o['platform'],$o['order_no']).'</div></section>';return true;}
