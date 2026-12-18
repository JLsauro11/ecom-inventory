<?php
// Upload-history filters are read-only; they never validate, reserve, confirm or post an upload.
function ofh_keys(){return ['oh_status','oh_kind','oh_from','oh_to','oh_user','oh_shop','oh_id','oh_file','oh_order_status','oh_sort','oh_size'];}
function ofh_order_statuses(){return ['To Ship','Unpaid','Shipped','Delivered','Completed','Cancelled','Failed Delivery','Return / Refund','Needs Checking'];}
function ofh_filters($input){
 $f=['outflow_q'=>ofs_query($input)];
 foreach(ofh_keys() as $key){$v=$input[$key]??'';if(!is_scalar($v))throw new Exception('Choose one value for each upload filter.');$f[$key]=trim((string)$v);if(mb_strlen($f[$key])>200)throw new Exception('Upload filter values must be 200 characters or less.');}
 foreach(['oh_from','oh_to'] as $key)if($f[$key]!==''){$d=DateTimeImmutable::createFromFormat('!Y-m-d',$f[$key]);if(!$d||$d->format('Y-m-d')!==$f[$key])throw new Exception('Choose a valid uploaded date.');}
 if($f['oh_from']!==''&&$f['oh_to']!==''&&$f['oh_from']>$f['oh_to'])throw new Exception('Uploaded From must not be later than Uploaded Through.');
 foreach(['oh_user','oh_id'] as $key)if($f[$key]!==''&&(!ctype_digit($f[$key])||(int)$f[$key]<1||(float)$f[$key]>2147483647))throw new Exception('Choose a valid uploader or positive Upload ID.');
 if($f['oh_kind']!==''&&!in_array($f['oh_kind'],['Register','Status'],true))throw new Exception('Choose Register or Status for upload type.');
 if($f['oh_order_status']!==''&&!in_array($f['oh_order_status'],ofh_order_statuses(),true))throw new Exception('Choose a valid order status in file.');
 if($f['oh_sort']==='')$f['oh_sort']='newest';if(!in_array($f['oh_sort'],['newest','oldest','filename','status'],true))throw new Exception('Choose a valid sort order.');
 if($f['oh_size']==='')$f['oh_size']='10';if(!in_array($f['oh_size'],['10','20','30','50'],true))throw new Exception('Choose 10, 20, 30 or 50 rows per page.');return $f;
}
function ofh_url_filters($input){$out=[];foreach(ofh_keys() as $key)if(isset($input[$key])&&is_scalar($input[$key])&&trim((string)$input[$key])!=='')$out[$key]=mb_substr(trim((string)$input[$key]),0,200);return $out;}
function ofh_uploads($platform,$input,$orders=[],$offset=0){
 stock_platform($platform);$f=ofh_filters($input);$where=['b.platform=?'];$args=[$platform];$q=$f['outflow_q'];
 if($q!==''){
  $match=["b.filename LIKE ? ESCAPE '='","b.rows_json LIKE ? ESCAPE '='"];$args[]=ofs_like($q);$args[]=ofs_like($q);
  if(preg_match('/^(?:upload\s*#?|batch\s*#?|#)?\s*(\d+)$/i',$q,$m)){$match[]='b.id=?';$args[]=$m[1];}
  $pids=om_query("SELECT id FROM products WHERE name LIKE ? ESCAPE '=' OR master_sku LIKE ? ESCAPE '='",[ofs_like($q),ofs_like($q)])->fetchAll(PDO::FETCH_COLUMN);
  foreach(array_chunk(array_map('intval',$pids),400) as $chunk){$match[]='b.rows_json REGEXP ?';$args[]='"product_id"[[:space:]]*:[[:space:]]*('.implode('|',$chunk).')[[:space:]]*[,}]';}
  foreach(array_chunk(ofs_related_uploads($orders),400) as $chunk){$match[]='b.id IN ('.implode(',',array_fill(0,count($chunk),'?')).')';$args=array_merge($args,$chunk);}
  $where[]='('.implode(' OR ',$match).')';
 }
 foreach(['oh_status'=>'b.status','oh_kind'=>'b.kind','oh_user'=>'b.created_by','oh_shop'=>'b.shop','oh_id'=>'b.id'] as $key=>$column)if($f[$key]!==''){$where[]=$column.'=?';$args[]=$f[$key];}
 if($f['oh_from']!==''){$where[]='b.created_at>=?';$args[]=$f['oh_from'].' 00:00:00';}
 if($f['oh_to']!==''){$where[]='b.created_at<DATE_ADD(?,INTERVAL 1 DAY)';$args[]=$f['oh_to'];}
 if($f['oh_file']!==''){$where[]="b.filename LIKE ? ESCAPE '='";$args[]=ofs_like($f['oh_file']);}
 if($f['oh_order_status']!==''){$where[]="JSON_SEARCH(CASE WHEN JSON_VALID(b.rows_json) THEN b.rows_json ELSE '[]' END,'one',?,NULL,'$[*].status') IS NOT NULL";$args[]=$f['oh_order_status'];}
 $sql=' FROM om_uploads b LEFT JOIN users u ON u.id=b.created_by WHERE '.implode(' AND ',$where);$total=(int)om_query('SELECT COUNT(*)'.$sql,$args)->fetchColumn();$size=(int)$f['oh_size'];$offset=is_scalar($offset)?max(0,(int)$offset):0;$offset=min($offset,max(0,(int)floor(max(0,$total-1)/$size)*$size));
 $sort=['newest'=>'b.created_at DESC,b.id DESC','oldest'=>'b.created_at ASC,b.id ASC','filename'=>'b.filename ASC,b.id DESC','status'=>'b.status ASC,b.id DESC'][$f['oh_sort']];
 $rows=om_query('SELECT b.id,b.created_at,b.platform,b.shop,b.kind,b.filename,b.status,b.created_by,COALESCE(u.name,CONCAT(\'User #\',b.created_by)) uploader'.$sql.' ORDER BY '.$sort.' LIMIT '.$size.' OFFSET '.$offset,$args)->fetchAll();return compact('rows','total','offset','size','f');
}
function ofh_select($name,$label,$values,$current,$all='All'){
 echo '<label>'.e($label).'<select name="'.e($name).'">';if($all!==null)echo '<option value="">'.e($all).'</option>';
 if($current!==''&&!array_key_exists((string)$current,$values)&&$all!==null)$values=[(string)$current=>(string)$current]+$values;
 foreach($values as $value=>$text)echo '<option value="'.e($value).'"'.((string)$value===(string)$current?' selected':'').'>'.e($text).'</option>';echo '</select></label>';
}
function ofh_filter_form($platform,$f){
 $statuses=array_fill_keys(['Review','Processing','Confirmed','Cancelled'],null);foreach(om_query('SELECT DISTINCT status FROM om_uploads WHERE platform=? ORDER BY status',[$platform])->fetchAll(PDO::FETCH_COLUMN) as $status)if($status!=='')$statuses[$status]=$status;foreach($statuses as $k=>$v)$statuses[$k]=$k;
 $shops=[];foreach(om_query('SELECT DISTINCT shop FROM om_uploads WHERE platform=? ORDER BY shop',[$platform])->fetchAll(PDO::FETCH_COLUMN) as $shop)if($shop!=='')$shops[$shop]=$shop;
 $users=[];foreach(om_query("SELECT DISTINCT b.created_by,COALESCE(u.name,CONCAT('User #',b.created_by)) name FROM om_uploads b LEFT JOIN users u ON u.id=b.created_by WHERE b.platform=? ORDER BY name,b.created_by",[$platform]) as $u)$users[$u['created_by']]=$u['name'].' · #'.$u['created_by'];
 $extra=false;foreach(['oh_user','oh_shop','oh_id','oh_file','oh_order_status'] as $key)if($f[$key]!=='')$extra=true;if($f['oh_sort']!=='newest'||$f['oh_size']!=='10')$extra=true;
 echo '<form method="get" class="ofh-form" aria-label="Filter Upload History"><input type="hidden" name="page" value="outflow"><input type="hidden" name="platform" value="'.e($platform).'"><input type="hidden" name="entry" value="history">';if($f['outflow_q']!=='')echo '<input type="hidden" name="outflow_q" value="'.e($f['outflow_q']).'">';
 echo '<div class="ofh-primary">';ofh_select('oh_status','Upload Status',$statuses,$f['oh_status'],'All upload statuses');ofh_select('oh_kind','Upload Type',['Register'=>'Register Orders','Status'=>'Update Status'],$f['oh_kind'],'All upload types');
 echo '<label>Uploaded From<input type="date" name="oh_from" value="'.e($f['oh_from']).'"></label><label>Uploaded Through<input type="date" name="oh_to" value="'.e($f['oh_to']).'"></label></div><details class="ofh-more"'.($extra?' open':'').'><summary>More filters'.($extra?' · Active':'').'</summary><div class="ofh-advanced">';
 ofh_select('oh_user','Uploader',$users,$f['oh_user'],'All uploaders');ofh_select('oh_shop','Shop',$shops,$f['oh_shop'],'All shops');ofh_select('oh_order_status','Order Status in File',array_combine(ofh_order_statuses(),ofh_order_statuses()),$f['oh_order_status'],'All order statuses');
 echo '<label>Upload ID<input type="number" name="oh_id" min="1" max="2147483647" step="1" value="'.e($f['oh_id']).'" placeholder="Exact upload number"></label><label>Filename contains<input name="oh_file" maxlength="200" value="'.e($f['oh_file']).'" placeholder="Part of filename"></label>';
 ofh_select('oh_sort','Sort by',['newest'=>'Newest uploaded first','oldest'=>'Oldest uploaded first','filename'=>'Filename A–Z','status'=>'Upload status A–Z'],$f['oh_sort'],null);ofh_select('oh_size','Rows per page',['10'=>'10','20'=>'20','30'=>'30','50'=>'50'],$f['oh_size'],null);
 echo '</div><p class="muted small">Order Status in File checks the uploaded source rows, not the order’s current Monitoring status.</p></details><div class="ofh-actions"><button class="btn primary" type="submit">Apply Filters</button><a class="btn ghost" href="?page=outflow&amp;platform='.e(rawurlencode($platform)).'&amp;entry=history">Clear Filters</a><span class="muted small">Filters apply to Upload History · Dates match the uploaded date shown below.</span></div></form>';
}
function ofh_render($platform,$data,$params,$offsetKey='om_offset'){
 $rows=[];$links=[];foreach($data['rows'] as $b){$rows[]=[$b['id'],$b['created_at'],$b['platform'].' / '.$b['shop'],$b['kind'],$b['filename'],$b['status'],$b['uploader']];$links[]='<a class="btn ghost sm" href="?'.e(http_build_query(['page'=>'outflow','platform'=>$platform,'upload_id'=>$b['id']])).'">View / Review</a>';}
 echo '<p class="small muted ofh-count">'.number_format($data['total']).' matching uploads · '.e($platform).'</p>';om_table(['Upload','Date','Platform / Shop','Type','File','Status','Uploader'],$rows,$links);echo rs8_pagination($data['total'],$data['offset'],$data['size'],$params,$offsetKey);
}
function ofh_history_page(){
 unset($GLOBALS['rs8_history_page'],$GLOBALS['rs8_history_footer']);
 $platform=gm_platform($_GET);echo '<link rel="stylesheet" href="assets/outflow_search.css?v=5.9.102"><section class="card ofh-history"><h3>Upload History</h3>';
 try{$data=ofh_uploads($platform,$_GET,[],is_scalar($_GET['om_offset']??0)?($_GET['om_offset']??0):0);ofh_filter_form($platform,$data['f']);ofh_render($platform,$data,['page'=>'outflow','platform'=>$platform,'entry'=>'history']+$data['f']);}
 catch(Throwable $e){echo '<div class="alert danger">'.e($e->getMessage()).'</div>';ofh_filter_form($platform,ofh_filters([]));echo '<p class="muted">Correct the filters and apply them again.</p>';}
 echo '</section>';
}
function ofh_search_results($platform,$q,$orders,$params,$orderOffset){
 echo '<section class="card ofs-results ofh-history"><h3>Upload History</h3>';
 try{$data=ofs_uploads($platform,$q,$orders,$_GET['search_upload_offset']??0,$_GET);ofh_filter_form($platform,$data['f']);ofh_render($platform,$data,$params+['entry'=>'history','search_order_offset'=>$orderOffset],'search_upload_offset');}
 catch(Throwable $e){echo '<div class="alert danger">'.e($e->getMessage()).'</div>';ofh_filter_form($platform,ofh_filters(['outflow_q'=>$q]));}
 echo '</section>';
}
