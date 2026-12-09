<?php
require __DIR__ . '/bootstrap.php';
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Analytics-Key');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') jsonResponse(['ok' => true]);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonResponse(['error' => 'Method not allowed'], 405);

$key = $_SERVER['HTTP_X_ANALYTICS_KEY'] ?? '';
if (!preg_match('/^[a-f0-9]{32}$/', $key)) jsonResponse(['error' => 'Invalid site key'], 401);

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (!str_starts_with($contentType, 'application/json')) jsonResponse(['error' => 'Invalid content type'], 415);

$raw = file_get_contents('php://input');
if (strlen($raw) > 65536) jsonResponse(['error' => 'Payload too large'], 413);
$data = json_decode($raw, true);
if (!is_array($data)) jsonResponse(['error' => 'Invalid JSON'], 400);

$payloadKeys = ['visitor_id','session_id','event_type','path','title','referrer','utm'];
foreach ($payloadKeys as $keyName) { if (!array_key_exists($keyName, $data)) $data[$keyName] = null; }

if (!preg_match('/^[0-9a-f-]{36}$/i', (string)$data['visitor_id']) || !preg_match('/^[0-9a-f-]{36}$/i', (string)$data['session_id'])) {
    jsonResponse(['error' => 'Invalid identifiers'], 400);
}

try {
    $pdo = Database::connect();
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT id FROM analytics_sites WHERE public_key = ? AND is_active = 1');
    $stmt->execute([$key]);
    $site = $stmt->fetch();
    if (!$site) throw new RuntimeException('Unknown site');
    $siteId = (int)$site['id'];

    $stmt = $pdo->prepare('INSERT IGNORE INTO analytics_visitors (id,site_id) VALUES (?,?)');
    $stmt->execute([(string)$data['visitor_id'],$siteId]);

    $source = 'direct';
    $referrer = is_string($data['referrer']) ? substr($data['referrer'],0,2048) : null;
    $campaign = null;
    $gclid = null; $gbraid = null; $wbraid = null;
    $searchKeyword = null;
    $utm = is_array($data['utm']) ? $data['utm'] : [];

    if (!empty($utm['source'])) $source = substr((string)$utm['source'],0,100);
    if (!empty($utm['campaign'])) $campaign = substr((string)$utm['campaign'],0,255);
    foreach (['gclid','gbraid','wbraid'] as $field) if (!empty($utm[$field])) $$field = substr((string)$utm[$field],0,255);

    if ($referrer) {
        $host = parse_url($referrer, PHP_URL_HOST);
        if ($host) $source = substr((string)$host,0,100);
    }

    $ip = clientIp();
    $ipHash = hash('sha256', $ip . ($_ENV['IP_HASH_SALT'] ?? 'change-this-salt'));

    $stmt = $pdo->prepare('INSERT IGNORE INTO analytics_sessions (id,site_id,visitor_id,source,referrer,search_keyword,campaign,gclid,gbraid,wbraid,ip_hash,device_class) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
    $stmt->execute([(string)$data['session_id'],$siteId,(string)$data['visitor_id'],$source,$referrer,$searchKeyword,$campaign,$gclid,$gbraid,$wbraid,$ipHash,substr((string)($data['device_class'] ?? 'unknown'),0,30)]);

    $stmt = $pdo->prepare('INSERT INTO analytics_events (site_id,session_id,type,path,title,payload) VALUES (?,?,?,?,?,?)');
    $payload = json_encode(['screen' => $data['screen'] ?? null], JSON_UNESCAPED_UNICODE);
    $stmt->execute([$siteId,(string)$data['session_id'],substr((string)$data['event_type'],0,50),substr((string)$data['path'],0,2048),is_string($data['title']) ? substr($data['title'],0,255) : null,$payload]);

    // Explainable first-pass risk signals. This is intentionally probabilistic, not an IP-only verdict.
    $risk = 0;
    $signals = [];
    $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '',0,500);
    if (preg_match('/bot|crawler|spider|slurp|curl|python/i',$ua)) { $risk += 55; $signals[]=['bot_user_agent',55]; }
    if (!$ua) { $risk += 25; $signals[]=['missing_user_agent',25]; }
    if (empty($data['screen']) || empty($data['event_type'])) { $risk += 10; $signals[]=['incomplete_event',10]; }
    $risk = min(100,$risk);
    $riskClass = $risk >= 70 ? 'high' : ($risk >= 35 ? 'medium' : 'low');

    $stmt = $pdo->prepare('UPDATE analytics_sessions SET risk_score=?,risk_class=? WHERE id=?');
    $stmt->execute([$risk,$riskClass,(string)$data['session_id']]);
    foreach ($signals as $signal) {
        $stmt = $pdo->prepare('INSERT INTO analytics_risk_signals (session_id,signal,points,evidence) VALUES (?,?,?,?)');
        $stmt->execute([(string)$data['session_id'],$signal[0],$signal[1],json_encode(['ua_present'=>(bool)$ua])]);
    }

    $pdo->commit();
    jsonResponse(['ok' => true, 'risk_score' => $risk, 'risk_class' => $riskClass]);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log($error->getMessage());
    jsonResponse(['error' => 'Tracking failed'], 500);
}
