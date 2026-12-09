<?php
require __DIR__ . '/bootstrap.php';
header('Cache-Control: no-store');

$ranges = [
  '24h' => ['interval' => '24 HOUR','group' => '%Y-%m-%d %H:00'],
  '7d' => ['interval' => '7 DAY','group' => '%Y-%m-%d'],
  '15d' => ['interval' => '15 DAY','group' => '%Y-%m-%d'],
  '30d' => ['interval' => '30 DAY','group' => '%Y-%m-%d'],
  '1y' => ['interval' => '1 YEAR','group' => '%Y-%m']
];
$range = (string)($_GET['range'] ?? '7d');
if (!isset($ranges[$range])) $range = '7d';

try {
    $pdo = Database::connect();
    $from = $pdo->prepare('SELECT 1'); $from->execute();

    $sinceExpression = 'NOW() - INTERVAL ' . $ranges[$range]['interval'];
    $format = $ranges[$range]['group'];

    $kpis = $pdo->query("SELECT COUNT(DISTINCT visitor_id) visitors,COUNT(*) sessions,SUM(risk_score>=35) suspicious FROM analytics_sessions WHERE started_at >= $sinceExpression")->fetch();
    $views = $pdo->query("SELECT COUNT(*) page_views FROM analytics_events WHERE type='pageview' AND created_at >= $sinceExpression")->fetch();

    $stmt = $pdo->query("SELECT DATE_FORMAT(started_at,'$format') label,COUNT(DISTINCT visitor_id) visitors FROM analytics_sessions WHERE started_at >= $sinceExpression GROUP BY label ORDER BY label");
    $series = $stmt->fetchAll();

    $locations = $pdo->query("SELECT city,latitude,longitude,COUNT(*) count FROM analytics_sessions WHERE started_at >= $sinceExpression AND latitude IS NOT NULL AND longitude IS NOT NULL GROUP BY city,latitude,longitude ORDER BY count DESC LIMIT 500")->fetchAll();

    $events = $pdo->query("SELECT e.created_at, e.path, s.source, s.city, s.risk_score FROM analytics_events e JOIN analytics_sessions s ON s.id=e.session_id WHERE e.created_at >= $sinceExpression ORDER BY e.created_at DESC LIMIT 100")->fetchAll();

    jsonResponse([
      'kpis' => ['visitors'=>(int)$kpis['visitors'],'sessions'=>(int)$kpis['sessions'],'page_views'=>(int)$views['page_views'],'suspicious'=>(int)$kpis['suspicious']],
      'series' => $series,
      'locations' => $locations,
      'events' => $events
    ]);
} catch (Throwable $error) {
    error_log($error->getMessage());
    jsonResponse(['error' => 'Dashboard data unavailable'], 500);
}
