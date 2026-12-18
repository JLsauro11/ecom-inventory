<?php
require_once __DIR__.'/outflow_history_filters.php';
// Read-only Outflow search. Reuses canonical monitoring and original upload records.
function ofs_query($input){$value=$input['outflow_q']??'';if(!is_scalar($value))throw new Exception('Enter one search value.');$q=trim((string)$value);if(mb_strlen($q)>150)throw new Exception('Use up to 150 characters for search.');return $q;}
function ofs_tab_url($platform){$q=$_GET['outflow_q']??'';$params=['page'=>'outflow','platform'=>$platform];if(is_scalar($q)&&trim((string)$q)!=='')$params['outflow_q']=mb_substr(trim((string)$q),0,150);$entry=$_GET['entry']??'';if(in_array($entry,['register','status','history'],true))$params['entry']=$entry;if($platform!=='Manual'){$filters=ofh_url_filters($_GET);if($platform!==($_GET['platform']??$platform))unset($filters['oh_shop']);$params+=$filters;}return '?'.http_build_query($params);}
function ofs_like($value){return '%'.str_replace(['=','%','_'],['==','=%','=_'],$value).'%';}
function ofs_orders($platform,$q){
 if($platform!=='Manual')return gm_records(['platform'=>$platform,'q'=>$q]);
 $files=[];foreach(om_query("SELECT id FROM import_batches WHERE import_type='Manual Outflow' AND filename LIKE ? ESCAPE '='",[ofs_like($q)]) as $b)$files[(int)$b['id']]=true;
 $rows=array_values(array_filter(gm_manual_records(),fn($r)=>($r['kind']==='batch'&&isset($files[$r['id']]))||str_contains(mb_strtolower($r['ref'].' '.gm_items_text($r['items']).' '.$r['recipient'].' '.$r['purpose']),mb_strtolower($q))));usort($rows,fn($a,$b)=>[$b['date'],$b['time'],$b['id']]<=>[$a['date'],$a['time'],$a['id']]);return $rows;
}
function ofs_related_uploads($orders){$ids=[];$uploads=[];foreach($orders as $r)foreach(omc_members($r) as $o){$ids[(int)$o['id']]=true;if(!empty($o['registration_id']))$uploads[(int)$o['registration_id']]=true;}
 foreach(array_chunk(array_keys($ids),400) as $chunk){$marks=implode(',',array_fill(0,count($chunk),'?'));foreach(om_query('SELECT DISTINCT upload_id FROM om_events WHERE order_id IN ('.$marks.') AND upload_id IS NOT NULL',$chunk) as $r)$uploads[(int)$r['upload_id']]=true;}return array_keys($uploads);
}
function ofs_uploads($platform,$q,$orders,$offset=0,$filters=[]){$filters['outflow_q']=$q;return ofh_uploads($platform,$filters,$orders,$offset);}
function ofs_search_page($platform){
 try{$q=ofs_query($_GET);}catch(Throwable $e){echo '<div class="alert danger">'.e($e->getMessage()).'</div>';$q='';}
 $entry=in_array($_GET['entry']??'',['register','status','history'],true)?$_GET['entry']:'register';$base=['page'=>'outflow','platform'=>$platform,'entry'=>$entry];
 $filterHidden='';if($platform!=='Manual')foreach(ofh_url_filters($_GET) as $key=>$value)$filterHidden.='<input type="hidden" name="'.e($key).'" value="'.e($value).'">';
 echo '<link rel="stylesheet" href="assets/outflow_search.css?v=5.9.102"><div class="card ofs-search"><form method="get" role="search" aria-label="Search Outflow"><input type="hidden" name="page" value="outflow"><input type="hidden" name="platform" value="'.e($platform).'"><input type="hidden" name="entry" value="'.e($entry).'">'.$filterHidden.'<label for="outflow-search">Search '.e($platform==='Manual'?'Manual Outflow':$platform.' Outflow').'</label><div class="ofs-search-row"><input type="search" id="outflow-search" name="outflow_q" maxlength="150" value="'.e($q).'" placeholder="Order ID, tracking, Package ID, product / SKU, upload or filename"><button class="btn primary" type="submit">Search</button><a class="btn ghost" href="?'.e(http_build_query($base)).'">Clear</a></div></form></div>';
 if($q===''||!om_ready()||!empty($_GET['upload_id']))return false;
 unset($GLOBALS['rs8_history_page'],$GLOBALS['rs8_history_footer']); // These results have their own independent pagination.
 oi_assets();echo '<link rel="stylesheet" href="assets/grouped_monitoring.css?v=5.9.78"><link rel="stylesheet" href="assets/order_aging.css?v=5.9.11"><link rel="stylesheet" href="assets/order_monitor_cards.css?v=5.9.78"><script src="assets/order_monitor_cards.js?v=5.9.78" defer></script>';
 $orders=ofs_orders($platform,$q);$params=$base+['outflow_q'=>$q]+ofh_url_filters($_GET);$size=10;$offset=min(max(0,(int)($_GET['search_order_offset']??0)),max(0,(int)floor(max(0,count($orders)-1)/$size)*$size));
 echo '<div class="card ofs-results"><div class="card-head"><div><h3>'.($platform==='Manual'?'Manual Outflow Records':'Orders / Shipments').'</h3><p>'.number_format(count($orders)).' matching '.($platform==='Manual'?'records':'orders / shipments').' · '.e($q).'</p></div><a class="btn secondary" href="?'.e(http_build_query(['page'=>'order_monitor','platform'=>$platform,'q'=>$q])).'">Open Monitoring</a></div>';
 if($platform==='Manual'){$rows=[];$links=[];foreach(array_slice($orders,$offset,$size) as $r){$rows[]=[$r['date'],$r['ref'],$r['purpose'],$r['recipient'],gm_items_text($r['items']),$r['qty'],$r['posting']];$links[]='<a class="btn ghost sm" href="?'.e(http_build_query(['page'=>'order_monitor','platform'=>'Manual','manual_id'=>$r['id'],'manual_kind'=>$r['kind']])).'">View</a>';}om_table(['Date','Reference','Purpose','Recipient','Products / SKU','Quantity','Status'],$rows,$links);}
 else{echo '<div class="omc-list" aria-label="Order search results">';foreach(array_slice($orders,$offset,$size) as $r)omc_card($r);if(!$orders)echo '<p class="muted">No matching registered orders. Check the upload results below.</p>';echo '</div>';}
 echo rs8_pagination(count($orders),$offset,$size,$params+['search_upload_offset'=>max(0,(int)($_GET['search_upload_offset']??0))],'search_order_offset').'</div>';
 if($platform!=='Manual')ofh_search_results($platform,$q,$orders,$params,$offset);
 return true;
}
