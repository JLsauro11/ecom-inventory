<?php
// Repair only reference metadata for an exact lookup. Never register orders or post stock.
function pk_scan_reference($value){$q=trim(preg_replace('/[\x{FEFF}\x{200B}]/u','',(string)$value));if(mb_strlen($q)>2048)throw new Exception('Scanned code is too long. Enter the printed Tracking No. or Order ID.');
 if(preg_match('/^https?:\/\//i',$q)){$parts=parse_url($q);parse_str($parts['query']??'',$params);$refs=[];foreach(['order_id','order_no','tracking_number','tracking_no','tracking_id','package_id'] as $key)if(isset($params[$key])&&is_string($params[$key])&&trim($params[$key])!=='')$refs[]=trim($params[$key]);$refs=array_unique($refs);if(count($refs)!==1)throw new Exception('This QR contains a link without one exact order reference. Scan the tracking barcode or enter the printed number.');$q=reset($refs);}
 $q=preg_replace('/^\](?:C0|C1|d2|Q3)/','',$q);$q=mb_strtoupper(trim($q));if($q===''||mb_strlen($q)>150||preg_match('/[\x00-\x1F\x7F]/u',$q))throw new Exception('Enter one exact Order ID, Tracking No. or Package ID.');return $q;
}
function pk_saved_ref_candidates($q){
 $pattern=str_replace(['\\','%','_'],['\\\\','\\%','\\_'],$q);
 $ids=om_query('SELECT id FROM om_orders WHERE order_no=? LIMIT 101',[$q])->fetchAll(PDO::FETCH_COLUMN);if($ids)return $ids;
 // Miss-only fallback: the old data is JSON, not a second source of order/stock transactions.
 $ids=om_query("SELECT DISTINCT order_id FROM om_lines WHERE JSON_VALID(source_json) AND (UPPER(JSON_UNQUOTE(JSON_EXTRACT(source_json,'$.tracking')))=? OR JSON_CONTAINS(UPPER(JSON_EXTRACT(source_json,'$.tracking_numbers')),JSON_QUOTE(?)) OR UPPER(JSON_UNQUOTE(JSON_EXTRACT(source_json,'$.package')))=?) LIMIT 101",[$q,$q,$q])->fetchAll(PDO::FETCH_COLUMN);
 $ids=array_merge($ids,om_query("SELECT DISTINCT order_id FROM om_events WHERE event_type IN ('Order references updated','Dispatch / post','Status only','Unchanged') AND JSON_VALID(details_json) AND (UPPER(JSON_UNQUOTE(JSON_EXTRACT(details_json,'$.after_refs.assigned_order_id')))=? OR JSON_CONTAINS(UPPER(JSON_EXTRACT(details_json,'$.after_refs.tracking_numbers')),JSON_QUOTE(?)) OR JSON_CONTAINS(UPPER(JSON_EXTRACT(details_json,'$.after_refs.package_ids')),JSON_QUOTE(?)) OR JSON_SEARCH(UPPER(JSON_EXTRACT(details_json,'$.source_lines[*].tracking')),'one',?) IS NOT NULL OR JSON_SEARCH(UPPER(JSON_EXTRACT(details_json,'$.source_lines[*].tracking_numbers')),'one',?) IS NOT NULL OR JSON_SEARCH(UPPER(JSON_EXTRACT(details_json,'$.source_lines[*].package')),'one',?) IS NOT NULL) LIMIT 101",[$q,$q,$q,$pattern,$pattern,$pattern])->fetchAll(PDO::FETCH_COLUMN));return array_values(array_unique($ids));
}
function pk_rebuild_candidates($ids){$ids=array_values(array_unique(array_filter(array_map('intval',$ids))));if(count($ids)>100)throw new Exception('Reference matches too many orders. Enter an original Order ID.');foreach($ids as $id)process_transaction(function()use($id){om_order($id,true);pk_index_order($id);});return $ids;}
function pk_complete_packages($rows){$packages=[];foreach($rows as $row)if($row['package']!=='')$packages[hash('sha256',$row['shop'].'|'.$row['package'])]=[$row['shop'],$row['package']];foreach($packages as [$shop,$pkg]){
 $ids=om_query("SELECT DISTINCT l.order_id FROM om_lines l JOIN om_orders o ON o.id=l.order_id WHERE o.platform='TikTok' AND o.shop=? AND JSON_VALID(l.source_json) AND JSON_UNQUOTE(JSON_EXTRACT(l.source_json,'$.package'))=? LIMIT 101",[$shop,$pkg])->fetchAll(PDO::FETCH_COLUMN);
 $ids=array_merge($ids,om_query("SELECT DISTINCT e.order_id FROM om_events e JOIN om_orders o ON o.id=e.order_id WHERE o.platform='TikTok' AND o.shop=? AND e.event_type='Order references updated' AND JSON_VALID(e.details_json) AND JSON_CONTAINS(JSON_EXTRACT(e.details_json,'$.after_refs.package_ids'),JSON_QUOTE(?)) LIMIT 101",[$shop,$pkg])->fetchAll(PDO::FETCH_COLUMN));pk_rebuild_candidates($ids);
 }}
function pk_lookup($query,$repair=false){pk_require();pk_need();$q=pk_scan_reference($query);$rows=pk_index_lookup($q);$repaired=false;
 if(!$rows&&$repair){$ids=pk_saved_ref_candidates($q);if($ids){pk_rebuild_candidates($ids);$rows=pk_index_lookup($q);$repaired=true;}}
 if($rows&&$repair&&array_filter($rows,fn($r)=>$r['package']!=='')){$missing=$repaired||(bool)om_query('SELECT o.id FROM om_orders o LEFT JOIN pk_orders p ON p.order_id=o.id AND p.order_no=o.order_no AND p.platform=o.platform AND p.shop=o.shop WHERE p.order_id IS NULL LIMIT 1')->fetchColumn();if($missing){pk_complete_packages($rows);$rows=pk_index_lookup($q);}}
 foreach($rows as &$row)$row['searched_reference']=$q;unset($row);return $rows;
}
