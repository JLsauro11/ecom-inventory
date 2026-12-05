<?php
require __DIR__.'/lib.php';require_login();
try{
 if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
  verify_csrf();if(($_POST['action']??'')!=='performance_save')throw new Exception('Unknown planning action.');perf_save_plan($_POST);flash('Planning saved. Baseline history retained; inventory unchanged.');parse_str((string)($_POST['return_query']??''),$back);$f=perf_filters($back);header('Location: index.php?page=reports&'.perf_query($f));exit;
 }
 perf_download($_GET);
}catch(Throwable $e){http_response_code(400);header('Cache-Control: private, no-store');echo '<h1>Performance report</h1><p>'.e(safe_error_message($e)).'</p><a href="index.php?page=reports&report=performance">Back to Performance Report</a>';}
