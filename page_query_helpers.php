<?php
// One reconciliation-pass snapshot. Transaction handlers still lock and reread each changed order.
function pq_sync_candidates($journal){
 $groups=[];foreach($journal as $key=>$d)if(rf_claim_settled($d)||rf_return_accepted_record($d))$groups[$d['platform']][$key]=$d;
 $out=[];foreach($groups as $platform=>$saved){$numbers=array_values(array_unique(array_column($saved,'order')));foreach(array_chunk($numbers,400) as $batch){$marks=implode(',',array_fill(0,count($batch),'?'));foreach(om_query('SELECT * FROM om_orders WHERE platform=? AND shop=? AND order_no IN ('.$marks.')',array_merge([$platform,om_shops()[$platform]??''],$batch)) as $o)$out[hash('sha256',$o['platform'].'|'.$o['order_no'])]=$o;}
 // Preserve assigned Order ID / booking alias lookup for legacy journal entries.
 foreach($saved as $key=>$d)if(!isset($out[$key])){$o=om_find($platform,om_shops()[$platform]??'',$d['order']);if($o)$out[$key]=$o;}
 }return $out;
}

// Presentation-only item hydration is limited to the orders that survived platform/date filters.
function pq_order_items($orderIds){
 $ids=array_values(array_unique(array_filter(array_map('intval',$orderIds),fn($id)=>$id>0)));$result=[];
 foreach(array_chunk($ids,400) as $batch){$marks=implode(',',array_fill(0,count($batch),'?'));
 foreach(om_query('SELECT order_id,source_json,components_json FROM om_lines WHERE order_id IN ('.$marks.') ORDER BY id',$batch) as $l){$s=json_decode($l['source_json'],true)?:[];foreach(json_decode($l['components_json'],true)?:[] as $c){$id=(int)($c['product_id']??0);if($id)$result[$l['order_id']][$id]=($result[$l['order_id']][$id]??0)+(int)($s['qty']??1)*(int)($c['per_bundle']??1);}}
 foreach(om_query('SELECT l.order_id,o.product_id,SUM(o.qty) qty FROM om_postings l JOIN outflows o ON o.id=l.outflow_id WHERE o.qty>0 AND l.order_id IN ('.$marks.') GROUP BY l.order_id,o.product_id',$batch) as $r)if(!isset($result[$r['order_id']][$r['product_id']]))$result[$r['order_id']][$r['product_id']]=(int)$r['qty'];
 }return $result;
}
function pq_order_reservations($orderIds){$ids=array_values(array_unique(array_filter(array_map('intval',$orderIds),fn($id)=>$id>0)));$out=[];foreach(array_chunk($ids,400) as $batch){$marks=implode(',',array_fill(0,count($batch),'?'));foreach(om_query('SELECT order_id,SUM(qty) qty FROM om_reservations WHERE order_id IN ('.$marks.') GROUP BY order_id',$batch) as $r)$out[$r['order_id']]=(int)$r['qty'];}return $out;}
