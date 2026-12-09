<?php
require __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    requireDashboardAuth();
    jsonResponse(['authenticated'=>true,'user'=>$_SESSION['analytics_user'] ?? null,'csrf_token'=>$_SESSION['csrf_token'] ?? null]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonResponse(['error'=>'Method not allowed'],405);

$data = json_decode(file_get_contents('php://input'),true);
if (!is_array($data)) jsonResponse(['error'=>'Invalid JSON'],400);

$email = strtolower(trim((string)($data['email'] ?? '')));
$password = (string)($data['password'] ?? '');
if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($password)<12) jsonResponse(['error'=>'Invalid credentials'],401);

try {
    $pdo = Database::connect();
    $hashedIp = ipHash(clientIp());

    $stmt = $pdo->prepare('SELECT id,email,password_hash,role,is_active,failed_attempts,locked_until FROM analytics_admin_users WHERE email=?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !(bool)$user['is_active']) jsonResponse(['error'=>'Invalid credentials'],401);
    if (!empty($user['locked_until']) && strtotime((string)$user['locked_until']) > time()) jsonResponse(['error'=>'Account temporarily locked'],423);

    if (!password_verify($password,(string)$user['password_hash'])) {
        $attempts = (int)$user['failed_attempts'] + 1;
        $lockedUntil = $attempts >= 5 ? date('Y-m-d H:i:s',time()+15*60) : null;
        $stmt = $pdo->prepare('UPDATE analytics_admin_users SET failed_attempts=?,locked_until=? WHERE id=?');
        $stmt->execute([$attempts,$lockedUntil,(int)$user['id']]);
        $stmt = $pdo->prepare('INSERT INTO analytics_login_attempts (email,ip_hash,succeeded) VALUES (?,?,0)');
        $stmt->execute([$email,$hashedIp]);
        jsonResponse(['error'=>'Invalid credentials'],401);
    }

    session_regenerate_id(true);
    $_SESSION['analytics_authenticated']=true;
    $_SESSION['analytics_user']=['id'=>(int)$user['id'],'email'=>$email,'role'=>$user['role']];
    $_SESSION['csrf_token']=bin2hex(random_bytes(32));

    $stmt = $pdo->prepare('UPDATE analytics_admin_users SET failed_attempts=0,locked_until=NULL WHERE id=?');
    $stmt->execute([(int)$user['id']]);
    $stmt = $pdo->prepare('INSERT INTO analytics_login_attempts (email,ip_hash,succeeded) VALUES (?,?,1)');
    $stmt->execute([$email,$hashedIp]);

    jsonResponse(['ok'=>true,'csrf_token'=>$_SESSION['csrf_token'],'user'=>$_SESSION['analytics_user']]);
} catch (Throwable $error) {
    error_log($error->getMessage());
    jsonResponse(['error'=>'Authentication unavailable'],500);
}
