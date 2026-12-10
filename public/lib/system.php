<?php
declare(strict_types=1);

/**
 * Shared metrics layer for instabox.
 *
 * Single source of truth used by the dashboard (index.php), the social card
 * (og.php) and the JSON API (api/metrics.php, api/health.php).
 */

const APP_VERSION = '1.1.0';

/* ------------------------------------------------------------------ helpers */

function read_file_safe(string $path): string {
    if (!is_readable($path)) return '';
    $data = @file_get_contents($path);
    return $data === false ? '' : $data;
}

/** Parse "Key: value" blocks from /proc files (tolerates tab before colon). */
function kv(string $text, string $key): string {
    if (preg_match('/^' . preg_quote($key, '/') . '\s*:\s*(.+)$/m', $text, $m)) {
        return trim($m[1]);
    }
    return '';
}

/** Parse KEY=VALUE file such as /etc/os-release. */
function os_release(string $key): string {
    static $data = null;
    if ($data === null) {
        $data = [];
        foreach (explode("\n", read_file_safe('/etc/os-release')) as $line) {
            if (!str_contains($line, '=')) continue;
            [$k, $v] = explode('=', $line, 2);
            $data[trim($k)] = trim($v, " \t\"'");
        }
    }
    return $data[$key] ?? '';
}

/** Best-effort primary IPv4 of this host. */
function local_ipv4(): string {
    $server = $_SERVER['SERVER_ADDR'] ?? '';
    if (filter_var($server, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && !str_starts_with($server, '127.')) {
        return $server;
    }
    $candidate = null;
    foreach (@file('/proc/net/fib_trie', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        if (preg_match('/\|\s*--\s*(\d{1,3}(?:\.\d{1,3}){3})/', $line, $m)) {
            $candidate = $m[1];
        } elseif ($candidate !== null && str_contains($line, '32 host LOCAL')) {
            if (!str_starts_with($candidate, '127.')) return $candidate;
            $candidate = null;
        }
    }
    return filter_var($server, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? $server : '127.0.0.1';
}

function ini_bytes(string $value): float {
    $value = trim($value);
    if ($value === '' || $value === '-1') return -1;
    $num  = (float) $value;
    $unit = strtolower(substr($value, -1));
    return match ($unit) {
        'g' => $num * 1024 ** 3,
        'm' => $num * 1024 ** 2,
        'k' => $num * 1024,
        default => $num,
    };
}

function fmt_bytes(float $bytes, int $precision = 1): string {
    if ($bytes < 0) return 'unlimited';
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $i = 0;
    while ($bytes >= 1024 && $i < count($units) - 1) {
        $bytes /= 1024;
        $i++;
    }
    return round($bytes, $precision) . ' ' . $units[$i];
}

function fmt_uptime(float $seconds): string {
    $s = (int) $seconds;
    $d = intdiv($s, 86400);
    $h = intdiv($s % 86400, 3600);
    $m = intdiv($s % 3600, 60);
    $parts = [];
    if ($d) $parts[] = $d . 'd';
    if ($h) $parts[] = $h . 'h';
    $parts[] = $m . 'm';
    return implode(' ', $parts);
}

/** ok | warn | bad for a percentage reading. */
function metric_tone(float $percent, float $warn = 75.0, float $crit = 90.0): string {
    return $percent > $crit ? 'bad' : ($percent > $warn ? 'warn' : 'ok');
}

/* ---------------------------------------------------------------- collector */

/**
 * Collect every metric the dashboard exposes.
 * Always returns the full shape, falling back to safe values when /proc is
 * unavailable (containers, restricted hosting).
 */
function system_metrics(): array
{
    $osName    = os_release('PRETTY_NAME') ?: php_uname('s');
    $osVersion = os_release('VERSION_ID');
    $osFamily  = os_release('ID') ?: 'linux';

    $hostname   = gethostname() ?: 'unknown';
    $kernel     = php_uname('r');
    $arch       = php_uname('m');
    $serverSoft = $_SERVER['SERVER_SOFTWARE'] ?? 'nginx';
    $phpVersion = PHP_VERSION;
    $docRoot    = $_SERVER['DOCUMENT_ROOT'] ?? '';

    $uptimeRaw = (float) (explode(' ', read_file_safe('/proc/uptime'))[0] ?? 0);

    $load = function_exists('sys_getloadavg') ? sys_getloadavg() : false;
    if (!$load || count(array_filter($load, fn($v) => $v !== null)) === 0) {
        $load = array_map('floatval', array_slice(explode(' ', read_file_safe('/proc/loadavg')), 0, 3));
    }
    $load = array_values(array_map(fn($v) => (float) $v, array_pad($load ?: [], 3, 0.0)));

    $cpuCount = 0;
    $cpuModel = '';
    foreach (preg_split('/\n\s*\n/', trim(read_file_safe('/proc/cpuinfo'))) as $block) {
        if ($cpuModel === '') {
            $cpuModel = kv($block, 'model name') ?: kv($block, 'Model') ?: kv($block, 'Hardware');
        }
        if (preg_match('/^processor\s*:/m', $block)) $cpuCount++;
    }
    if ($cpuCount === 0) $cpuCount = 1;
    $cpuModel = preg_replace('/\s+/', ' ', $cpuModel) ?: 'Unknown CPU';

    $meminfo   = read_file_safe('/proc/meminfo');
    $memTotal  = (float) filter_var(kv($meminfo, 'MemTotal'), FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION) * 1024;
    $memAvail  = (float) filter_var(kv($meminfo, 'MemAvailable'), FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION) * 1024;
    $memUsed   = max(0, $memTotal - $memAvail);
    $memPct    = $memTotal > 0 ? round($memUsed / $memTotal * 100, 1) : 0.0;
    $swapTotal = (float) filter_var(kv($meminfo, 'SwapTotal'), FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION) * 1024;
    $swapFree  = (float) filter_var(kv($meminfo, 'SwapFree'), FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION) * 1024;

    $diskTotal = (float) @disk_total_space('/');
    $diskFree  = (float) @disk_free_space('/');
    $diskUsed  = max(0, $diskTotal - $diskFree);
    $diskPct   = $diskTotal > 0 ? round($diskUsed / $diskTotal * 100, 1) : 0.0;

    $dataTotal = (float) @disk_total_space('/data');
    $dataFree  = (float) @disk_free_space('/data');
    $hasData   = $dataTotal > 0;

    $loadPct = min(100.0, round(($load[0] / max(1, $cpuCount)) * 100, 1));

    $memLimit = ini_bytes((string) ini_get('memory_limit'));
    $memPeak  = (float) memory_get_peak_usage(true);
    $memNow   = (float) memory_get_usage(true);
    $limitPct = $memLimit > 0 ? min(100.0, round($memPeak / $memLimit * 100, 1)) : 0.0;

    $clientIp = $_SERVER['HTTP_CF_CONNECTING_IP']
        ?? $_SERVER['HTTP_X_FORWARDED_FOR']
        ?? $_SERVER['REMOTE_ADDR']
        ?? 'unknown';
    if (str_contains((string) $clientIp, ',')) $clientIp = trim(explode(',', (string) $clientIp)[0]);

    $serverIp = local_ipv4();
    $proto    = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http');
    $protocol = strtolower(trim(explode(',', (string) $proto)[0]));
    $host     = trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost'))[0]);
    $behindCf = isset($_SERVER['HTTP_CF_RAY']);
    $port     = $_SERVER['SERVER_PORT'] ?? ($protocol === 'https' ? '443' : '80');

    return [
        'version'    => APP_VERSION,
        'sampled_at' => time(),
        'host' => [
            'hostname' => $hostname,
            'kernel'   => $kernel,
            'arch'     => $arch,
            'server'   => $serverSoft,
            'php'      => $phpVersion,
            'sapi'     => PHP_SAPI,
            'docroot'  => $docRoot,
            'timezone' => date_default_timezone_get(),
        ],
        'os' => [
            'name'    => $osName,
            'version' => $osVersion,
            'family'  => $osFamily,
        ],
        'protocol' => [
            'scheme'          => $protocol,
            'host'            => $host,
            'origin'          => ($behindCf ? '127.0.0.1' : $serverIp) . ':' . $port,
            'behind_cloudflare' => $behindCf,
            'cf_ray'          => $_SERVER['HTTP_CF_RAY'] ?? '',
        ],
        'uptime' => [
            'seconds' => $uptimeRaw,
            'human'   => $uptimeRaw > 0 ? fmt_uptime($uptimeRaw) : 'n/a',
        ],
        'load' => [
            '1'       => $load[0],
            '5'       => $load[1],
            '15'      => $load[2],
            'percent' => $loadPct,
        ],
        'cpu' => [
            'count' => $cpuCount,
            'model' => $cpuModel,
        ],
        'memory' => [
            'total'         => $memTotal,
            'available'     => $memAvail,
            'used'          => $memUsed,
            'percent'       => $memPct,
            'swap_total'    => $swapTotal,
            'swap_free'     => $swapFree,
            'swap_used'     => max(0, $swapTotal - $swapFree),
            'limit'         => $memLimit,
            'peak'          => $memPeak,
            'usage'         => $memNow,
            'limit_percent' => $limitPct,
        ],
        'disk' => [
            'total'     => $diskTotal,
            'used'      => $diskUsed,
            'free'      => $diskFree,
            'percent'   => $diskPct,
            'data_total'=> $dataTotal,
            'data_free' => $dataFree,
            'has_data'  => $hasData,
        ],
        'network' => [
            'public_host' => $host,
            'server_ip'   => $serverIp,
            'client_ip'   => $clientIp,
        ],
    ];
}

/* ------------------------------------------------------------------- health */

/**
 * Turn raw percentages into a small status report.
 * Thresholds match the card ribbons: warn 75 %, critical 90 %.
 */
function health_report(array $m): array
{
    $checks = [];

    $checks[] = [
        'id'     => 'memory',
        'label'  => 'Memory',
        'value'  => $m['memory']['percent'],
        'unit'   => 'percent',
        'status' => metric_tone($m['memory']['percent']) === 'bad' ? 'crit'
                  : (metric_tone($m['memory']['percent']) === 'warn' ? 'warn' : 'ok'),
        'detail' => fmt_bytes($m['memory']['used']) . ' of ' . fmt_bytes($m['memory']['total']) . ' used',
    ];

    $checks[] = [
        'id'     => 'disk',
        'label'  => 'Root storage',
        'value'  => $m['disk']['percent'],
        'unit'   => 'percent',
        'status' => metric_tone($m['disk']['percent']) === 'bad' ? 'crit'
                  : (metric_tone($m['disk']['percent']) === 'warn' ? 'warn' : 'ok'),
        'detail' => fmt_bytes($m['disk']['free']) . ' free of ' . fmt_bytes($m['disk']['total']),
    ];

    $checks[] = [
        'id'     => 'load',
        'label'  => 'CPU load',
        'value'  => $m['load']['percent'],
        'unit'   => 'percent',
        'status' => metric_tone($m['load']['percent'], 70.0, 90.0) === 'bad' ? 'crit'
                  : (metric_tone($m['load']['percent'], 70.0, 90.0) === 'warn' ? 'warn' : 'ok'),
        'detail' => number_format($m['load']['1'], 2) . ' on ' . $m['cpu']['count'] . ' vCPU',
    ];

    $crit = array_values(array_filter($checks, fn($c) => $c['status'] === 'crit'));
    $warn = array_values(array_filter($checks, fn($c) => $c['status'] === 'warn'));

    $overall = $crit ? 'crit' : ($warn ? 'warn' : 'ok');

    $affected = array_merge($crit, $warn);
    $names = implode(', ', array_map(fn($c) => $c['label'], $affected));

    $headline = match ($overall) {
        'crit' => 'Critical conditions detected',
        'warn' => 'Some metrics need attention',
        default => 'All systems operational',
    };

    $note = match ($overall) {
        'crit' => $names,
        'warn' => $names,
        default => 'No thresholds crossed',
    };

    return [
        'overall'  => $overall,
        'headline' => $headline,
        'note'     => $note,
        'checks'   => $checks,
        'issues'   => $affected,
    ];
}

/* ------------------------------------------------------------- JSON payload */

/** Public JSON shape shared by /api/metrics and the dashboard's live updates. */
function metrics_public(array $m): array
{
    $health = health_report($m);

    return [
        'ok'         => true,
        'version'    => $m['version'],
        'sampled_at' => $m['sampled_at'],
        'sampled_at_iso' => gmdate('c', $m['sampled_at']),
        'host' => [
            'hostname' => $m['host']['hostname'],
            'kernel'   => $m['host']['kernel'],
            'arch'     => $m['host']['arch'],
            'server'   => $m['host']['server'],
            'php'      => $m['host']['php'],
            'sapi'     => $m['host']['sapi'],
            'os'       => $m['os']['name'],
            'os_version' => $m['os']['version'],
        ],
        'protocol' => [
            'scheme' => $m['protocol']['scheme'],
            'host'   => $m['protocol']['host'],
            'behind_cloudflare' => $m['protocol']['behind_cloudflare'],
        ],
        'uptime' => [
            'seconds' => round($m['uptime']['seconds'], 0),
            'human'   => $m['uptime']['human'],
        ],
        'load' => [
            '1m'      => round($m['load']['1'], 2),
            '5m'      => round($m['load']['5'], 2),
            '15m'     => round($m['load']['15'], 2),
            'percent' => $m['load']['percent'],
            'cpus'    => $m['cpu']['count'],
        ],
        'cpu' => [
            'count' => $m['cpu']['count'],
            'model' => $m['cpu']['model'],
        ],
        'memory' => [
            'total'       => round($m['memory']['total'], 0),
            'used'        => round($m['memory']['used'], 0),
            'available'   => round($m['memory']['available'], 0),
            'percent'     => $m['memory']['percent'],
            'swap_total'  => round($m['memory']['swap_total'], 0),
            'swap_used'   => round($m['memory']['swap_used'], 0),
            'total_human'     => fmt_bytes($m['memory']['total']),
            'used_human'      => fmt_bytes($m['memory']['used']),
            'available_human' => fmt_bytes($m['memory']['available']),
            'swap_total_human'=> fmt_bytes($m['memory']['swap_total']),
            'swap_used_human' => fmt_bytes($m['memory']['swap_used']),
        ],
        'disk' => [
            'total'   => round($m['disk']['total'], 0),
            'used'    => round($m['disk']['used'], 0),
            'free'    => round($m['disk']['free'], 0),
            'percent' => $m['disk']['percent'],
            'data_total' => round($m['disk']['data_total'], 0),
            'data_free'  => round($m['disk']['data_free'], 0),
            'has_data'   => $m['disk']['has_data'],
            'total_human' => fmt_bytes($m['disk']['total']),
            'used_human'  => fmt_bytes($m['disk']['used']),
            'free_human'  => fmt_bytes($m['disk']['free']),
            'data_total_human' => fmt_bytes($m['disk']['data_total']),
            'data_free_human'  => fmt_bytes($m['disk']['data_free']),
        ],
        'network' => [
            'public_host' => $m['network']['public_host'],
            'server_ip'   => $m['network']['server_ip'],
            'client_ip'   => $m['network']['client_ip'],
        ],
        'status' => [
            'overall'  => $health['overall'],
            'headline' => $health['headline'],
            'note'     => $health['note'],
            'checks'   => $health['checks'],
        ],
    ];
}
