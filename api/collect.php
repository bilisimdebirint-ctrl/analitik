<?php
require __DIR__ . '/bootstrap.php';
header('Access-Control-Allow-Headers: Content-Type, X-Analytics-Key, X-CSRF-Token');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header('Allow: POST, OPTIONS');
    jsonResponse(['ok' => true]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonResponse(['error' => 'Method not allowed'], 405);

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (!str_starts_with(strtolower($contentType), 'application/json')) jsonResponse(['error' => 'Invalid content type'], 415);

$key = $_SERVER['HTTP_X_ANALYTICS_KEY'] ?? '';
if (!preg_match('/^[a-f0-9]{32}$/', $key)) jsonResponse(['error' => 'Invalid site key'], 401);

$raw = file_get_contents('php://input');
if (strlen($raw) > 32768) jsonResponse(['error' => 'Payload too large'], 413);
$data = json_decode($raw, true);
if (!is_array($data)) jsonResponse(['error' => 'Invalid JSON'], 400);

$visitorId = (string)($data['visitor_id'] ?? '');
$sessionId = (string)($data['session_id'] ?? '');
if (!isValidUuid($visitorId) || !isValidUuid($sessionId)) jsonResponse(['error' => 'Invalid identifiers'], 400);

try {
    $pdo = Database::connect();

    $stmt = $pdo->prepare('SELECT id FROM analytics_sites WHERE public_key=? AND is_active=1');
    $stmt->execute([$key]);
    $site = $stmt->fetch();
    if (!$site) jsonResponse(['error' => 'Unknown site'], 401);
    $siteId = (int)$site['id'];

    $origin = '';
    if (!empty($_SERVER['HTTP_ORIGIN'])) {
        $origin = rtrim((string)$_SERVER['HTTP_ORIGIN'], '/');
    } elseif (!empty($_SERVER['HTTP_REFERER'])) {
        $parts = parse_url($_SERVER['HTTP_REFERER']);
        if (isset($parts['scheme'],$parts['host'])) $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    if ($origin !== '') {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM analytics_allowed_origins WHERE site_id=? AND origin=?');
        $stmt->execute([$siteId,$origin]);
        if ((int)$stmt->fetchColumn() === 0) jsonResponse(['error' => 'Origin not allowed'], 403);
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
    }

    $ip = clientIp();
    $hashedIp = ipHash($ip);
    $limitKey = hash('sha256', $hashedIp . ':' . $key);
    $now = new DateTimeImmutable('now');
    $windowSeconds = 60;
    $limit = (int)(envValue('COLLECT_RATE_LIMIT', '120') ?? 120);

    $stmt = $pdo->prepare('SELECT window_start,request_count FROM analytics_rate_limits WHERE key_hash=?');
    $stmt->execute([$limitKey]);
    $bucket = $stmt->fetch();

    if (!$bucket) {
        $stmt = $pdo->prepare('INSERT INTO analytics_rate_limits (key_hash,window_start,request_count,expires_at) VALUES (?,?,1,?)');
        $stmt->execute([$limitKey,$now->format('Y-m-d H:i:s'),$now->modify('+60 seconds')->format('Y-m-d H:i:s')]);
    } else {
        $windowStart = new DateTimeImmutable($bucket['window_start']);
        $elapsed = $now->getTimestamp() - $windowStart->getTimestamp();
        if ($elapsed >= $windowSeconds) {
            $stmt = $pdo->prepare('UPDATE analytics_rate_limits SET window_start=?,request_count=1,expires_at=? WHERE key_hash=?');
            $stmt->execute([$now->format('Y-m-d H:i:s'),$now->modify('+60 seconds')->format('Y-m-d H:i:s'),$limitKey]);
        } else {
            $count = (int)$bucket['request_count'] + 1;
            if ($count > $limit) {
                header('Retry-After: ' . max(1,$windowSeconds-$elapsed));
                jsonResponse(['error' => 'Rate limit exceeded'], 429);
            }
            $stmt = $pdo->prepare('UPDATE analytics_rate_limits SET request_count=? WHERE key_hash=?');
            $stmt->execute([$count,$limitKey]);
        }
    }

    $pdo->beginTransaction();

    $stmt = $pdo->prepare('INSERT IGNORE INTO analytics_visitors (id,site_id) VALUES (?,?)');
    $stmt->execute([$visitorId,$siteId]);

    $source = 'direct';
    $referrer = is_string($data['referrer'] ?? null) ? substr((string)$data['referrer'],0,2048) : null;
    $campaign = null; $gclid = null; $gbraid = null; $wbraid = null; $searchKeyword = null;
    $utm = is_array($data['utm'] ?? null) ? $data['utm'] : [];
    if (!empty($utm['source'])) $source = substr((string)$utm['source'],0,100);
    if (!empty($utm['campaign'])) $campaign = substr((string)$utm['campaign'],0,255);
    foreach (['gclid','gbraid','wbraid'] as $field) if (!empty($utm[$field])) $$field = substr((string)$utm[$field],0,255);

    if ($referrer) {
        $host = parse_url($referrer, PHP_URL_HOST);
        if (is_string($host)) $source = substr($host,0,100);
    }

    $deviceClass = in_array(($data['device_class'] ?? ''), ['mobile','tablet','desktop'], true) ? (string)$data['device_class'] : 'unknown';
    $eventType = preg_replace('/[^a-z0-9_:-]/i','',(string)($data['event_type'] ?? 'pageview')) ?: 'pageview';
    $eventType = substr($eventType,0,50);
    $path = substr((string)($data['path'] ?? '/'),0,2048);

    $stmt = $pdo->prepare('INSERT IGNORE INTO analytics_sessions (id,site_id,visitor_id,source,referrer,search_keyword,campaign,gclid,gbraid,wbraid,ip_hash,device_class) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
    $stmt->execute([$sessionId,$siteId,$visitorId,$source,$referrer,$searchKeyword,$campaign,$gclid,$gbraid,$wbraid,$hashedIp,$deviceClass]);

    $stmt = $pdo->prepare('INSERT INTO analytics_events (site_id,session_id,type,path,title,payload) VALUES (?,?,?,?,?,?)');
    $screen = is_array($data['screen'] ?? null) ? $data['screen'] : null;
    $payload = json_encode(['screen'=>$screen], JSON_UNESCAPED_UNICODE);
    $title = is_string($data['title'] ?? null) ? substr((string)$data['title'],0,255) : null;
    $stmt->execute([$siteId,$sessionId,$eventType,$path,$title,$payload]);

    $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '',0,500);
    $risk = 0; $signals = [];
    if (preg_match('/bot|crawler|spider|slurp|curl|python|headless/i',$ua)) { $risk += 55; $signals[]=['bot_user_agent',55,['pattern'=>'known automation signature']]; }
    if ($ua === '') { $risk += 25; $signals[]=['missing_user_agent',25,['pattern'=>'missing browser header']]; }
    if (!is_array($data['screen'] ?? null)) { $risk += 10; $signals[]=['missing_screen',10,['pattern'=>'missing client dimensions']]; }
    if (empty($gclid.$gbraid.$wbraid) === false) {
        // Ads identifiers add context only; they are never proof of invalid traffic.
        $signals[]=['ads_identifier_present',0,['pattern'=>'google ads click context']];
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM analytics_sessions WHERE site_id=? AND ip_hash=? AND started_at >= NOW() - INTERVAL 10 MINUTE');
    $stmt->execute([$siteId,$hashedIp]);
    $rapidSessions = (int)$stmt->fetchColumn();
    if ($rapidSessions >= 20) { $risk += 25; $signals[]=['rapid_session_count',25,['count'=>$rapidSessions,'window'=>'10_minutes']]; }

    $risk = min(100,$risk);
    $riskClass = $risk >= 70 ? 'high' : ($risk >= 35 ? 'medium' : 'low');

    $stmt = $pdo->prepare('UPDATE analytics_sessions SET risk_score=?,risk_class=? WHERE id=?');
    $stmt->execute([$risk,$riskClass,$sessionId]);

    foreach ($signals as [$name,$points,$evidence]) {
        $stmt = $pdo->prepare('INSERT INTO analytics_risk_signals (session_id,signal,points,evidence) VALUES (?,?,?,?)');
        $stmt->execute([$sessionId,$name,$points,json_encode($evidence,JSON_UNESCAPED_UNICODE)]);
    }

    $pdo->commit();
    jsonResponse(['ok'=>true,'risk_score'=>$risk,'risk_class'=>$riskClass]);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log($error->getMessage());
    jsonResponse(['error'=>'Tracking failed'],500);
}
