<?php
require 'config.php';
session_start();
header('Content-Type: application/json');

function out($a){ echo json_encode($a); exit; }

// Kirim 1 foto ke Colab, minta embedding (512 angka wajah)
function embed($img){
  $ch = curl_init(ML_URL.'/embed');
  curl_setopt_array($ch, [
    CURLOPT_POST => 1,
    CURLOPT_RETURNTRANSFER => 1,
    CURLOPT_TIMEOUT => 40,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json','X-Secret: '.ML_SECRET,'ngrok-skip-browser-warning: 1'],
    CURLOPT_POSTFIELDS => json_encode(['image'=>$img])
  ]);
  $r = json_decode(curl_exec($ch), true);
  curl_close($ch);
  return $r ?: ['status'=>'server_error'];
}

// Membuat panjang vektor = 1 (agar perbandingan adil)
function l2($v){
  $n = sqrt(array_sum(array_map(fn($x)=>$x*$x, $v)));
  return array_map(fn($x)=>$x/$n, $v);
}

// Skor kemiripan: makin dekat ke 1 makin mirip
function cosine($a, $b){
  $d = 0;
  foreach ($a as $i => $x) $d += $x * $b[$i];
  return $d;
}

$MSG = [
  'no_face'      => 'Wajah tidak terdeteksi. Pastikan wajah terlihat jelas dan cukup cahaya.',
  'multi_face'   => 'Terdeteksi lebih dari satu wajah. Hanya satu wajah yang boleh terlihat.',
  'bad_image'    => 'Gambar tidak valid.',
  'server_error' => 'Server ArcFace tidak dapat dihubungi.',
  'forbidden'    => 'Akses ke server ArcFace ditolak (cek SECRET).'
];

try {
  $pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS,
                 [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
  $in  = json_decode(file_get_contents('php://input'), true) ?: [];
  $act = $_GET['action'] ?? '';

  // ============ REGISTRASI ============
  if ($act === 'register') {
    $email = strtolower(trim($in['email'] ?? ''));
    $pw    = $in['password'] ?? '';
    $imgs  = $in['images'] ?? [];

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) out(['ok'=>false,'message'=>'Email tidak valid.']);
    if (strlen($pw) < 8) out(['ok'=>false,'message'=>'Password minimal 8 karakter.']);

    // Tolak email yang sudah terdaftar
    $q = $pdo->prepare('SELECT id FROM users WHERE email=?');
    $q->execute([$email]);
    if ($q->fetch())
      out(['ok'=>false,'code'=>'EMAIL_EXISTS','message'=>'Registrasi ditolak. Email sudah terdaftar.']);

    if (count($imgs) < 3 || count($imgs) > 5) out(['ok'=>false,'message'=>'Butuh 3 foto wajah.']);

    $sum = null;
    foreach ($imgs as $im) {
      $r = embed($im);
      if ($r['status'] !== 'ok') out(['ok'=>false,'message'=>$MSG[$r['status']] ?? 'Gagal memproses wajah.']);
      $e = $r['embedding'];
      $sum = $sum ? array_map(fn($a,$b)=>$a+$b, $sum, $e) : $e;
    }
    $ref = l2($sum);   // rata-rata dari 3 foto = template wajah

    // Kunci agar dua pendaftaran yang masuk bersamaan tidak lolos bersamaan
    $pdo->query("SELECT GET_LOCK('face_register', 10)");

    // Tolak wajah yang sudah terdaftar pada akun mana pun
    $all = $pdo->query('SELECT face_embedding FROM users')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($all as $json) {
      $other = json_decode($json, true);
      if ($other && cosine($ref, $other) >= DUP_THRESHOLD)
        out(['ok'=>false,'code'=>'FACE_EXISTS','message'=>'Registrasi ditolak. Wajah ini sudah terdaftar pada akun lain.']);
    }

    // Simpan; UNIQUE pada email menjadi pengaman terakhir
    try {
      $pdo->prepare('INSERT INTO users(email,password_hash,face_embedding) VALUES(?,?,?)')
          ->execute([$email, password_hash($pw, PASSWORD_DEFAULT), json_encode($ref)]);
    } catch (PDOException $e) {
      if ($e->getCode() == 23000)
        out(['ok'=>false,'code'=>'EMAIL_EXISTS','message'=>'Registrasi ditolak. Email sudah terdaftar.']);
      throw $e;
    }
    out(['ok'=>true,'message'=>'Registrasi berhasil. Silakan login.']);
  }

  // ============ LOGIN (email + password) ============
  if ($act === 'login') {
    $q = $pdo->prepare('SELECT id,email,password_hash FROM users WHERE email=?');
    $q->execute([strtolower(trim($in['email'] ?? ''))]);
    $u = $q->fetch(PDO::FETCH_ASSOC);
    if (!$u || !password_verify($in['password'] ?? '', $u['password_hash']))
      out(['ok'=>false,'message'=>'Email atau password salah.']);
    session_regenerate_id(true);
    $_SESSION['uid']   = $u['id'];
    $_SESSION['email'] = $u['email'];
    out(['ok'=>true,'email'=>$u['email']]);
  }

  // ============ VERIFIKASI WAJAH ============
  if ($act === 'verify') {
    if (empty($_SESSION['uid'])) out(['ok'=>false,'message'=>'Silakan login terlebih dahulu.']);

    $t0 = microtime(true);   // mulai hitung waktu server

    $q = $pdo->prepare('SELECT face_embedding FROM users WHERE id=?');
    $q->execute([$_SESSION['uid']]);
    $ref = json_decode($q->fetchColumn(), true);

    $r   = embed($in['image'] ?? '');
    $log = $pdo->prepare('INSERT INTO verify_log(user_id,score,status,note,server_ms) VALUES(?,?,?,?,?)');

    if ($r['status'] !== 'ok') {   // wajah gagal terdeteksi
      $ms = (int) round((microtime(true) - $t0) * 1000);
      $log->execute([$_SESSION['uid'], null, 'DITOLAK', $r['status'], $ms]);
      out(['ok'=>true,'email'=>$_SESSION['email'],'status'=>'DITOLAK','score'=>null,
           'threshold'=>THRESHOLD,'reason'=>'gagal_deteksi',
           'server_ms'=>$ms,'log_id'=>(int)$pdo->lastInsertId(),
           'message'=>$MSG[$r['status']] ?? 'Wajah gagal diproses.']);
    }

    $score = cosine($ref, $r['embedding']);
    $ok    = $score >= THRESHOLD;
    $ms    = (int) round((microtime(true) - $t0) * 1000);
    $log->execute([$_SESSION['uid'], $score, $ok?'DITERIMA':'DITOLAK', $ok?'cocok':'tidak_cocok', $ms]);

    out(['ok'=>true,'email'=>$_SESSION['email'],
         'status'=>$ok ? 'DITERIMA' : 'DITOLAK',
         'score'=>round($score, 4),'threshold'=>THRESHOLD,
         'reason'=>$ok ? 'cocok' : 'tidak_cocok',
         'server_ms'=>$ms,'log_id'=>(int)$pdo->lastInsertId(),
         'message'=>$ok ? 'Wajah cocok dengan data yang terdaftar pada akun ini.'
                        : 'Wajah tidak cocok dengan data yang terdaftar pada akun ini.']);
  }

  // ============ SIMPAN WAKTU TOTAL DARI KLIEN ============
  if ($act === 'timing') {
    if (empty($_SESSION['uid'])) out(['ok'=>false]);
    $ms = max(0, min((int)($in['client_ms'] ?? 0), 600000));
    $pdo->prepare('UPDATE verify_log SET client_ms=? WHERE id=? AND user_id=? AND client_ms IS NULL')
        ->execute([$ms, (int)($in['log_id'] ?? 0), $_SESSION['uid']]);
    out(['ok'=>true]);
  }

  // ============ LOGOUT ============
  if ($act === 'logout') { session_destroy(); out(['ok'=>true]); }

  out(['ok'=>false,'message'=>'Aksi tidak dikenal.']);

} catch (Throwable $e) {
  out(['ok'=>false,'message'=>'Kesalahan server.']);
}