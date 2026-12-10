<?php
declare(strict_types=1);

/**
 * /api/health — monitoring-friendly health check.
 *
 *   200  ok / warn
 *   503  one or more critical thresholds crossed
 *
 * Query:
 *   ?format=text   plain-text "OK …" / "WARN …" / "CRIT …" (good for curl -f)
 *   ?pretty        pretty-printed JSON
 */

require dirname(__DIR__) . '/lib/system.php';

$m = system_metrics();
$h = health_report($m);

$critical = $h['overall'] === 'crit';
http_response_code($critical ? 503 : 200);
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (($_GET['format'] ?? '') === 'text') {
    header('Content-Type: text/plain; charset=utf-8');
    printf(
        "%s %s\n%s\n",
        strtoupper($h['overall'] === 'crit' ? 'CRIT' : $h['overall']),
        $h['headline'],
        $h['note']
    );
    foreach ($h['checks'] as $check) {
        printf(
            "  %-13s %-5s %5.1f%%  %s\n",
            $check['label'],
            strtoupper($check['status']),
            $check['value'],
            $check['detail']
        );
    }
    exit;
}

header('Content-Type: application/json; charset=utf-8');

$payload = [
    'status'     => $h['overall'],            // ok | warn | crit
    'service'    => 'instabox',
    'version'    => APP_VERSION,
    'hostname'   => $m['host']['hostname'],
    'checked_at' => gmdate('c'),
    'uptime_seconds' => (int) round($m['uptime']['seconds']),
    'headline'   => $h['headline'],
    'note'       => $h['note'],
    'checks'     => $h['checks'],
    'issues'     => array_map(fn($c) => $c['label'], $h['issues']),
];

if ($critical) header('Retry-After: 30');

$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
if (isset($_GET['pretty'])) $flags |= JSON_PRETTY_PRINT;

$json = json_encode($payload, $flags);
if ($json === false) {
    http_response_code(500);
    echo '{"status":"crit","error":"encode_failed"}';
    exit;
}

header('Content-Length: ' . strlen($json));
echo $json;
