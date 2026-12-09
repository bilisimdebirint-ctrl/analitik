<?php
require __DIR__ . '/bootstrap.php';
requireDashboardAuth();

$ranges=['24h'=>'24 HOUR','7d'=>'7 DAY','15d'=>'15 DAY','30d'=>'30 DAY','1y'=>'1 YEAR'];
$range=(string)($_GET['range']??'7d');
if (!isset($ranges[$range])) $range='7d';

try {
    $pdo=Database::connect();
    $since='NOW() - INTERVAL '.$ranges[$range];

    $kpis=$pdo->query("SELECT COUNT(DISTINCT visitor_id) visitors,COUNT(*) sessions,SUM(risk_score>=35) suspicious FROM analytics_sessions WHERE started_at >= $since")->fetch();
    $views=$pdo->query("SELECT COUNT(*) page_views FROM analytics_events WHERE type='pageview' AND created_at >= $since")->fetch();
    $series=$pdo->query("SELECT DATE_FORMAT(started_at,'%Y-%m-%d') label,COUNT(DISTINCT visitor_id) visitors FROM analytics_sessions WHERE started_at >= $since GROUP BY label ORDER BY label")->fetchAll();
    $locations=$pdo->query("SELECT city,latitude,longitude,COUNT(*) count FROM analytics_sessions WHERE started_at >= $since AND latitude IS NOT NULL AND longitude IS NOT NULL GROUP BY city,latitude,longitude ORDER BY count DESC LIMIT 500")->fetchAll();
    $events=$pdo->query("SELECT e.created_at,e.path,s.source,s.city,s.risk_score FROM analytics_events e JOIN analytics_sessions s ON s.id=e.session_id WHERE e.created_at >= $since ORDER BY e.created_at DESC LIMIT 100")->fetchAll();

    jsonResponse(['kpis'=>['visitors'=>(int)$kpis['visitors'],'sessions'=>(int)$kpis['sessions'],'page_views'=>(int)$views['page_views'],'suspicious'=>(int)$kpis['suspicious']], 'series'=>$series,'locations'=>$locations,'events'=>$events]);
} catch (Throwable $error) {
    error_log($error->getMessage());
    jsonResponse(['error'=>'Dashboard data unavailable'],500);
}
