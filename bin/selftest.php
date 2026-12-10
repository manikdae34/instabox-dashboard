<?php
declare(strict_types=1);

/**
 * Dependency-free sanity checks for the metrics library.
 * Run: php bin/selftest.php
 */

require dirname(__DIR__) . '/public/lib/system.php';

$failures = 0;
$checks   = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $failures, $checks;
    $checks++;
    if ($ok) {
        echo "  ok   $label\n";
        return;
    }
    $failures++;
    echo "  FAIL $label" . ($detail !== '' ? " — $detail" : '') . "\n";
}

echo "Metrics shape\n";

$m = system_metrics();

foreach (['version', 'sampled_at', 'host', 'os', 'protocol', 'uptime', 'load', 'cpu', 'memory', 'disk', 'network'] as $key) {
    check("contains '$key'", array_key_exists($key, $m));
}

check('cpu count >= 1', $m['cpu']['count'] >= 1, (string) $m['cpu']['count']);
check('memory percent 0–100', $m['memory']['percent'] >= 0 && $m['memory']['percent'] <= 100, (string) $m['memory']['percent']);
check('disk percent 0–100', $m['disk']['percent'] >= 0 && $m['disk']['percent'] <= 100, (string) $m['disk']['percent']);
check('load percent 0–100', $m['load']['percent'] >= 0 && $m['load']['percent'] <= 100, (string) $m['load']['percent']);

$public = metrics_public($m);
check('public payload encodes as JSON', json_encode($public) !== false);
check('public payload reports status', isset($public['status']['overall']));
check('public payload has readable sizes', isset($public['memory']['used_human'], $public['disk']['free_human']));

echo "\nFormatters\n";

check('fmt_bytes 1024', fmt_bytes(1024) === '1 KB', fmt_bytes(1024));
check('fmt_bytes unlimited', fmt_bytes(-1) === 'unlimited');
check('fmt_uptime 90061', fmt_uptime(90061) === '1d 1h 1m', fmt_uptime(90061));
check('fmt_uptime minutes only', fmt_uptime(125) === '2m', fmt_uptime(125));
check('metric_tone ok', metric_tone(10) === 'ok');
check('metric_tone warn', metric_tone(80) === 'warn');
check('metric_tone bad', metric_tone(95) === 'bad');

echo "\nHealth states\n";

$ok = $m;
$ok['memory']['percent'] = 10.0;
$ok['disk']['percent']   = 10.0;
$ok['load']['percent']   = 10.0;
check('all green → ok', health_report($ok)['overall'] === 'ok');

$warn = $ok;
$warn['memory']['percent'] = 80.0;
check('80 % memory → warn', health_report($warn)['overall'] === 'warn');

$crit = $ok;
$crit['disk']['percent'] = 95.0;
$report = health_report($crit);
check('95 % disk → crit', $report['overall'] === 'crit');
check('crit lists the issue', in_array('Root storage', array_column($report['issues'], 'label'), true));

echo "\n$checks checks, $failures failure(s)\n";
exit($failures === 0 ? 0 : 1);
