<?php
// API Absensi Siswa SD Islam Al Aziziyah - PHP/MySQL
header('Content-Type: application/json; charset=utf-8');
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = ['https://rahmadmayadi14.github.io'];
if (in_array($origin, $allowed, true)) header('Access-Control-Allow-Origin: '.$origin);
header('Vary: Origin');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

function out($data, int $code=200): void { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE); exit; }
function body(): array { $x=json_decode(file_get_contents('php://input'), true); return is_array($x)?$x:$_POST; }
function db(): PDO {
 static $pdo=null; if ($pdo instanceof PDO) return $pdo;
 $host=getenv('DB_HOST'); $name=getenv('DB_NAME'); $user=getenv('DB_USER'); $pass=getenv('DB_PASS'); $port=getenv('DB_PORT') ?: '3306';
 if (!$host || !$name || !$user) out(['success'=>false,'message'=>'Variabel DB_HOST, DB_NAME, dan DB_USER harus diisi pada pengaturan server.'],500);
 try { $pdo=new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",$user,$pass?:'',[
  PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false
 ]); return $pdo; } catch(Throwable $e) { error_log('DB connection: '.$e->getMessage()); out(['success'=>false,'message'=>'Koneksi MySQL gagal. Periksa DB_HOST, DB_NAME, DB_USER, DB_PASS, dan DB_PORT.'],500); }
}
function secret(): string { $s=getenv('APP_SECRET'); return $s ?: 'GANTI_DENGAN_SECRET_PANJANG_DI_ENV'; }
function make_token(array $guru): string { $p=rtrim(strtr(base64_encode(json_encode(['id'=>(int)$guru['id'],'nama'=>$guru['Nama'],'exp'=>time()+604800])), '+/','-_'),'='); return $p.'.'.hash_hmac('sha256',$p,secret()); }
function teacher_id(): int {
 $h=function_exists('getallheaders')?getallheaders():[]; $auth=$h['Authorization']??$h['authorization']??($_SERVER['HTTP_AUTHORIZATION']??'');
 if (!preg_match('/Bearer\s+([A-Za-z0-9_.-]+)/i',$auth,$m)) out(['success'=>false,'message'=>'Sesi berakhir. Silakan login kembali.'],401);
 $parts=explode('.',$m[1]); if(count($parts)!==2 || !hash_equals(hash_hmac('sha256',$parts[0],secret()),$parts[1])) out(['success'=>false,'message'=>'Token tidak valid.'],401);
 $raw=strtr($parts[0],'-_','+/'); $raw.=str_repeat('=',(4-strlen($raw)%4)%4); $d=json_decode(base64_decode($raw),true);
 if(!is_array($d)||($d['exp']??0)<time()||empty($d['id'])) out(['success'=>false,'message'=>'Sesi login sudah berakhir.'],401); return (int)$d['id'];
}
function run(): void {
 $pdo=db(); $action=$_GET['aksi']??'';
 if($action==='health') out(['success'=>true,'message'=>'API Absensi aktif','database'=>'connected']);
 if($action==='login') {
  $d=body(); $username=trim((string)($d['username']??'')); $password=(string)($d['password']??'');
  if($username===''||$password==='') out(['success'=>false,'message'=>'Username dan password wajib diisi.'],400);
  $q=$pdo->prepare('SELECT id, Nama, Username, Password FROM guru WHERE Username=? LIMIT 1'); $q->execute([$username]); $g=$q->fetch();
  $stored=(string)($g['Password']??''); $valid=$g && (password_verify($password,$stored) || hash_equals($stored,$password));
  if(!$valid) out(['success'=>false,'message'=>'Username atau password salah.'],401);
  if(!password_get_info($stored)['algo']) { $u=$pdo->prepare('UPDATE guru SET Password=? WHERE id=?'); $u->execute([password_hash($password,PASSWORD_DEFAULT),$g['id']]); }
  out(['success'=>true,'token'=>make_token($g),'guru'=>['id'=>(int)$g['id'],'nama'=>$g['Nama']]]);
 }
 $gid=teacher_id();
 if($action==='profile') { $q=$pdo->prepare('SELECT id, Nama AS nama, Username AS username FROM guru WHERE id=?');$q->execute([$gid]);out(['success'=>true,'guru'=>$q->fetch()]); }
 if($action==='kelas') { $q=$pdo->query('SELECT `Id` AS id, `Nama kelas` AS nama FROM kelas ORDER BY `Nama kelas`');out(['success'=>true,'data'=>$q->fetchAll()]); }
 if($action==='siswa') {
  $sql='SELECT s.id,s.Nama AS nama,s.Nis AS nis,s.`Kelas id` AS kelas_id,k.`Nama kelas` AS kelas FROM siswa s LEFT JOIN kelas k ON k.Id=s.`Kelas id`';$args=[];
  if(isset($_GET['kelas_id'])&&$_GET['kelas_id']!==''){$sql.=' WHERE s.`Kelas id`=?';$args[]=(int)$_GET['kelas_id'];}$sql.=' ORDER BY s.Nama';$q=$pdo->prepare($sql);$q->execute($args);out(['success'=>true,'data'=>$q->fetchAll()]);
 }
 if($action==='siswa_create') { $d=body();$nama=trim((string)($d['nama']??''));$nis=trim((string)($d['nis']??''));$kelas=(int)($d['kelas_id']??0);if(!$nama||!$nis||!$kelas)out(['success'=>false,'message'=>'Nama, NIS, dan kelas wajib diisi.'],400);$q=$pdo->prepare('INSERT INTO siswa (Nama,Nis,`Kelas id`) VALUES (?,?,?)');$q->execute([$nama,$nis,$kelas]);out(['success'=>true,'message'=>'Siswa berhasil ditambahkan.','id'=>(int)$pdo->lastInsertId()]); }
 if($action==='siswa_delete') { $d=body();$id=(int)($d['id']??0);if(!$id)out(['success'=>false,'message'=>'ID siswa tidak valid.'],400);$q=$pdo->prepare('DELETE FROM absensi WHERE `Siswa id`=?');$q->execute([$id]);$q=$pdo->prepare('DELETE FROM siswa WHERE id=?');$q->execute([$id]);out(['success'=>true,'message'=>'Data siswa dan catatan absensinya berhasil dihapus.']); }
 if($action==='absensi_simpan') { $d=body();$sid=(int)($d['siswa_id']??0);$date=(string)($d['tanggal']??date('Y-m-d'));$status=(string)($d['status']??'');if(!$sid||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||!in_array($status,['Hadir','Izin','Sakit','Alpa'],true))out(['success'=>false,'message'=>'Data absensi tidak valid.'],400);$q=$pdo->prepare('SELECT id FROM siswa WHERE id=?');$q->execute([$sid]);if(!$q->fetch())out(['success'=>false,'message'=>'Siswa tidak ditemukan.'],404);$q=$pdo->prepare('SELECT Id FROM absensi WHERE `Siswa id`=? AND `Guru id`=? AND Tanggal=? LIMIT 1');$q->execute([$sid,$gid,$date]);$old=$q->fetch();if($old){$u=$pdo->prepare('UPDATE absensi SET Status=? WHERE Id=?');$u->execute([$status,$old['Id']]);}else{$i=$pdo->prepare('INSERT INTO absensi (`Siswa id`,`Guru id`,Tanggal,Status) VALUES (?,?,?,?)');$i->execute([$sid,$gid,$date,$status]);}out(['success'=>true,'message'=>'Absensi berhasil disimpan.']); }
 if($action==='absensi') { $date=$_GET['tanggal']??date('Y-m-d');$sql='SELECT a.Id AS id,a.`Siswa id` AS siswa_id,s.Nama AS nama,s.Nis AS nis,s.`Kelas id` AS kelas_id,k.`Nama kelas` AS kelas,a.Tanggal AS tanggal,a.Status AS status FROM absensi a JOIN siswa s ON s.id=a.`Siswa id` LEFT JOIN kelas k ON k.Id=s.`Kelas id` WHERE a.`Guru id`=? AND a.Tanggal=? ORDER BY s.Nama';$q=$pdo->prepare($sql);$q->execute([$gid,$date]);out(['success'=>true,'data'=>$q->fetchAll()]); }
 if($action==='rekap_bulanan') { $month=$_GET['bulan']??date('Y-m');if(!preg_match('/^\d{4}-\d{2}$/',$month))out(['success'=>false,'message'=>'Format bulan harus YYYY-MM.'],400);$sql="SELECT s.id AS siswa_id,s.Nama AS nama,s.Nis AS nis,k.`Nama kelas` AS kelas, SUM(a.Status='Hadir') AS hadir,SUM(a.Status='Izin') AS izin,SUM(a.Status='Sakit') AS sakit,SUM(a.Status='Alpa') AS alpa FROM siswa s LEFT JOIN kelas k ON k.Id=s.`Kelas id` LEFT JOIN absensi a ON a.`Siswa id`=s.id AND a.`Guru id`=? AND DATE_FORMAT(a.Tanggal,'%Y-%m')=? GROUP BY s.id,s.Nama,s.Nis,k.`Nama kelas` ORDER BY k.`Nama kelas`,s.Nama";$q=$pdo->prepare($sql);$q->execute([$gid,$month]);out(['success'=>true,'data'=>$q->fetchAll()]); }
 out(['success'=>false,'message'=>'Aksi API tidak dikenal.'],404);
}
try { run(); } catch(Throwable $e) { error_log('API Absensi: '.$e->getMessage());out(['success'=>false,'message'=>'Kesalahan server. Periksa log PHP untuk rincian.'],500); }
