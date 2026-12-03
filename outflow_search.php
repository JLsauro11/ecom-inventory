<?php
// Read-only Outflow search. Reuses canonical monitoring and original upload records.
function ofs_query($input){$value=$input['outflow_q']??'';if(!is_scalar($value))throw new Exception('Enter one search value.');$q=trim((string)$value);if(mb_strlen($q)>150)throw new Exception('Use up to 150 characters for search.');return $q;}
function ofs_tab_url($platform){$q=$_GET['outflow_q']??'';$params=['page'=>'outflow','platform'=>$platform];if(is_scalar($q)&&trim((string)$q)!=='')$params['outflow_q']=mb_substr(trim((string)$q),0,150);$entry=$_GET['entry']??'';if(in_array($entry,['register','status','history'],true))$params['entry']=$entry;return '?'.http_build_query($params);}
function ofs_like($value){return '%'.str_replace(['=','%','_'],['==','=%','=_'],$value).'%';}
function ofs_orders($platform,$q){
 if($platform!=='Manual')return gm_records(['platform'=>$platform,'q'=>$q]);
 $files=[];foreach(om_query("SELECT id FROM import_batches WHERE import_type='Manual Outflow' AND filename LIKE ? ESCAPE '='",[ofs_like($q)]) as $b)$files[(int)$b['id']]=true;
 $rows=array_values(array_filter(gm_manual_records(),fn($r)=>($r['kind']==='batch'&&isset($files[$r['id']]))||str_contains(mb_strtolower($r['ref'].' '.gm_items_text($r['items']).' '.$r['recipient'].' '.$r['purpose']),mb_strtolower($q))));usort($rows,fn($a,$b)=>[$b['date'],$b['time'],$b['id']]<=>[$a['date'],$a['time'],$a['id']]);return $rows;
}
function ofs_related_uploads($orders){$ids=[];$uploads=[];foreach($orders as $r)foreach(omc_members($r) as $o){$ids[(int)$o['id']]=true;if(!empty($o['registration_id']))$uploads[(int)$o['registration_id']]=true;}
 foreach(array_chunk(array_keys($ids),400) as $chunk){$marks=implode(',',array_fill(0,count($chunk),'?'));foreach(om_query('SELECT DISTINCT upload_id FROM om_events WHERE order_id IN ('.$marks.') AND upload_id IS NOT NULL',$chunk) as $r)$uploads[(int)$r['upload_id']]=true;}return array_keys($uploads);
}
function ofs_uploads($platform,$q,$orders,$offset=0){
 $where=['b.filename LIKE ? ESCAPE \'=\'','b.rows_json LIKE ? ESCAPE \'=\''];$args=[$platform,ofs_like($q),ofs_like($q)];
 if(preg_match('/^(?:upload\s*#?|batch\s*#?|#)?\s*(\d+)$/i',$q,$m)){$where[]='b.id=?';$args[]=$m[1];}
 $productIds=[];foreach(om_query("SELECT id FROM products WHERE name LIKE ? ESCAPE '=' OR master_sku LIKE ? ESCAPE '='",[ofs_like($q),ofs_like($q)]) as $p)$productIds[]=(int)$p['id'];
 foreach(array_chunk($productIds,400) as $chunk){$where[]='b.rows_json REGEXP ?';$args[]='"product_id"[[:space:]]*:[[:space:]]*('.implode('|',$chunk).')[[:space:]]*[,}]';}
 foreach(array_chunk(ofs_related_uploads($orders),400) as $chunk){$where[]='b.id IN ('.implode(',',array_fill(0,count($chunk),'?')).')';$args=array_merge($args,$chunk);}
 $sql=' FROM om_uploads b LEFT JOIN users u ON u.id=b.created_by WHERE b.platform=? AND ('.implode(' OR ',$where).')';$total=(int)om_query('SELECT COUNT(*)'.$sql,$args)->fetchColumn();$offset=min(max(0,(int)$offset),max(0,(int)floor(max(0,$total-1)/10)*10));$rows=om_query('SELECT b.id,b.created_at,b.shop,b.kind,b.filename,b.status,u.name uploader'.$sql.' ORDER BY b.id DESC LIMIT 10 OFFSET '.$offset,$args)->fetchAll();return compact('rows','total','offset');
}
function ofs_search_page($platform){
 try{$q=ofs_query($_GET);}catch(Throwable $e){echo '<div class="alert danger">'.e($e->getMessage()).'</div>';$q='';}
 $entry=in_array($_GET['entry']??'',['register','status','history'],true)?$_GET['entry']:'register';$base=['page'=>'outflow','platform'=>$platform,'entry'=>$entry];
 echo '<link rel="stylesheet" href="assets/outflow_search.css?v=5.9.81"><div class="card ofs-search"><form method="get" role="search" aria-label="Search Outflow"><input type="hidden" name="page" value="outflow"><input type="hidden" name="platform" value="'.e($platform).'"><input type="hidden" name="entry" value="'.e($entry).'"><label for="outflow-search">Search '.e($platform==='Manual'?'Manual Outflow':$platform.' Outflow').'</label><div class="ofs-search-row"><input type="search" id="outflow-search" name="outflow_q" maxlength="150" value="'.e($q).'" placeholder="Order ID, tracking, Package ID, product / SKU, upload or filename"><button class="btn primary" type="submit">Search</button><a class="btn ghost" href="?'.e(http_build_query($base)).'">Clear</a></div></form></div>';
 if($q===''||!om_ready())return false;
 unset($GLOBALS['rs8_history_page'],$GLOBALS['rs8_history_footer']); // These results have their own independent pagination.
 oi_assets();echo '<link rel="stylesheet" href="assets/grouped_monitoring.css?v=5.9.78"><link rel="stylesheet" href="assets/order_aging.css?v=5.9.11"><link rel="stylesheet" href="assets/order_monitor_cards.css?v=5.9.78"><script src="assets/order_monitor_cards.js?v=5.9.78" defer></script>';
 $orders=ofs_orders($platform,$q);$params=$base+['outflow_q'=>$q];$size=10;$offset=min(max(0,(int)($_GET['search_order_offset']??0)),max(0,(int)floor(max(0,count($orders)-1)/$size)*$size));
 echo '<div class="card ofs-results"><div class="card-head"><div><h3>'.($platform==='Manual'?'Manual Outflow Records':'Orders / Shipments').'</h3><p>'.number_format(count($orders)).' matching '.($platform==='Manual'?'records':'orders / shipments').' · '.e($q).'</p></div><a class="btn secondary" href="?'.e(http_build_query(['page'=>'order_monitor','platform'=>$platform,'q'=>$q])).'">Open Monitoring</a></div>';
 if($platform==='Manual'){$rows=[];$links=[];foreach(array_slice($orders,$offset,$size) as $r){$rows[]=[$r['date'],$r['ref'],$r['purpose'],$r['recipient'],gm_items_text($r['items']),$r['qty'],$r['posting']];$links[]='<a class="btn ghost sm" href="?'.e(http_build_query(['page'=>'order_monitor','platform'=>'Manual','manual_id'=>$r['id'],'manual_kind'=>$r['kind']])).'">View</a>';}om_table(['Date','Reference','Purpose','Recipient','Products / SKU','Quantity','Status'],$rows,$links);}
 else{echo '<div class="omc-list" aria-label="Order search results">';foreach(array_slice($orders,$offset,$size) as $r)omc_card($r);if(!$orders)echo '<p class="muted">No matching registered orders. Check the upload results below.</p>';echo '</div>';}
 echo rs8_pagination(count($orders),$offset,$size,$params+['search_upload_offset'=>max(0,(int)($_GET['search_upload_offset']??0))],'search_order_offset').'</div>';
 if($platform!=='Manual'){$uploads=ofs_uploads($platform,$q,$orders,$_GET['search_upload_offset']??0);echo '<div class="card ofs-results"><h3>Upload History</h3><p>'.number_format($uploads['total']).' matching uploads · '.e($platform).'</p>';$rows=[];$links=[];foreach($uploads['rows'] as $b){$rows[]=[$b['id'],$b['created_at'],$b['shop'],$b['kind'],$b['filename'],$b['status'],$b['uploader']];$links[]='<a class="btn ghost sm" href="?'.e(http_build_query(['page'=>'outflow','platform'=>$platform,'upload_id'=>$b['id']])).'">View / Review</a>';}om_table(['Upload','Date','Shop','Type','File','Status','Uploader'],$rows,$links);echo rs8_pagination($uploads['total'],$uploads['offset'],10,$params+['search_order_offset'=>$offset],'search_upload_offset').'<p class="small muted">Matching source uploads and uploads linked to the matching orders are included. Searching does not validate, reserve or post stock.</p></div>';}
 return true;
}
