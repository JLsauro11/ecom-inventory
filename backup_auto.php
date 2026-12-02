<?php
require __DIR__.'/lib.php';require_login();header('Content-Type: application/json');header('Cache-Control: private, no-store');$lock=null;$autoLock=null;
try{
 if($_SERVER['REQUEST_METHOD']!=='POST'||current_user()['role']!=='Admin')throw new Exception('Admin POST required.');verify_csrf();
 // Authentication and CSRF are checked before releasing the session lock. User data stays readable.
 if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
 if(!complete_update_ready())throw new Exception('Upgrade required.');
 if(!backup_automatic_due()){echo json_encode(['backup_id'=>null]);exit;}
 $name='rs8-auto-backup-'.substr(hash('sha256',$CFG['db_name']),0,24);$q=db()->prepare('SELECT GET_LOCK(?,0)');$q->execute([$name]);
 if((int)$q->fetchColumn()!==1){echo json_encode(['backup_id'=>null,'busy'=>true]);exit;}$autoLock=$name;
 // Only a due backup acquires the existing stock-write lock. Recheck due status under that lock.
 $lock=inventory_write_lock();$id=backup_automatic_run();echo json_encode(['backup_id'=>$id]);
}catch(Throwable $e){http_response_code(400);echo json_encode(['error'=>safe_error_message($e)]);}
finally{inventory_write_unlock($lock);if($autoLock){$q=db()->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$autoLock]);}}
