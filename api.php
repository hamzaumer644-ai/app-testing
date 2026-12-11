<?php
// ---- EDIT THESE 4 LINES (from Hostinger > Databases) ----
const DB_HOST='localhost',DB_NAME='CHANGE_ME',DB_USER='CHANGE_ME',DB_PASS='CHANGE_ME';
// ---------------------------------------------------------
const ORIGIN='https://hamzaumer644-ai.github.io';
header('Access-Control-Allow-Origin: '.ORIGIN);
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
if($_SERVER['REQUEST_METHOD']==='OPTIONS')exit;
$db=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->exec("SET time_zone='+05:00'");
function q($sql,$p=[]){global $db;$s=$db->prepare($sql);$s->execute($p);return $s;}
function out($d,$c=200){http_response_code($c);header('Content-Type: application/json');echo json_encode($d);exit;}
function log_($u,$act,$t,$id,$d){q('INSERT INTO audit_log(user_id,username,action,tbl,row_id,details) VALUES(?,?,?,?,?,?)',[$u['id'],$u['username'],$act,$t,$id,$d]);}
$none=q('SELECT COUNT(*) c FROM users')->fetch()['c']==0;
if($_SERVER['REQUEST_METHOD']==='GET'){
 if(!$none)exit('Setup already done.');
 exit('<form method=post>First admin<br>Username <input name=u><br>Full name <input name=n><br>Password <input name=p type=password><br><button>Create admin</button></form>');
}
if(isset($_POST['u'])){
 if(!$none||$_POST['u']===''||strlen($_POST['p'])<6)exit('Not allowed (password min 6 chars).');
 q('INSERT INTO users(username,full_name,password_hash,role) VALUES(?,?,?,"admin")',[trim($_POST['u']),$_POST['n'],password_hash($_POST['p'],PASSWORD_DEFAULT)]);
 exit('Admin created. Now open your app and sign in.');
}
$in=json_decode(file_get_contents('php://input'),true)?:[];
$a=$in['a']??'';
if($a==='login'){
 $u=q('SELECT * FROM users WHERE username=? AND active=1',[trim($in['username']??'')])->fetch();
 if(!$u||!password_verify($in['password']??'',$u['password_hash']))out(['error'=>'Wrong username or password'],401);
 $t=bin2hex(random_bytes(32));
 q('INSERT INTO sessions(token_hash,user_id) VALUES(?,?)',[hash('sha256',$t),$u['id']]);
 out(['token'=>$t,'user'=>['username'=>$u['username'],'full_name'=>$u['full_name'],'role'=>$u['role']]]);
}
$U=q('SELECT u.* FROM sessions s JOIN users u ON u.id=s.user_id WHERE s.token_hash=? AND u.active=1',[hash('sha256',$in['t']??'x')])->fetch();
if(!$U)out(['error'=>'Please sign in'],401);
$T=['mom'=>['minutes',['title','meet_date','attendees','notes']],'meet'=>['meetings',['title','when_at','place']],'issue'=>['issues',['title','site','owner','notes','done']],'pay'=>['payments',['title','amount','due_date','notes','done']]];
if($a==='list'){$r=[];foreach($T as $k=>$v)$r[$k]=q("SELECT * FROM {$v[0]} WHERE deleted_at IS NULL ORDER BY id")->fetchAll();out($r);}
if($a==='log')out(['log'=>q('SELECT * FROM audit_log ORDER BY id DESC LIMIT 100')->fetchAll()]);
if($a==='adduser'){
 if($U['role']!=='admin')out(['error'=>'Admin only'],403);
 if(strlen($in['password']??'')<6||trim($in['username']??'')==='')out(['error'=>'Username and password (min 6) required'],400);
 try{q('INSERT INTO users(username,full_name,password_hash,role) VALUES(?,?,?,?)',[trim($in['username']),$in['full_name']??'',password_hash($in['password'],PASSWORD_DEFAULT),($in['role']??'')==='admin'?'admin':'user']);}catch(Exception $e){out(['error'=>'Username already exists'],400);}
 out(['ok'=>1]);
}
$k=$in['k']??'';if(!isset($T[$k]))out(['error'=>'Bad request'],400);
[$tb,$cols]=$T[$k];
$d=[];foreach($cols as $c)if(array_key_exists($c,$in['d']??[])){$v=$in['d'][$c];if($c==='when_at')$v=str_replace('T',' ',$v);$d[$c]=($v===''||$v===null)?null:$v;}
if($a==='add'){
 if(empty($d['title']))out(['error'=>'Title required'],400);
 $d['created_by']=$U['username'];
 q("INSERT INTO $tb(".implode(',',array_keys($d)).") VALUES(".implode(',',array_fill(0,count($d),'?')).")",array_values($d));
 $id=$db->lastInsertId();log_($U,'added',$tb,$id,$d['title']);out(['id'=>$id]);
}
$id=(int)($in['id']??0);
$row=q("SELECT * FROM $tb WHERE id=? AND deleted_at IS NULL",[$id])->fetch();
if(!$row)out(['error'=>'Not found'],404);
if($a==='upd'){
 if(!$d)out(['error'=>'Nothing to change'],400);
 $set=implode(',',array_map(fn($c)=>"$c=?",array_keys($d)));
 q("UPDATE $tb SET $set,updated_by=?,updated_at=NOW() WHERE id=?",array_merge(array_values($d),[$U['username'],$id]));
 log_($U,'edited',$tb,$id,$row['title'].' — '.implode(', ',array_keys($d)));out(['ok'=>1]);
}
if($a==='del'){
 q("UPDATE $tb SET deleted_by=?,deleted_at=NOW() WHERE id=?",[$U['username'],$id]);
 log_($U,'deleted',$tb,$id,$row['title']);out(['ok'=>1]);
}
out(['error'=>'Unknown action'],400);
