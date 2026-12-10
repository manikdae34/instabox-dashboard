<?php
declare(strict_types=1);

/**
 * /api/metrics — live metrics as JSON.
 *
 * Consumers: the dashboard's own auto-refresh, external dashboards, scripts.
 * Never cache: values are sampled per request.
 */

require dirname(__DIR__) . '/lib/system.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$m = system_metrics();
$payload = metrics_public($m);
$payload['now'] = time();

$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
if (isset($_GET['pretty'])) $flags |= JSON_PRETTY_PRINT;

$json = json_encode($payload, $flags);
if ($json === false) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"ok":false,"error":"encode_failed"}';
    exit;
}

header('Content-Length: ' . strlen($json));
echo $json;
