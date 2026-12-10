<?php
/** Explicit return scope, independent of the quantities distributed by condition. */
function rq_expected($group,$source){
 $mode=$group['quantity_mode']??'';if(!in_array($mode,['full','partial'],true))throw new Exception('Choose Full Return or Partial Return, then verify the expected quantities.');
 if($mode==='full'&&$source['source_mode']!=='original')throw new Exception('An unrecorded original order requires Partial Return with verified expected quantities.');
 $expected=[];$reason=trim((string)($group['quantity_reason']??''));if(mb_strlen($reason)>1000)throw new Exception('Quantity verification remarks are too long.');
 if($mode==='full'){foreach($source['items'] as $pid=>$item)if((int)$item['remaining']>0)$expected[(int)$pid]=(int)$item['remaining'];}
 else{
  if(mb_strlen($reason)<3)throw new Exception('Enter the reason / verification for this partial return.');$raw=$group['expected_quantities']??[];if(!is_array($raw)||!$raw||count($raw)>200)throw new Exception('Enter expected return quantities for the selected items.');
  foreach($raw as $pid=>$n){if(trim((string)$n)==='')continue;$pid=whole_number($pid,'Expected Product / SKU',1);$n=whole_number($n,'Expected Return Qty',1);if($n>100000000)throw new Exception('Expected Return Qty is too large.');if($source['source_mode']==='original'&&(!isset($source['items'][$pid])||$n>(int)$source['items'][$pid]['remaining']))throw new Exception('Expected return exceeds the remaining dispatched quantity for the selected item.');$expected[$pid]=$n;}
 }
 if(!$expected)throw new Exception('No remaining / selected expected return quantities. Check existing posted receipts.');ksort($expected,SORT_NUMERIC);return ['quantity_policy'=>1,'quantity_mode'=>$mode,'expected_quantities'=>$expected,'quantity_reason'=>$reason];
}
function rq_check($rows,$sources){
 $errors=[];$groups=[];foreach($rows as $r)$groups[$r['order']][]=$r;
 foreach($groups as $order=>$items){try{
  $first=$items[0];if((int)($first['quantity_policy']??0)!==1)throw new Exception('Reopen this unposted batch in the return form and choose Full Return or Partial Return.');
  $source=$sources[$order]??null;if(!$source)continue;$saved=['quantity_mode'=>$first['quantity_mode']??'','expected_quantities'=>$first['expected_quantities']??[],'quantity_reason'=>$first['quantity_reason']??''];$meta=rq_expected($saved,$source);
  if($meta['expected_quantities']!=($first['expected_quantities']??[]))throw new Exception('Expected quantities changed. Check the original order and reopen the form.');$tot=[];
  foreach($items as $r){foreach(['quantity_policy','quantity_mode','expected_quantities','quantity_reason'] as $key)if(($r[$key]??null)!==($first[$key]??null))throw new Exception('All condition lines must use the same verified return scope.');$pid=(int)$r['product_id'];$tot[$pid]=($tot[$pid]??0)+(int)$r['qty'];}
  foreach(array_unique(array_merge(array_keys($tot),array_keys($meta['expected_quantities']))) as $pid){$want=$meta['expected_quantities'][$pid]??0;$have=$tot[$pid]??0;if($want!==$have)throw new Exception('Product '.$pid.': expected '.$want.' pcs, entered '.$have.' pcs across all conditions; difference '.sprintf('%+d',$have-$want).'. Correct the quantities or verify a Partial Return.');}
 }catch(Throwable $e){$errors[]='Order '.$order.': '.$e->getMessage();}}
 return array_values(array_unique($errors));
}
function rq_mode_label($row){return ($row['quantity_mode']??'')==='full'?'Full Return':(($row['quantity_mode']??'')==='partial'?'Partial Return':'Legacy receipt');}
function rq_scope_summary($rows){
 $groups=[];foreach($rows as $r){$key=$r['order'].'|'.$r['product_id'];$groups[$key]??=['row'=>$r,'good'=>0,'damage'=>0,'repack'=>0,'wrong'=>0,'sent'=>0,'total'=>0];$g=&$groups[$key];$g['total']+=(int)$r['qty'];$bucket=wis_row($r)?'sent':(uw_wrong($r)?'wrong':($r['condition']==='Good Item'?'good':($r['condition']==='Damaged / Leak'?'damage':'repack')));$g[$bucket]+=(int)$r['qty'];unset($g);}
 if(!array_filter($rows,fn($r)=>isset($r['quantity_policy'])))return;if(array_filter($rows,'wis_row')){echo '<h3>Return Quantity Check</h3><div class="table-wrap"><table class="table"><thead><tr><th>Order / Expected SKU</th><th>Scope</th><th>Expected</th><th>Entered</th><th>Difference</th></tr></thead><tbody>';foreach($groups as $g){$r=$g['row'];$want=$r['expected_quantities'][$r['product_id']]??0;echo '<tr><td>'.e($r['order']).'<br>'.e($r['sku']??$r['item']).'</td><td>'.e(rq_mode_label($r)).'</td><td>'.(int)$want.'</td><td>'.$g['total'].'</td><td>'.sprintf('%+d',$g['total']-$want).'</td></tr>';}echo '</tbody></table></div>';return;}echo '<h3>Return Quantity Check</h3><div class="table-wrap"><table class="table"><thead><tr><th>Order / Product</th><th>Scope</th><th>Expected</th><th>Good</th><th>Damaged</th><th>Repackaging</th><th>Wrong / Custody</th><th>Wrong Item Sent</th><th>Total</th><th>Difference</th></tr></thead><tbody>';
 foreach($groups as $g){$r=$g['row'];$want=$r['expected_quantities'][$r['product_id']]??null;echo '<tr><td>'.e($r['order']).'<br>'.e($r['sku']??$r['item']).'</td><td>'.e(rq_mode_label($r)).'</td><td>'.e($want??'Not verified').'</td><td>'.$g['good'].'</td><td>'.$g['damage'].'</td><td>'.$g['repack'].'</td><td>'.$g['wrong'].'</td><td>'.$g['sent'].'</td><td>'.$g['total'].'</td><td>'.($want===null?'Review':sprintf('%+d',$g['total']-$want)).'</td></tr>';}
 echo '</tbody></table></div>';
}
