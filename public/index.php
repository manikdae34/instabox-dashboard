<?php
declare(strict_types=1);

require __DIR__ . '/lib/system.php';

$m      = system_metrics();
$health = health_report($m);

/* Convenience aliases keep the markup readable. */
$hostname   = $m['host']['hostname'];
$kernel     = $m['host']['kernel'];
$arch       = $m['host']['arch'];
$serverSoft = $m['host']['server'];
$phpVersion = $m['host']['php'];
$phpSapi    = $m['host']['sapi'];

$osName    = $m['os']['name'];
$osVersion = $m['os']['version'];
$osFamily  = $m['os']['family'];

$uptimeRaw = $m['uptime']['seconds'];
$uptimeStr = $m['uptime']['human'];

$loadAvg = array_map(fn($v) => number_format((float) $v, 2), [$m['load']['1'], $m['load']['5'], $m['load']['15']]);
$loadPct = $m['load']['percent'];

$cpuCount = $m['cpu']['count'];
$cpuModel = $m['cpu']['model'];

$memTotal  = $m['memory']['total'];
$memAvail  = $m['memory']['available'];
$memUsed   = $m['memory']['used'];
$memPct    = $m['memory']['percent'];
$swapTotal = $m['memory']['swap_total'];
$swapUsed  = $m['memory']['swap_used'];
$memLimit  = $m['memory']['limit'];
$memPeak   = $m['memory']['peak'];
$memNow    = $m['memory']['usage'];
$limitPct  = $m['memory']['limit_percent'];

$diskTotal = $m['disk']['total'];
$diskFree  = $m['disk']['free'];
$diskUsed  = $m['disk']['used'];
$diskPct   = $m['disk']['percent'];
$dataTotal = $m['disk']['data_total'];
$dataFree  = $m['disk']['data_free'];
$hasData   = $m['disk']['has_data'];

$clientIp = $m['network']['client_ip'];
$serverIp = $m['network']['server_ip'];
$protocol = $m['protocol']['scheme'];
$host     = $m['protocol']['host'];
$behindCf = $m['protocol']['behind_cloudflare'];
$origin   = $m['protocol']['origin'];
$isHttps  = $protocol === 'https';
$selfUrl  = $protocol . '://' . $host . ($_SERVER['REQUEST_URI'] ?? '/');

$routeText    = $behindCf ? 'Cloudflare edge → tunnel' : ($isHttps ? 'Direct connection · TLS' : 'Direct connection');
$tlsText      = $isHttps ? ($behindCf ? 'Cloudflare edge' : 'Terminated at origin') : 'Not enabled';
$heroServed   = $behindCf
    ? 'served over secure HTTPS through a Cloudflare Tunnel'
    : ($isHttps ? 'served directly over HTTPS' : 'served over plain HTTP');
$deliveryNote = $behindCf
    ? 'Requests terminate at the nearest Cloudflare PoP and travel through an encrypted tunnel — no inbound ports are exposed.'
    : ($isHttps
        ? 'TLS is terminated at this origin. No reverse proxy or tunnel sits in front of the web server.'
        : 'This origin is reachable over plain HTTP. Put it behind HTTPS before exposing it publicly.');

$ogTitle = $hostname . ' · Server Dashboard';
$ogDesc  = sprintf(
    '%s · %s + PHP %s · uptime %s · memory %d%% · storage %d%% — live system overview.',
    $osName, $serverSoft, $phpVersion, $uptimeStr, (int) round($memPct), (int) round($diskPct)
);
$ogImage = $protocol . '://' . $host . '/og.png';
$ogUrl   = $protocol . '://' . $host . '/';

$grade = fn(float $p, float $warn = 75.0, float $crit = 90.0): string => metric_tone($p, $warn, $crit);

$bar = function (float $pct, string $class = '', string $id = ''): void {
    $p = max(0, min(100, $pct));
    echo '<div class="progress"' . ($id !== '' ? ' id="' . htmlspecialchars($id) . '"' : '')
       . '><span class="progress__fill ' . $class . '" style="width:' . $p . '%"></span></div>';
};

$ribbon = fn(string $tone, string $text, string $id = ''): string =>
    '<span class="ribbon ribbon--' . $tone . '"'
    . ($id !== '' ? ' id="' . htmlspecialchars($id) . '"' : '')
    . '>' . htmlspecialchars($text) . '</span>';

$initialJson = json_encode(
    metrics_public($m),
    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<script>
  (function () {
    var d = document.documentElement;
    d.classList.add('is-loading');
    try {
      var q = new URLSearchParams(location.search).get('theme');
      var t = (q === 'dark' || q === 'light') ? q : localStorage.getItem('ib-theme');
      if (t !== 'dark' && t !== 'light') {
        t = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
      }
      d.setAttribute('data-theme', t);
    } catch (e) {
      d.setAttribute('data-theme', 'light');
    }
  })();
</script>
<title><?= htmlspecialchars($hostname) ?> · Server Dashboard</title>
<meta name="color-scheme" content="light dark">
<link rel="manifest" href="/manifest.webmanifest">
<link rel="icon" type="image/png" sizes="32x32" href="/assets/icons/favicon-32.png">
<link rel="apple-touch-icon" href="/assets/icons/apple-touch-icon.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="instabox">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%23c33332'/%3E%3Cg fill='none' stroke='%23fff' stroke-width='4' stroke-linecap='round'%3E%3Crect x='16' y='16' width='32' height='12' rx='3'/%3E%3Crect x='16' y='36' width='32' height='12' rx='3'/%3E%3Cpath d='M23 22h.01M23 42h.01'/%3E%3C/g%3E%3C/svg%3E">
<meta name="description" content="<?= htmlspecialchars($ogDesc) ?>">
<link rel="canonical" href="<?= htmlspecialchars($ogUrl) ?>">

<!-- Open Graph -->
<meta property="og:type" content="website">
<meta property="og:site_name" content="instabox">
<meta property="og:title" content="<?= htmlspecialchars($ogTitle) ?>">
<meta property="og:description" content="<?= htmlspecialchars($ogDesc) ?>">
<meta property="og:url" content="<?= htmlspecialchars($ogUrl) ?>">
<meta property="og:image" content="<?= htmlspecialchars($ogImage) ?>">
<meta property="og:image:type" content="image/png">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="<?= htmlspecialchars($hostname) ?> — live server dashboard">

<!-- Twitter / X -->
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= htmlspecialchars($ogTitle) ?>">
<meta name="twitter:description" content="<?= htmlspecialchars($ogDesc) ?>">
<meta name="twitter:image" content="<?= htmlspecialchars($ogImage) ?>">
<meta name="twitter:image:alt" content="<?= htmlspecialchars($hostname) ?> — live server dashboard">
<meta name="theme-color" id="themeColor" content="#ffffff">
<script>
  (function () {
    var dark = document.documentElement.getAttribute('data-theme') === 'dark';
    var m = document.getElementById('themeColor');
    if (m) m.setAttribute('content', dark ? '#0f1116' : '#ffffff');
  })();
</script>
<meta name="author" content="Md. Manik Sarker">
<link rel="author" href="https://maniksarker.com/">
<link rel="preload" href="/assets/fonts/Montserrat-Variable.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/assets/fonts/OpenSans-Variable.woff2" as="font" type="font/woff2" crossorigin>
<style>
  /* self-hosted variable fonts (SIL OFL, see assets/fonts/OFL-*.txt) */
  @font-face{
    font-family:"Montserrat";font-style:normal;font-weight:100 900;
    font-display:swap;src:url("/assets/fonts/Montserrat-Variable.woff2") format("woff2");
    unicode-range:U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329,
      U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD;
  }
  @font-face{
    font-family:"Open Sans";font-style:normal;font-weight:300 800;
    font-display:swap;src:url("/assets/fonts/OpenSans-Variable.woff2") format("woff2");
    unicode-range:U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329,
      U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD;
  }

  :root{
    --red:#c33332;
    --red-bright:#e51a1b;
    --slate:#2f313a;
    --body:#515151;
    --muted:#999ba3;
    --line:#f2f2f2;
    --line-soft:#f4f4f4;
    --bg:#fafafa;
    --white:#ffffff;
    --green:#3ab54b;
    --amber:#f0a500;
    --radius:5px;
    --shadow:0 12px 30px -14px rgba(47,49,58,.22);
    --head:"Montserrat",-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;
    --text:"Open Sans",-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;

    /* theme-able surfaces */
    --surface:#ffffff;
    --surface-tint:#fffdfd;
    --track:#f4f4f4;
    --ring:#e8c9c9;
    --icon-bg:#fdf1f1;
    --icon-bd:#f7e1e1;
    --chip-bg:#f8f9fb;
    --chip-bd:#ecedf2;
    --code-bg:#fff2f2;
    --code-bd:#f6dede;
    --code-surface:#f7f7f9;
    --code-line:#ededf1;
    --code-fg:#6d7280;
    --ok-bg:#eef8ef;--ok-fg:#2e7d3a;--ok-bd:#d8ecdb;
    --warn-bg:#fdf6e6;--warn-fg:#94670a;--warn-bd:#f5e6c2;
    --bad-bg:#fdecec;--bad-fg:#a32424;--bad-bd:#f6d5d5;
    --neutral-bg:#f5f6f8;--neutral-fg:#757a86;--neutral-bd:#e9ebf0;
    --footer-bg:#2f313a;--footer-fg:#b6bac4;--footer-soft:#7f8595;
    --ghost-bd:#eecfcf;
    --header-shadow:0 14px 30px -24px rgba(15,17,22,.55);
  }

  [data-theme="dark"]{
    color-scheme:dark;
    --red:#e0504c;
    --red-bright:#f2605a;
    --slate:#eef0f5;
    --body:#c2c7d4;
    --muted:#868d9f;
    --line:#242833;
    --line-soft:#1e222b;
    --bg:#0f1116;
    --white:#161922;
    --surface:#161922;
    --surface-tint:#141821;
    --track:#22262f;
    --ring:#3a2426;
    --icon-bg:#241a1c;
    --icon-bd:#3a2426;
    --chip-bg:#1b1f29;
    --chip-bd:#272c38;
    --code-bg:#241a1c;
    --code-bd:#3a2426;
    --code-surface:#1b1f29;
    --code-line:#272c38;
    --code-fg:#a8afc1;
    --ok-bg:#15241a;--ok-fg:#6fce82;--ok-bd:#22392a;
    --warn-bg:#241f12;--warn-fg:#e2b34a;--warn-bd:#3a3120;
    --bad-bg:#241518;--bad-fg:#ef8080;--bad-bd:#3c2226;
    --neutral-bg:#1b1f29;--neutral-fg:#9aa1b2;--neutral-bd:#272c38;
    --footer-bg:#0b0d12;--footer-fg:#9aa0ae;--footer-soft:#6f7686;
    --ghost-bd:#3a2426;
    --shadow:0 18px 40px -20px rgba(0,0,0,.8);
    --header-shadow:0 14px 30px -22px rgba(0,0,0,.9);
  }
  *{box-sizing:border-box}
  html,body{margin:0;padding:0}
  body{
    background:var(--bg);
    color:var(--body);
    font:normal 14px/24px var(--text);
    -webkit-font-smoothing:antialiased;
  }
  a{color:var(--red);text-decoration:none}
  .container{max-width:1140px;margin:0 auto;padding:0 15px}

  /* ================= HEADER ================= */
  .site-header{
    background:var(--white);
    border-bottom:1px solid var(--line);
    position:sticky;top:0;z-index:50;
  }
  .site-header .container{
    display:flex;align-items:center;gap:26px;
    min-height:82px;flex-wrap:wrap;padding-top:10px;padding-bottom:10px;
  }
  .brand{display:flex;align-items:center;gap:12px;text-decoration:none}
  .brand__mark{
    width:46px;height:46px;border-radius:50%;
    display:grid;place-items:center;flex:0 0 auto;
    background:linear-gradient(140deg,var(--red-bright),var(--red));
    box-shadow:0 6px 16px -6px rgba(195,51,50,.65);
  }
  .brand__mark svg{width:23px;height:23px;stroke:#fff;fill:none;stroke-width:1.9;stroke-linecap:round;stroke-linejoin:round}
  .brand__name{
    font-family:var(--head);font-weight:800;font-size:1.42rem;line-height:1;
    color:var(--slate);letter-spacing:-.01em;
  }
  .brand__name span{color:var(--red)}
  .brand__tag{
    display:block;font-family:var(--head);font-size:.62rem;font-weight:600;
    letter-spacing:.19em;text-transform:uppercase;color:var(--muted);
    margin-top:6px;
  }

  .nav{display:flex;align-items:center;gap:26px;margin-left:14px}
  .nav a{
    font-family:var(--head);font-size:.7rem;font-weight:600;
    letter-spacing:.13em;text-transform:uppercase;color:var(--slate);
    padding:4px 0;border-bottom:2px solid transparent;
    transition:color .18s,border-color .18s;
  }
  .nav a:hover,.nav a.is-active{color:var(--red);border-bottom-color:var(--red)}

  .header-actions{margin-left:auto;display:flex;align-items:center;gap:14px;flex-wrap:wrap}
  .status-pill{
    display:inline-flex;align-items:center;gap:8px;
    font-family:var(--head);font-size:.64rem;font-weight:700;
    letter-spacing:.14em;text-transform:uppercase;
    color:#2e7d3a;background:#eef8ef;
    border:1px solid #d8ecdb;border-radius:999px;
    padding:7px 14px;
  }
  .status-pill i{
    width:7px;height:7px;border-radius:50%;background:var(--green);
    box-shadow:0 0 0 3px rgba(58,181,75,.18);display:block;
    animation:pulse 2.4s ease-out infinite;
  }
  @keyframes pulse{0%,100%{box-shadow:0 0 0 3px rgba(58,181,75,.18)}50%{box-shadow:0 0 0 6px rgba(58,181,75,.05)}}

  .btn{
    font-family:var(--head);font-size:.66rem;font-weight:700;
    letter-spacing:.14em;text-transform:uppercase;
    border-radius:var(--radius);border:1px solid transparent;
    padding:10px 20px;cursor:pointer;display:inline-block;
    transition:background .18s,color .18s,border-color .18s,transform .18s;
  }
  .btn--ghost{color:var(--red);border-color:#eecfcf;background:#fff}
  .btn--ghost:hover{background:var(--red);border-color:var(--red);color:#fff}
  .btn--solid{background:var(--red);color:#fff;border-color:var(--red)}
  .btn--solid:hover{background:var(--red-bright);border-color:var(--red-bright);transform:translateY(-1px)}

  /* ================= HERO ================= */
  .hero{
    background:linear-gradient(180deg,#ffffff 0%,#fffdfd 58%,var(--bg) 100%);
    border-bottom:1px solid var(--line);
    padding:clamp(34px,5vw,62px) 0 clamp(70px,6vw,86px);
    text-align:center;
  }
  .hero__eyebrow{
    display:inline-flex;align-items:center;gap:9px;
    font-family:var(--head);font-size:.63rem;font-weight:700;
    letter-spacing:.22em;text-transform:uppercase;color:var(--red);
    margin-bottom:16px;
  }
  .hero__eyebrow::before,.hero__eyebrow::after{
    content:"";width:26px;height:1px;background:#e8c9c9;display:block;
  }
  .hero h1{
    font-family:var(--head);font-weight:700;
    font-size:clamp(1.75rem,4.2vw,2.6rem);
    line-height:1.22;letter-spacing:.01em;text-transform:uppercase;
    color:var(--slate);margin:0 0 14px;
  }
  .hero p{
    margin:0 auto;max-width:640px;
    font-size:1rem;line-height:1.7;color:var(--body);
  }
  .hero p code{
    font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;
    font-size:.85em;background:#fff2f2;color:var(--red);
    border:1px solid #f6dede;border-radius:4px;padding:2px 7px;
  }

  /* floating quick-info bar (mirrors theme search bar) */
  .quickbar-wrap{margin-top:-42px;position:relative;z-index:5}
  .quickbar{
    background:var(--white);border:1px solid var(--line);
    border-radius:var(--radius);box-shadow:var(--shadow);
    display:grid;grid-template-columns:1.18fr .85fr 1fr .82fr auto;
    overflow:hidden;
  }
  .quickbar__field{padding:20px 24px;border-right:1px solid var(--line-soft);min-width:0}
  .quickbar__field:last-of-type{border-right:0}
  .quickbar__k{
    font-family:var(--head);font-size:.6rem;font-weight:700;
    letter-spacing:.17em;text-transform:uppercase;color:var(--muted);
    margin-bottom:6px;
  }
  .quickbar__v{
    font-family:var(--head);font-size:.95rem;font-weight:600;color:var(--slate);
    white-space:nowrap;overflow:hidden;text-overflow:ellipsis;
  }
  .quickbar__v small{
    display:block;font-family:var(--text);font-weight:400;font-size:.72rem;
    color:var(--muted);letter-spacing:0;text-transform:none;margin-top:2px;
  }
  .quickbar__action{display:flex;align-items:center;padding:12px}

  /* ================= SECTIONS ================= */
  .section{padding:clamp(38px,5vw,58px) 0 0}
  .section__head{margin-bottom:30px}
  .section__head--center{text-align:center}
  .section__eyebrow{
    font-family:var(--head);font-size:.62rem;font-weight:700;
    letter-spacing:.2em;text-transform:uppercase;color:var(--red);
    margin-bottom:8px;display:block;
  }
  .section__title{
    font-family:var(--head);font-weight:700;text-transform:uppercase;
    font-size:clamp(1.1rem,2.4vw,1.42rem);letter-spacing:.02em;
    color:var(--slate);margin:0 0 8px;
  }
  .section__sub{margin:0;color:var(--muted);font-size:.88rem}

  .grid{display:grid;grid-template-columns:repeat(12,1fr);gap:30px;align-items:stretch}
  .col-3{grid-column:span 3}
  .col-4{grid-column:span 4}
  .col-6{grid-column:span 6}
  .col-8{grid-column:span 8}
  .col-12{grid-column:span 12}

  /* ================= CARD ================= */
  .card{
    position:relative;background:var(--white);
    border:1px solid var(--line);border-radius:var(--radius);
    padding:26px 26px 24px;height:100%;
    display:flex;flex-direction:column;
    transition:border-color .2s,box-shadow .2s,transform .2s;
  }
  .card:hover{
    border-color:#eadede;box-shadow:0 18px 34px -20px rgba(47,49,58,.3);
    transform:translateY(-2px);
  }
  [data-theme="dark"] .card:hover{
    border-color:#33242a;
    box-shadow:0 18px 40px -22px rgba(0,0,0,.85);
  }
  @media print{.to-top,.preloader{display:none!important}}
  .card__top{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:16px}
  .card__icon{
    width:42px;height:42px;border-radius:50%;
    background:#fdf1f1;border:1px solid #f7e1e1;
    display:grid;place-items:center;flex:0 0 auto;
  }
  .card__icon svg{width:19px;height:19px;stroke:var(--red);fill:none;stroke-width:1.9;stroke-linecap:round;stroke-linejoin:round}
  .card__label{
    font-family:var(--head);font-size:.62rem;font-weight:700;
    letter-spacing:.18em;text-transform:uppercase;color:var(--muted);
    margin:0 0 8px;
  }

  .ribbon{
    font-family:var(--head);font-size:.55rem;font-weight:700;
    letter-spacing:.12em;text-transform:uppercase;
    padding:4px 10px;border-radius:999px;white-space:nowrap;
  }
  .ribbon--ok{background:#eef8ef;color:#2e7d3a;border:1px solid #d8ecdb}
  .ribbon--warn{background:#fdf6e6;color:#94670a;border:1px solid #f5e6c2}
  .ribbon--bad{background:#fdecec;color:#a32424;border:1px solid #f6d5d5}
  .ribbon--neutral{background:#f5f6f8;color:#757a86;border:1px solid #e9ebf0}

  .card__value{
    font-family:var(--head);font-weight:700;color:var(--slate);
    font-size:1.72rem;line-height:1.2;letter-spacing:-.01em;
    margin:0 0 6px;word-break:break-word;
  }
  .card__value--sm{font-size:1.02rem;font-weight:600;line-height:1.5}
  .card__value .unit{
    font-family:var(--text);font-size:.5em;font-weight:400;
    color:var(--muted);letter-spacing:0;
  }
  .card__meta{color:var(--muted);font-size:.81rem;line-height:1.65;margin:0}
  .card__meta code{
    font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;
    font-size:.92em;color:#6d7280;background:#f7f7f9;
    border:1px solid #ededf1;border-radius:3px;padding:1px 5px;
  }

  .progress{height:6px;border-radius:999px;background:var(--line-soft);margin-top:18px;overflow:hidden}
  .progress__fill{
    display:block;height:100%;border-radius:999px;
    background:linear-gradient(90deg,var(--red),var(--red-bright));
    transition:width .7s cubic-bezier(.2,.8,.3,1);
  }
  .progress__fill.ok{background:linear-gradient(90deg,#2f9e44,var(--green))}
  .progress__fill.warn{background:linear-gradient(90deg,#d99400,var(--amber))}
  .progress__fill.bad{background:linear-gradient(90deg,#b02525,#e01b1b)}

  /* detail rows */
  .rows{margin-top:14px}
  .row{
    display:flex;align-items:baseline;justify-content:space-between;gap:16px;
    padding:10px 0;border-bottom:1px solid var(--line-soft);
  }
  .row:last-child{border-bottom:0;padding-bottom:0}
  .row__k{color:var(--muted);font-size:.8rem;white-space:nowrap}
  .row__v{
    font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;
    font-size:.78rem;color:var(--slate);text-align:right;word-break:break-all;
  }

  .chips{display:flex;flex-wrap:wrap;gap:8px;margin-top:2px}
  .chip{
    font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;
    font-size:.73rem;color:var(--slate);
    background:#f8f9fb;border:1px solid #ecedf2;
    border-radius:4px;padding:6px 10px;
  }
  .chip b{color:var(--red);font-weight:600}

  .divider{height:1px;background:var(--line);margin:clamp(40px,5vw,60px) 0 0}

  /* ================= FOOTER ================= */
  .site-footer{
    background:var(--slate);color:#b6bac4;
    margin-top:clamp(46px,6vw,70px);
    padding:34px 0 30px;font-size:.8rem;
  }
  .site-footer .container{
    display:flex;flex-wrap:wrap;align-items:center;
    justify-content:space-between;gap:16px;
  }
  .site-footer b{color:#fff;font-family:var(--head);font-weight:600;letter-spacing:.04em}
  .site-footer code{
    font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;
    font-size:.9em;color:#e9b9b9;
  }
  .site-footer a{color:#e9b9b9}
  .site-footer a:hover{color:#fff}
  .footer-links{display:flex;gap:20px;flex-wrap:wrap}

  .credit{
    display:flex;align-items:center;
    padding-left:16px;border-left:2px solid var(--red);
    margin-left:auto;
  }
  .credit__label{
    display:block;margin-bottom:3px;
    font-family:var(--head);font-size:.57rem;font-weight:700;
    letter-spacing:.18em;text-transform:uppercase;color:#7f8595;
  }
  .credit__link{
    display:inline-flex;align-items:center;gap:7px;
    font-family:var(--head);font-weight:600;font-size:.95rem;
    letter-spacing:.01em;color:#fff;
  }
  .credit__link:hover{color:#f0c9c9}
  .credit__link svg{
    width:14px;height:14px;stroke:currentColor;fill:none;
    stroke-width:2;stroke-linecap:round;stroke-linejoin:round;
    opacity:.8;transition:transform .18s;
  }
  .credit__link:hover svg{transform:translate(2px,-2px)}

  /* ================= RESPONSIVE ================= */
  @media (max-width:1024px){
    .nav{display:none}
    .quickbar{grid-template-columns:repeat(2,1fr) auto}
    .quickbar__field:nth-child(2){border-right:0}
    .quickbar__field:nth-child(3),
    .quickbar__field:nth-child(4){border-top:1px solid var(--line-soft)}
    .col-3,.col-4{grid-column:span 6}
    .col-8,.col-6{grid-column:span 12}
  }
  @media (max-width:680px){
    .site-header .container{min-height:auto;gap:14px}
    .header-actions{margin-left:0;width:100%}
    .header-actions .btn{flex:1;text-align:center}
    .hero{padding-top:30px;padding-bottom:56px}
    .quickbar-wrap{margin-top:-32px}
    .quickbar{grid-template-columns:1fr}
    .quickbar__field{border-right:0;border-top:1px solid var(--line-soft);padding:16px 20px}
    .quickbar__field:first-child{border-top:0}
    .quickbar__action{padding:0 20px 16px}
    .quickbar__action .btn{width:100%;text-align:center}
    .grid{gap:20px}
    .col-3,.col-4,.col-6,.col-8,.col-12{grid-column:span 12}
    .card{padding:22px 20px}
    .site-footer .container{flex-direction:column;align-items:flex-start}
    .credit{margin-left:0}
  }
  @media (prefers-reduced-motion:reduce){*{transition:none!important;animation:none!important}}
  @media print{
    body{background:#fff}
    .site-header,.site-footer,.header-actions{display:none}
    .card{box-shadow:none;break-inside:avoid}
  }

  /* ================= THEME-AWARE SURFACES ================= */
  html{scroll-behavior:smooth}
  @media (prefers-reduced-motion:reduce){ html{scroll-behavior:auto} }

  body{background:var(--bg)}
  [data-theme="dark"] body{
    background:
      radial-gradient(900px 600px at 8% -10%, rgba(224,80,76,.10), transparent 60%),
      radial-gradient(900px 520px at 100% 0%, rgba(242,96,90,.07), transparent 55%),
      var(--bg);
    background-attachment:fixed;
  }
  .site-header,.quickbar,.card{background:var(--surface)}
  .hero{background:linear-gradient(180deg,var(--surface) 0%,var(--surface-tint) 58%,var(--bg) 100%)}
  .hero p code{background:var(--code-bg);border-color:var(--code-bd)}
  .hero__eyebrow::before,.hero__eyebrow::after{background:var(--ring)}
  .card__icon{background:var(--icon-bg);border-color:var(--icon-bd)}
  .chip{background:var(--chip-bg);border-color:var(--chip-bd)}
  .card__meta code{background:var(--code-surface);border-color:var(--code-line);color:var(--code-fg)}
  .progress{background:var(--track)}
  .ribbon--ok{background:var(--ok-bg);color:var(--ok-fg);border-color:var(--ok-bd)}
  .ribbon--warn{background:var(--warn-bg);color:var(--warn-fg);border-color:var(--warn-bd)}
  .ribbon--bad{background:var(--bad-bg);color:var(--bad-fg);border-color:var(--bad-bd)}
  .ribbon--neutral{background:var(--neutral-bg);color:var(--neutral-fg);border-color:var(--neutral-bd)}
  .status-pill{background:var(--ok-bg);color:var(--ok-fg);border-color:var(--ok-bd)}
  .btn--ghost{background:var(--surface);border-color:var(--ghost-bd)}
  .btn--ghost:hover{background:var(--red);border-color:var(--red);color:#fff}
  .site-footer{background:var(--footer-bg);color:var(--footer-fg)}
  .credit__label{color:var(--footer-soft)}
  .credit__link:hover{color:#f0c9c9}
  .section{scroll-margin-top:104px}
  .site-header{transition:box-shadow .2s ease,background-color .25s ease}
  .site-header.is-scrolled{box-shadow:var(--header-shadow)}

  /* smooth palette swap (class is added only while toggling) */
  html.theme-anim *,
  html.theme-anim *::before,
  html.theme-anim *::after{
    transition:background-color .3s ease, color .3s ease, border-color .3s ease,
               box-shadow .3s ease, fill .3s ease, stroke .3s ease !important;
  }

  /* ================= THEME TOGGLE ================= */
  .theme-toggle{
    width:40px;height:40px;border-radius:50%;
    display:grid;place-items:center;flex:0 0 auto;
    background:var(--surface);border:1px solid var(--line);
    color:var(--slate);cursor:pointer;padding:0;
    transition:border-color .18s,color .18s,background .18s,transform .18s;
  }
  .theme-toggle:hover{border-color:var(--red);color:var(--red);transform:rotate(-12deg)}
  .theme-toggle:focus-visible{outline:2px solid var(--red);outline-offset:3px}
  .theme-toggle svg{
    width:18px;height:18px;stroke:currentColor;fill:none;
    stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;
  }
  .theme-toggle .icon-moon{display:none}
  [data-theme="dark"] .theme-toggle .icon-sun{display:none}
  [data-theme="dark"] .theme-toggle .icon-moon{display:block}

  /* ================= PRELOADER ================= */
  .preloader{
    position:fixed;inset:0;z-index:9999;
    display:flex;align-items:center;justify-content:center;
    background:var(--surface);
    transition:opacity .45s ease, visibility .45s ease;
  }
  html.is-loading{overflow:hidden}
  .preloader.is-hidden{opacity:0;visibility:hidden;pointer-events:none}
  .preloader__inner{display:flex;flex-direction:column;align-items:center;gap:18px;text-align:center;padding:24px}
  .preloader__mark{
    position:relative;width:74px;height:74px;border-radius:50%;
    display:grid;place-items:center;
    background:linear-gradient(140deg,var(--red-bright),var(--red));
    box-shadow:0 16px 34px -14px rgba(195,51,50,.7);
  }
  .preloader__mark svg{width:32px;height:32px;stroke:#fff;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
  .preloader__mark::before{
    content:"";position:absolute;inset:-11px;border-radius:50%;
    border:2px solid rgba(195,51,50,.18);border-top-color:var(--red);
    animation:spin 1s linear infinite;
  }
  .preloader__brand{font-family:var(--head);font-weight:800;font-size:1.24rem;letter-spacing:-.01em;color:var(--slate)}
  .preloader__brand span{color:var(--red)}
  .preloader__bar{width:190px;height:4px;border-radius:999px;background:var(--track);overflow:hidden}
  .preloader__bar span{
    display:block;height:100%;width:42%;border-radius:999px;
    background:linear-gradient(90deg,var(--red),var(--red-bright));
    animation:loadbar 1.15s ease-in-out infinite;
  }
  .preloader__text{
    font-family:var(--head);font-size:.6rem;font-weight:700;
    letter-spacing:.22em;text-transform:uppercase;color:var(--muted);
  }
  @keyframes spin{to{transform:rotate(360deg)}}
  @keyframes loadbar{0%{transform:translateX(-110%)}100%{transform:translateX(310%)}}

  /* gentle entrance once loaded */
  body.is-loaded .card{animation:rise .5s cubic-bezier(.2,.8,.3,1) backwards}
  body.is-loaded .grid .col-4:nth-child(2) .card,
  body.is-loaded .grid .col-6:nth-child(2) .card{animation-delay:.06s}
  body.is-loaded .grid .col-4:nth-child(3) .card{animation-delay:.12s}
  body.is-loaded .grid .col-4:nth-child(4) .card{animation-delay:.18s}
  @keyframes rise{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}

  /* ================= BACK TO TOP ================= */
  .to-top{
    position:fixed;right:clamp(16px,3vw,30px);bottom:clamp(16px,3vw,30px);
    width:52px;height:52px;border-radius:50%;padding:0;
    display:grid;place-items:center;cursor:pointer;
    background:var(--surface);border:1px solid var(--line);color:var(--slate);
    box-shadow:0 16px 32px -18px rgba(15,17,22,.55);
    opacity:0;visibility:hidden;transform:translateY(14px);
    transition:opacity .25s ease,transform .25s ease,visibility .25s,
               border-color .2s,color .2s,background .2s;
    z-index:60;
  }
  .to-top.is-visible{opacity:1;visibility:visible;transform:none}
  .to-top:hover{border-color:var(--red);color:var(--red)}
  .to-top:focus-visible{outline:2px solid var(--red);outline-offset:3px}
  .to-top__ring{position:absolute;inset:0;width:100%;height:100%;transform:rotate(-90deg);pointer-events:none}
  .to-top__track{fill:none;stroke:var(--line);stroke-width:3}
  .to-top__progress{
    fill:none;stroke:var(--red);stroke-width:3;stroke-linecap:round;
    stroke-dasharray:119.4;stroke-dashoffset:119.4;
    transition:stroke-dashoffset .12s linear;
  }
  .to-top__arrow{
    width:20px;height:20px;stroke:currentColor;fill:none;
    stroke-width:2;stroke-linecap:round;stroke-linejoin:round;
    position:relative;z-index:1;transition:transform .18s;
  }
  .to-top:hover .to-top__arrow{transform:translateY(-2px)}

  /* ================= PWA ================= */
  [hidden]{display:none!important}
  .install-btn{display:inline-flex;align-items:center;gap:8px}
  .install-btn svg{width:14px;height:14px;stroke:currentColor;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
  .status-pill.is-offline{background:var(--bad-bg);color:var(--bad-fg);border-color:var(--bad-bd)}
  .status-pill.is-offline i{background:#e01b1b;box-shadow:0 0 0 3px rgba(224,27,27,.16);animation:none}

  .toast{
    position:fixed;left:50%;bottom:26px;z-index:10000;
    display:flex;align-items:center;gap:14px;
    max-width:calc(100% - 32px);
    padding:12px 16px;border-radius:8px;
    background:var(--slate);color:var(--surface);
    font-size:.8rem;font-weight:600;line-height:1.4;
    box-shadow:0 20px 40px -20px rgba(0,0,0,.6);
    opacity:0;visibility:hidden;transform:translate(-50%,18px);
    transition:opacity .25s ease,transform .25s ease,visibility .25s;
  }
  .toast.is-visible{opacity:1;visibility:visible;transform:translate(-50%,0)}
  .toast__action{
    flex:0 0 auto;cursor:pointer;
    font-family:var(--head);font-size:.62rem;font-weight:700;
    letter-spacing:.12em;text-transform:uppercase;
    color:var(--surface);background:transparent;
    border:1px solid currentColor;border-radius:4px;
    padding:6px 10px;opacity:.85;
  }
  .toast__action:hover{opacity:1;background:rgba(255,255,255,.08)}

  @media (prefers-reduced-motion:reduce){
    .spark-wrap{transition:none}
    .preloader__mark::before,.preloader__bar span{animation:none}
    .preloader__bar span{width:100%}
    body.is-loaded .card{animation:none}
    .theme-toggle:hover{transform:none}
    .hero__health-dot,.live-toggle__dot{animation:none}
  }
  @media (max-width:680px){
    .to-top{width:46px;height:46px}
    .theme-toggle{order:-1}
  }

  /* ================= SKIP LINK / A11Y ================= */
  .skip-link{
    position:fixed;top:10px;left:10px;z-index:10001;
    transform:translateY(-180%);
    background:var(--red);color:#fff;text-decoration:none;
    font-family:var(--head);font-size:.72rem;font-weight:700;
    letter-spacing:.12em;text-transform:uppercase;
    padding:11px 18px;border-radius:5px;
    transition:transform .18s ease;
  }
  .skip-link:focus{transform:none}
  .visually-hidden{
    position:absolute!important;width:1px;height:1px;padding:0;margin:-1px;
    overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap;border:0;
  }
  :where(a,button,[tabindex]):focus-visible{
    outline:2px solid var(--red);outline-offset:3px;border-radius:3px;
  }

  /* ================= HERO HEALTH ================= */
  .hero__health{
    display:inline-flex;align-items:center;gap:10px;margin-top:22px;
    padding:9px 16px;border:1px solid var(--ok-bd);background:var(--ok-bg);
    border-radius:999px;font-size:.76rem;font-weight:600;color:var(--ok-fg);
    max-width:100%;flex-wrap:wrap;justify-content:center;
    transition:background .25s,border-color .25s,color .25s;
  }
  .hero__health-dot{
    width:8px;height:8px;border-radius:50%;background:currentColor;flex:0 0 auto;
    box-shadow:0 0 0 4px rgba(58,181,75,.16);
    animation:pulse 2.4s ease-in-out infinite;
  }
  .hero__health-divider{width:1px;height:12px;background:currentColor;opacity:.28}
  .hero__health-note{font-weight:400;opacity:.85}
  .hero__health[data-status="warn"]{border-color:var(--warn-bd);background:var(--warn-bg);color:var(--warn-fg)}
  .hero__health[data-status="warn"] .hero__health-dot{box-shadow:0 0 0 4px rgba(148,103,10,.14)}
  .hero__health[data-status="crit"]{border-color:var(--bad-bd);background:var(--bad-bg);color:var(--bad-fg)}
  .hero__health[data-status="crit"] .hero__health-dot{box-shadow:0 0 0 4px rgba(163,36,36,.16);animation-duration:1.2s}
  @keyframes pulse{0%,100%{opacity:1;transform:scale(1)}50%{opacity:.55;transform:scale(.82)}}

  /* ================= LIVE CONTROL ================= */
  .quickbar__action{display:flex;align-items:center;gap:14px;padding:12px 16px}
  .live{display:flex;flex-direction:column;align-items:flex-start;gap:2px;min-width:0}
  .live-toggle{
    display:inline-flex;align-items:center;gap:7px;border:0;background:transparent;padding:0;
    font-family:var(--head);font-size:.72rem;font-weight:700;letter-spacing:.14em;
    text-transform:uppercase;color:var(--ok-fg);cursor:pointer;
  }
  .live-toggle__dot{
    width:8px;height:8px;border-radius:50%;background:currentColor;
    box-shadow:0 0 0 3px rgba(58,181,75,.18);
    animation:pulse 2.4s ease-in-out infinite;
  }
  .live-toggle[aria-pressed="false"]{color:var(--muted)}
  .live-toggle[aria-pressed="false"] .live-toggle__dot{animation:none;box-shadow:none;opacity:.55}
  .live-toggle.is-error{color:var(--bad-fg)}
  .live-toggle.is-error .live-toggle__dot{animation-duration:1s}
  .live-updated{font-size:.64rem;color:var(--muted);white-space:nowrap;letter-spacing:.01em}
  .refresh-btn{display:inline-flex;align-items:center;gap:8px;white-space:nowrap}
  .refresh-btn__icon{
    width:13px;height:13px;stroke:currentColor;fill:none;
    stroke-width:2;stroke-linecap:round;stroke-linejoin:round;
  }
  .refresh-btn.is-busy .refresh-btn__icon{animation:spin .7s linear infinite}

  /* ================= COPY BUTTON ================= */
  .qv{display:inline-flex;align-items:center;gap:8px;max-width:100%;min-width:0}
  .qv__text{overflow:hidden;text-overflow:ellipsis}
  .copy-btn{
    flex:0 0 auto;display:inline-grid;place-items:center;width:22px;height:22px;padding:0;
    border:1px solid transparent;border-radius:4px;background:transparent;color:var(--muted);
    cursor:pointer;opacity:0;
    transition:opacity .15s,color .15s,border-color .15s,background .15s;
  }
  .copy-btn svg{width:12px;height:12px;stroke:currentColor;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
  .qv:hover .copy-btn,.copy-btn:focus-visible{opacity:1}
  .copy-btn:hover{color:var(--red);border-color:var(--ring);background:var(--icon-bg)}
  .copy-btn.is-copied{color:var(--ok-fg);opacity:1}
  @media (hover:none){.copy-btn{opacity:.7}}

  /* ================= SPARKLINES ================= */
  .spark-wrap{height:0;margin:0;opacity:0;overflow:hidden;
    transition:height .35s ease,margin .35s ease,opacity .45s ease}
  .spark-wrap.is-live{height:36px;margin:14px 0 12px;opacity:1}
  .spark{width:100%;height:100%;display:block;overflow:visible}
  .spark__line{
    fill:none;stroke:var(--red);stroke-width:1.6;stroke-linecap:round;stroke-linejoin:round;
    vector-effect:non-scaling-stroke;
  }
  .spark__area{fill:rgba(195,51,50,.10);stroke:none}
  .spark[data-tone="warn"] .spark__line{stroke:#e0a106}
  .spark[data-tone="warn"] .spark__area{fill:rgba(224,161,6,.12)}
  .spark[data-tone="bad"] .spark__line{stroke:#e01b1b}
  .spark[data-tone="bad"] .spark__area{fill:rgba(224,27,27,.13)}

  @keyframes valueflash{0%{color:var(--red)}100%{color:inherit}}
  .is-updated{animation:valueflash .9s ease-out}

  /* ================= MISC ================= */
  .inline-link{color:var(--red);text-decoration:none;border-bottom:1px solid transparent}
  .inline-link:hover{border-bottom-color:currentColor}
  .footer-version{opacity:.75}
  .kbd-hint{opacity:.8;white-space:nowrap}
  kbd{
    font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:.68em;
    background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.18);border-bottom-width:2px;
    border-radius:3px;padding:1px 5px;margin:0 2px;color:inherit;
  }

  @media (max-width:680px){
    .quickbar__action{flex-direction:column;align-items:stretch;gap:12px;padding:14px 20px 18px}
    .live{flex-direction:row;align-items:center;justify-content:space-between;gap:10px}
    .quickbar__action .btn{width:100%;text-align:center}
    .live-updated{font-size:.68rem}
    .hero__health{border-radius:12px;text-align:center;line-height:1.5}
    .hero__health-divider{display:none}
    .spark-wrap.is-live{height:32px}
  }
</style>
</head>
<body>

<a class="skip-link" href="#main">Skip to dashboard</a>

<!-- ============ PRELOADER ============ -->
<div class="preloader" id="preloader" role="status" aria-live="polite" aria-label="Loading server dashboard">
  <div class="preloader__inner">
    <span class="preloader__mark" aria-hidden="true">
      <svg viewBox="0 0 24 24">
        <rect x="3" y="3.5" width="18" height="7" rx="2"/>
        <rect x="3" y="13.5" width="18" height="7" rx="2"/>
        <path d="M7 7h.01M7 17h.01"/>
      </svg>
    </span>
    <span class="preloader__brand">insta<span>box</span></span>
    <span class="preloader__bar" aria-hidden="true"><span></span></span>
    <span class="preloader__text">Loading dashboard</span>
  </div>
</div>
<noscript><style>.preloader{display:none!important}html.is-loading{overflow:auto}</style></noscript>

<!-- ============ HEADER ============ -->
<header class="site-header">
  <div class="container">
    <a class="brand" href="/">
      <span class="brand__mark" aria-hidden="true">
        <svg viewBox="0 0 24 24">
          <rect x="3" y="3.5" width="18" height="7" rx="2"/>
          <rect x="3" y="13.5" width="18" height="7" rx="2"/>
          <path d="M7 7h.01M7 17h.01"/>
        </svg>
      </span>
      <span>
        <span class="brand__name">insta<span>box</span></span>
        <span class="brand__tag">Server Dashboard</span>
      </span>
    </a>

    <nav class="nav" aria-label="Sections">
      <a href="#overview" class="is-active">Overview</a>
      <a href="#infrastructure">Infrastructure</a>
      <a href="#network">Network</a>
    </nav>

    <div class="header-actions">
      <button class="btn btn--ghost install-btn" id="installBtn" type="button" hidden>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12"/><path d="M7 10l5 5 5-5"/><path d="M4 21h16"/></svg>
        Install app
      </button>
      <button class="theme-toggle" id="themeToggle" type="button" aria-label="Switch theme" title="Switch theme">
        <svg class="icon-sun" viewBox="0 0 24 24" aria-hidden="true">
          <circle cx="12" cy="12" r="4"/>
          <path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>
        </svg>
        <svg class="icon-moon" viewBox="0 0 24 24" aria-hidden="true">
          <path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z"/>
        </svg>
      </button>
      <span class="status-pill" id="statusPill"><i></i><span id="statusText">Online</span></span>
    </div>
  </div>
</header>

<!-- ============ HERO ============ -->
<section class="hero">
  <div class="container">
    <span class="hero__eyebrow">Live system report</span>
    <h1>Server Dashboard</h1>
    <p>Real-time health and configuration for <code><?= htmlspecialchars($hostname) ?></code>, <?= $heroServed ?>.</p>

    <div class="hero__health" id="healthSummary" data-status="<?= htmlspecialchars($health['overall']) ?>" role="status" aria-live="polite">
      <span class="hero__health-dot" aria-hidden="true"></span>
      <span class="hero__health-text" id="healthHeadline"><?= htmlspecialchars($health['headline']) ?></span>
      <span class="hero__health-divider" aria-hidden="true"></span>
      <span class="hero__health-note" id="healthNote"><?= htmlspecialchars($health['note']) ?></span>
    </div>
  </div>
</section>

<div class="container quickbar-wrap">
  <div class="quickbar">
    <div class="quickbar__field">
      <div class="quickbar__k">Hostname</div>
      <div class="quickbar__v">
        <span class="qv">
          <span class="qv__text"><?= htmlspecialchars($hostname) ?></span>
          <button class="copy-btn" type="button" data-copy="<?= htmlspecialchars($hostname) ?>" aria-label="Copy hostname" title="Copy hostname">
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 012-2h10"/></svg>
          </button>
        </span>
        <small><?= htmlspecialchars($osName) ?></small>
      </div>
    </div>
    <div class="quickbar__field">
      <div class="quickbar__k">Uptime</div>
      <div class="quickbar__v"><span id="qv-uptime"><?= htmlspecialchars($uptimeStr) ?></span><small id="clock"><?= date('H:i:s') ?> UTC</small></div>
    </div>
    <div class="quickbar__field">
      <div class="quickbar__k">Server IP</div>
      <div class="quickbar__v">
        <span class="qv">
          <span class="qv__text"><?= htmlspecialchars($serverIp) ?></span>
          <button class="copy-btn" type="button" data-copy="<?= htmlspecialchars($serverIp) ?>" aria-label="Copy server IP" title="Copy server IP">
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 012-2h10"/></svg>
          </button>
        </span>
        <small>kernel <?= htmlspecialchars($kernel) ?></small>
      </div>
    </div>
    <div class="quickbar__field">
      <div class="quickbar__k">Runtime</div>
      <div class="quickbar__v">PHP <?= htmlspecialchars($phpVersion) ?><small><?= htmlspecialchars($serverSoft) ?></small></div>
    </div>
    <div class="quickbar__action">
      <div class="live">
        <button class="live-toggle" id="liveToggle" type="button" aria-pressed="true" aria-label="Pause live updates" title="Pause live updates (L)">
          <span class="live-toggle__dot" aria-hidden="true"></span>
          <span id="liveLabel">Live</span>
        </button>
        <span class="live-updated" id="liveUpdated">updated just now</span>
      </div>
      <button class="btn btn--solid refresh-btn" id="refreshBtn" type="button" title="Refresh now (R)">
        <svg class="refresh-btn__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12a9 9 0 1015-6.7"/><path d="M3 4v5h5"/></svg>
        Refresh
      </button>
    </div>
  </div>
</div>

<!-- ============ OVERVIEW ============ -->
<main class="container" id="main" tabindex="-1">
  <section class="section" id="overview">
    <div class="section__head section__head--center">
      <span class="section__eyebrow">At a glance</span>
      <h2 class="section__title">System Overview</h2>
      <p class="section__sub">Vitals sampled directly from the kernel · <span id="sampledAt"><?= gmdate('D, d M Y H:i:s') ?> UTC</span></p>
    </div>

    <div class="grid">
      <!-- Uptime -->
      <div class="col-4">
        <article class="card">
          <div class="card__top">
            <span class="card__icon"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
            <span class="ribbon ribbon--ok">Running</span>
          </div>
          <div class="card__label">Uptime</div>
          <p class="card__value" id="v-uptime"><?= htmlspecialchars($uptimeStr) ?></p>
          <p class="card__meta">Since last boot · server time <span id="clock-hms"><?= gmdate('H:i:s') ?></span> UTC</p>
        </article>
      </div>

      <!-- Load -->
      <div class="col-4">
        <article class="card">
          <div class="card__top">
            <span class="card__icon"><svg viewBox="0 0 24 24"><path d="M3 17l5-6 4 4 3-4 6 6"/></svg></span>
            <?= $ribbon($grade($loadPct, 70, 90), $loadPct > 90 ? 'High' : ($loadPct > 70 ? 'Busy' : 'Healthy'), 'ribbon-load') ?>
          </div>
          <div class="card__label">Load Average</div>
          <p class="card__value" id="v-load"><span data-load="1"><?= htmlspecialchars($loadAvg[0]) ?></span> <span class="unit">/</span> <span data-load="5"><?= htmlspecialchars($loadAvg[1]) ?></span> <span class="unit">/</span> <span data-load="15"><?= htmlspecialchars($loadAvg[2]) ?></span></p>
          <p class="card__meta" id="m-load-note">1m / 5m / 15m · <?= (int)$cpuCount ?> vCPU<?= $cpuCount > 1 ? 's' : '' ?> · <?= $loadPct ?>% capacity</p>
          <div class="spark-wrap"><svg class="spark" data-spark="load" viewBox="0 0 240 36" preserveAspectRatio="none" aria-hidden="true"><path class="spark__area"/><polyline class="spark__line"/></svg></div>
          <?php $bar($loadPct, $grade($loadPct, 70, 90), 'bar-load'); ?>
        </article>
      </div>

      <!-- Memory -->
      <div class="col-4">
        <article class="card">
          <div class="card__top">
            <span class="card__icon"><svg viewBox="0 0 24 24"><rect x="3" y="7" width="18" height="10" rx="2"/><path d="M7 7v10M12 7v10M17 7v10"/></svg></span>
            <?= $ribbon($grade($memPct, 75, 90), $memPct > 90 ? 'Critical' : ($memPct > 75 ? 'Elevated' : 'Normal'), 'ribbon-mem') ?>
          </div>
          <div class="card__label">Memory</div>
          <p class="card__value"><span id="v-mem"><?= fmt_bytes($memUsed) ?></span> <span class="unit">of <span id="v-mem-total"><?= fmt_bytes($memTotal) ?></span></span></p>
          <p class="card__meta" id="m-mem-note"><?= $memPct ?>% used · <?= fmt_bytes($memAvail) ?> available<?= $swapTotal > 0 ? ' · swap ' . fmt_bytes($swapUsed) . '/' . fmt_bytes($swapTotal) : '' ?></p>
          <div class="spark-wrap"><svg class="spark" data-spark="mem" viewBox="0 0 240 36" preserveAspectRatio="none" aria-hidden="true"><path class="spark__area"/><polyline class="spark__line"/></svg></div>
          <?php $bar($memPct, $grade($memPct, 75, 90), 'bar-mem'); ?>
        </article>
      </div>

      <!-- Storage -->
      <div class="col-4">
        <article class="card">
          <div class="card__top">
            <span class="card__icon"><svg viewBox="0 0 24 24"><ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6"/><path d="M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/></svg></span>
            <?= $ribbon($grade($diskPct, 75, 90), $diskPct > 90 ? 'Full' : ($diskPct > 75 ? 'Filling' : 'Healthy'), 'ribbon-disk') ?>
          </div>
          <div class="card__label">Storage · root</div>
          <p class="card__value"><span id="v-disk"><?= fmt_bytes($diskFree) ?></span> <span class="unit">free</span></p>
          <p class="card__meta" id="m-disk-note"><?= fmt_bytes($diskUsed) ?> of <?= fmt_bytes($diskTotal) ?> used · <?= $diskPct ?>%<?= $hasData ? ' · /data ' . fmt_bytes($dataFree) . ' free of ' . fmt_bytes($dataTotal) : '' ?></p>
          <div class="spark-wrap"><svg class="spark" data-spark="disk" viewBox="0 0 240 36" preserveAspectRatio="none" aria-hidden="true"><path class="spark__area"/><polyline class="spark__line"/></svg></div>
          <?php $bar($diskPct, $grade($diskPct, 75, 90), 'bar-disk'); ?>
        </article>
      </div>

      <!-- Processor -->
      <div class="col-8">
        <article class="card">
          <div class="card__top">
            <span class="card__icon"><svg viewBox="0 0 24 24"><rect x="6" y="6" width="12" height="12" rx="2"/><path d="M9 3v3M15 3v3M9 18v3M15 18v3M3 9h3M3 15h3M18 9h3M18 15h3"/></svg></span>
            <span class="ribbon ribbon--neutral"><?= (int)$cpuCount ?> cores</span>
          </div>
          <div class="card__label">Processor</div>
          <p class="card__value card__value--sm"><?= htmlspecialchars($cpuModel) ?></p>
          <div class="rows">
            <div class="row"><span class="row__k">Architecture</span><span class="row__v"><?= htmlspecialchars($arch) ?></span></div>
            <div class="row"><span class="row__k">Kernel</span><span class="row__v"><?= htmlspecialchars($kernel) ?></span></div>
            <div class="row"><span class="row__k">Operating system</span><span class="row__v"><?= htmlspecialchars($osName) ?></span></div>
          </div>
        </article>
      </div>

      <!-- Network -->
      <div class="col-6">
        <article class="card">
          <div class="card__top">
            <span class="card__icon"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.5 2.5 15 0 18M12 3c-2.5 2.5-2.5 15 0 18"/></svg></span>
            <span class="ribbon ribbon--ok">Up</span>
          </div>
          <div class="card__label">Network</div>
          <div class="rows">
            <div class="row"><span class="row__k">Public host</span><span class="row__v"><?= htmlspecialchars($host) ?></span></div>
            <div class="row"><span class="row__k">Server IP</span><span class="row__v"><?= htmlspecialchars($serverIp) ?></span></div>
            <div class="row"><span class="row__k">Your IP</span><span class="row__v"><?= htmlspecialchars($clientIp) ?></span></div>
            <div class="row"><span class="row__k">Route</span><span class="row__v"><?= htmlspecialchars($routeText) ?></span></div>
          </div>
        </article>
      </div>

      <!-- PHP runtime -->
      <div class="col-6">
        <article class="card">
          <div class="card__top">
            <span class="card__icon"><svg viewBox="0 0 24 24"><path d="M8 7l-4 5 4 5"/><path d="M16 7l4 5-4 5"/><path d="M13.5 4l-3 16"/></svg></span>
            <span class="ribbon ribbon--ok">Efficient</span>
          </div>
          <div class="card__label">PHP Runtime</div>
          <p class="card__value"><?= htmlspecialchars($phpVersion) ?> <span class="unit"><?= htmlspecialchars(PHP_SAPI) ?></span></p>
          <p class="card__meta">Peak <?= fmt_bytes($memPeak) ?> of <?= fmt_bytes($memLimit) ?> limit · now <?= fmt_bytes($memNow) ?></p>
          <?php $bar($limitPct, $grade($limitPct)); ?>
          <div class="rows">
            <div class="row"><span class="row__k">Max execution time</span><span class="row__v"><?= (int) ini_get('max_execution_time') ?>s</span></div>
            <div class="row"><span class="row__k">OpCache</span><span class="row__v"><?= function_exists('opcache_get_status') ? (opcache_get_status(false)['opcache_enabled'] ?? false ? 'enabled' : 'disabled') : 'unavailable' ?></span></div>
          </div>
        </article>
      </div>
    </div>
  </section>

  <div class="divider"></div>

  <!-- ============ INFRASTRUCTURE ============ -->
  <section class="section" id="infrastructure">
    <div class="section__head">
      <span class="section__eyebrow">Under the hood</span>
      <h2 class="section__title">Infrastructure</h2>
      <p class="section__sub">Software stack powering this page.</p>
    </div>

    <div class="grid">
      <div class="col-8">
        <article class="card">
          <div class="card__top">
            <span class="card__icon"><svg viewBox="0 0 24 24"><path d="M12 3l9 5-9 5-9-5 9-5z"/><path d="M3 12l9 5 9-5"/><path d="M3 16.5l9 5 9-5"/></svg></span>
            <span class="ribbon ribbon--neutral">Stack</span>
          </div>
          <div class="card__label">Installed Components</div>
          <div class="chips">
            <span class="chip"><b>web</b> <?= htmlspecialchars($serverSoft) ?></span>
            <span class="chip"><b>php</b> <?= htmlspecialchars($phpVersion) ?></span>
            <span class="chip"><b>os</b> <?= htmlspecialchars(ucfirst($osFamily)) ?> <?= htmlspecialchars($osVersion) ?></span>
            <span class="chip"><b>arch</b> <?= htmlspecialchars($arch) ?></span>
            <span class="chip"><b>sapi</b> <?= htmlspecialchars(PHP_SAPI) ?></span>
            <?php if ($behindCf): ?><span class="chip"><b>tunnel</b> Cloudflare</span><?php endif; ?>
          </div>
          <div class="rows">
            <div class="row"><span class="row__k">Operating system</span><span class="row__v"><?= htmlspecialchars($osName) ?></span></div>
            <div class="row"><span class="row__k">Document root</span><span class="row__v"><?= htmlspecialchars($_SERVER['DOCUMENT_ROOT'] ?? 'n/a') ?></span></div>
            <div class="row"><span class="row__k">Timezone</span><span class="row__v"><?= htmlspecialchars(date_default_timezone_get()) ?></span></div>
          </div>
        </article>
      </div>

      <div class="col-4">
        <article class="card">
          <div class="card__top">
            <span class="card__icon"><svg viewBox="0 0 24 24"><path d="M12 3l7 3v6c0 4.2-2.9 7.7-7 9-4.1-1.3-7-4.8-7-9V6l7-3z"/><path d="M9 12l2 2 4-4"/></svg></span>
            <span class="ribbon ribbon--ok">Secured</span>
          </div>
          <div class="card__label">Delivery</div>
          <div class="rows">
            <div class="row"><span class="row__k">Protocol</span><span class="row__v"><?= htmlspecialchars(strtoupper($protocol)) ?></span></div>
            <div class="row"><span class="row__k">TLS</span><span class="row__v"><?= htmlspecialchars($tlsText) ?></span></div>
            <div class="row"><span class="row__k">Origin</span><span class="row__v"><?= htmlspecialchars($origin) ?></span></div>
          </div>
          <p class="card__meta" style="margin-top:16px"><?= htmlspecialchars($deliveryNote) ?></p>
        </article>
      </div>
    </div>
  </section>

  <div class="divider"></div>

  <!-- ============ NETWORK DETAIL ============ -->
  <section class="section" id="network" style="padding-bottom:10px">
    <div class="section__head">
      <span class="section__eyebrow">Connectivity</span>
      <h2 class="section__title">Network Details</h2>
      <p class="section__sub">Who is talking to whom, and how.</p>
    </div>

    <div class="grid">
      <div class="col-12">
        <article class="card">
          <div class="rows" style="margin-top:0">
            <div class="row"><span class="row__k">Public endpoint</span><span class="row__v">
              <span class="qv"><span class="qv__text"><?= htmlspecialchars($selfUrl) ?></span><button class="copy-btn" type="button" data-copy="<?= htmlspecialchars($selfUrl) ?>" aria-label="Copy public endpoint" title="Copy public endpoint"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 012-2h10"/></svg></button></span>
            </span></div>
            <div class="row"><span class="row__k">Client address</span><span class="row__v"><?= htmlspecialchars($clientIp) ?></span></div>
            <div class="row"><span class="row__k">Server address</span><span class="row__v">
              <span class="qv"><span class="qv__text"><?= htmlspecialchars($serverIp) ?></span><button class="copy-btn" type="button" data-copy="<?= htmlspecialchars($serverIp) ?>" aria-label="Copy server address" title="Copy server address"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 012-2h10"/></svg></button></span>
            </span></div>
            <div class="row"><span class="row__k">Edge provider</span><span class="row__v"><?= $behindCf ? 'Cloudflare (' . htmlspecialchars($_SERVER['HTTP_CF_RAY'] ?? 'active') . ')' : 'Direct connection' ?></span></div>
            <div class="row"><span class="row__k">JSON API</span><span class="row__v"><a class="inline-link" href="/api/metrics">/api/metrics</a> · <a class="inline-link" href="/api/health">/api/health</a></span></div>
            <div class="row"><span class="row__k">Request ID</span><span class="row__v"><?= htmlspecialchars(bin2hex(random_bytes(8))) ?></span></div>
          </div>
        </article>
      </div>
    </div>
  </section>
</main>

<!-- ============ FOOTER ============ -->
<footer class="site-footer">
  <div class="container">
    <div>
      <b><?= htmlspecialchars($hostname) ?></b> · served by <code><?= htmlspecialchars($serverSoft) ?></code> + <code>PHP <?= htmlspecialchars($phpVersion) ?></code> · <span class="footer-version">v<?= htmlspecialchars(APP_VERSION) ?></span>
      <div style="margin-top:6px;font-size:.75rem">Rendered in <?= number_format((microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']) * 1000, 1) ?> ms · <?= gmdate('c') ?> · <span class="kbd-hint"><kbd>R</kbd> refresh <span aria-hidden="true">·</span> <kbd>L</kbd> live</span></div>
    </div>
    <div class="credit">
      <div>
        <span class="credit__label">Template crafted by</span>
        <a class="credit__link" href="https://maniksarker.com/" target="_blank" rel="noopener noreferrer">
          Md. Manik Sarker
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 17L17 7"/><path d="M9 7h8v8"/></svg>
        </a>
      </div>
    </div>
    <div class="footer-links">
      <a href="#overview">Overview</a>
      <a href="#infrastructure">Infrastructure</a>
      <a href="#network">Network</a>
    </div>
  </div>
</footer>

<!-- ============ BACK TO TOP ============ -->
<button class="to-top" id="toTop" type="button" aria-label="Back to top">
  <svg class="to-top__ring" viewBox="0 0 44 44" aria-hidden="true">
    <circle class="to-top__track" cx="22" cy="22" r="19"/>
    <circle class="to-top__progress" cx="22" cy="22" r="19"/>
  </svg>
  <svg class="to-top__arrow" viewBox="0 0 24 24" aria-hidden="true">
    <path d="M12 19V5"/><path d="M6 11l6-6 6 6"/>
  </svg>
</button>

<div class="toast" id="toast" role="status" aria-live="polite"></div>
<span class="visually-hidden" id="liveAnnouncer" role="status" aria-live="polite"></span>

<script>
  (function () {
    'use strict';

    var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var root = document.documentElement;
    var themeMeta = document.getElementById('themeColor');

    /* ---------- clock (server-synced, UTC) ---------- */
    var started = Date.now();
    var base = new Date(<?= (int) (time() * 1000) ?>);
    var clockA = document.getElementById('clock');
    var clockB = document.getElementById('clock-hms');

    function pad(n) { return n < 10 ? '0' + n : '' + n; }

    function tick() {
      var d = new Date(base.getTime() + (Date.now() - started));
      var hms = pad(d.getUTCHours()) + ':' + pad(d.getUTCMinutes()) + ':' + pad(d.getUTCSeconds());
      if (clockA) clockA.textContent = hms + ' UTC';
      if (clockB) clockB.textContent = hms;
    }
    tick();
    setInterval(tick, 1000);

    /* ---------- theme ---------- */
    var KEY = 'ib-theme';
    var toggle = document.getElementById('themeToggle');

    function applyTheme(theme, animate) {
      if (animate) {
        root.classList.add('theme-anim');
        window.setTimeout(function () { root.classList.remove('theme-anim'); }, 340);
      }
      root.setAttribute('data-theme', theme);
      if (themeMeta) themeMeta.setAttribute('content', theme === 'dark' ? '#0f1116' : '#ffffff');
      if (toggle) {
        var label = theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode';
        toggle.setAttribute('aria-label', label);
        toggle.setAttribute('title', label);
      }
    }

    applyTheme(root.getAttribute('data-theme') || 'light', false);

    if (toggle) {
      toggle.addEventListener('click', function () {
        var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        applyTheme(next, true);
        try { localStorage.setItem(KEY, next); } catch (e) {}
      });
    }

    /* follow the OS only while the visitor hasn't chosen explicitly */
    var stored = null;
    try { stored = localStorage.getItem(KEY); } catch (e) {}
    if (!stored && window.matchMedia) {
      var mq = window.matchMedia('(prefers-color-scheme: dark)');
      var onScheme = function (e) {
        var hasChoice = null;
        try { hasChoice = localStorage.getItem(KEY); } catch (err) {}
        if (!hasChoice) applyTheme(e.matches ? 'dark' : 'light', true);
      };
      if (mq.addEventListener) mq.addEventListener('change', onScheme);
      else if (mq.addListener) mq.addListener(onScheme);
    }

    /* ---------- preloader ---------- */
    var preloader = document.getElementById('preloader');
    var revealAt = Date.now() + 350;
    var revealed = false;

    function reveal() {
      if (revealed) return;
      revealed = true;
      var wait = Math.max(0, revealAt - Date.now());
      window.setTimeout(function () {
        if (preloader) {
          preloader.classList.add('is-hidden');
          window.setTimeout(function () {
            if (preloader && preloader.parentNode) preloader.parentNode.removeChild(preloader);
          }, 700);
        }
        root.classList.remove('is-loading');
        document.body.classList.add('is-loaded');
      }, reduced ? 0 : wait);
    }

    if (document.readyState === 'complete') reveal();
    else window.addEventListener('load', reveal);
    window.setTimeout(reveal, 4000); /* never trap the visitor */

    /* ---------- scroll progress + back to top ---------- */
    var toTop = document.getElementById('toTop');
    var ring = toTop ? toTop.querySelector('.to-top__progress') : null;
    var header = document.querySelector('.site-header');
    var CIRC = 2 * Math.PI * 19;
    var ticking = false;

    function paintScroll() {
      ticking = false;
      var y = window.pageYOffset || document.documentElement.scrollTop || 0;
      var max = document.documentElement.scrollHeight - window.innerHeight;
      var p = max > 0 ? Math.min(1, Math.max(0, y / max)) : 0;

      if (ring) ring.style.strokeDashoffset = (CIRC * (1 - p)).toFixed(2);
      if (toTop) toTop.classList.toggle('is-visible', y > 380);
      if (header) header.classList.toggle('is-scrolled', y > 6);
    }

    function onScroll() {
      if (!ticking) {
        ticking = true;
        window.requestAnimationFrame(paintScroll);
      }
    }

    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll, { passive: true });
    paintScroll();

    if (toTop) {
      toTop.addEventListener('click', function () {
        window.scrollTo({ top: 0, behavior: reduced ? 'auto' : 'smooth' });
      });
    }

    /* ---------- online / offline state ---------- */
    var statusPill = document.getElementById('statusPill');
    var statusText = document.getElementById('statusText');

    function syncNetwork() {
      var online = navigator.onLine;
      if (statusPill) statusPill.classList.toggle('is-offline', !online);
      if (statusText) statusText.textContent = online ? 'Online' : 'Offline';
    }
    syncNetwork();
    window.addEventListener('online', syncNetwork);
    window.addEventListener('offline', syncNetwork);

    /* ---------- toast ---------- */
    var toastEl = document.getElementById('toast');
    var toastTimer = null;

    function hideToast() {
      if (toastEl) toastEl.classList.remove('is-visible');
    }

    function showToast(message, actionLabel, onAction) {
      if (!toastEl) return;
      toastEl.textContent = '';

      var text = document.createElement('span');
      text.textContent = message;
      toastEl.appendChild(text);

      if (actionLabel && onAction) {
        var action = document.createElement('button');
        action.type = 'button';
        action.className = 'toast__action';
        action.textContent = actionLabel;
        action.addEventListener('click', function () {
          hideToast();
          onAction();
        });
        toastEl.appendChild(action);
      }

      toastEl.classList.add('is-visible');
      window.clearTimeout(toastTimer);
      toastTimer = window.setTimeout(hideToast, 7000);
    }

    /* ---------- copy to clipboard ---------- */
    function fallbackCopy(text, done) {
      var ta = document.createElement('textarea');
      ta.value = text;
      ta.setAttribute('readonly', '');
      ta.style.position = 'fixed';
      ta.style.top = '-100px';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); done(); } catch (e) {}
      document.body.removeChild(ta);
    }

    document.addEventListener('click', function (e) {
      var btn = e.target && e.target.closest ? e.target.closest('.copy-btn') : null;
      if (!btn) return;
      var text = btn.getAttribute('data-copy') || '';
      if (!text) return;
      var done = function () {
        btn.classList.add('is-copied');
        showToast('Copied ' + text);
        window.setTimeout(function () { btn.classList.remove('is-copied'); }, 1600);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done).catch(function () { fallbackCopy(text, done); });
      } else {
        fallbackCopy(text, done);
      }
    });

    /* ---------- live metrics ---------- */
    var INITIAL = <?= $initialJson ?: 'null' ?>;
    var LIVE_KEY = 'ib-live';
    var liveOn = true;
    try { liveOn = localStorage.getItem(LIVE_KEY) !== '0'; } catch (e) {}

    var liveToggle   = document.getElementById('liveToggle');
    var liveLabel    = document.getElementById('liveLabel');
    var liveUpdated  = document.getElementById('liveUpdated');
    var refreshBtn   = document.getElementById('refreshBtn');
    var announcer    = document.getElementById('liveAnnouncer');
    var healthEl     = document.getElementById('healthSummary');
    var healthHead   = document.getElementById('healthHeadline');
    var healthNote   = document.getElementById('healthNote');

    var liveTimer = null;
    var liveInFlight = false;
    var liveFails = 0;
    var lastAt = 0;
    var lastStatus = '';
    var HISTORY_MAX = 40;
    var history = { load: [], mem: [], disk: [] };

    function byId(id) { return document.getElementById(id); }

    function setText(id, value) {
      var el = byId(id);
      if (el) el.textContent = value;
    }

    function flash(el) {
      if (!el || reduced) return;
      el.classList.remove('is-updated');
      void el.offsetWidth;
      el.classList.add('is-updated');
      window.setTimeout(function () { el.classList.remove('is-updated'); }, 950);
    }

    function setBar(id, pct, tone) {
      var el = byId(id);
      if (!el || !el.firstElementChild) return;
      el.firstElementChild.style.width = Math.max(0, Math.min(100, pct)) + '%';
      var fill = el.firstElementChild;
      fill.classList.remove('ok', 'warn', 'bad');
      if (tone) fill.classList.add(tone);
    }

    function setRibbon(id, tone, label) {
      var el = byId(id);
      if (!el) return;
      el.className = 'ribbon ribbon--' + tone;
      el.textContent = label;
    }

    function toneOf(pct, warn, crit) {
      return pct > crit ? 'bad' : (pct > warn ? 'warn' : 'ok');
    }

    function labelOf(tone, labels) {
      return tone === 'bad' ? labels[2] : (tone === 'warn' ? labels[1] : labels[0]);
    }

    function drawSpark(svg, values) {
      var line = svg.querySelector('.spark__line');
      var area = svg.querySelector('.spark__area');
      if (!line || !area || !values.length) return;

      var W = 240, H = 36, inset = 3;
      var min = Math.min.apply(null, values);
      var max = Math.max.apply(null, values);
      var span = max - min;

      /* keep at least an 8-point window so small noise stays small */
      var margin = Math.max(1, span * 0.2);
      var lo = Math.max(0, min - margin);
      var hi = Math.min(100, max + margin);
      if (hi - lo < 8) {
        lo = Math.max(0, Math.min(lo, 92));
        hi = lo + 8;
      }

      var step = values.length > 1 ? (W - inset * 2) / (values.length - 1) : 0;
      var pts = [];
      for (var i = 0; i < values.length; i++) {
        var x = inset + step * i;
        var y = H - inset - ((values[i] - lo) / (hi - lo)) * (H - inset * 2);
        pts.push(x.toFixed(2) + ',' + y.toFixed(2));
      }

      line.setAttribute('points', pts.join(' '));

      var d = 'M' + pts[0].replace(',', ' ');
      for (var j = 1; j < pts.length; j++) d += 'L' + pts[j].replace(',', ' ');
      d += 'L' + (W - inset) + ' ' + H + 'L' + inset + ' ' + H + 'Z';
      area.setAttribute('d', pts.length > 1 ? d : '');
    }

    function spark(series, value, tone, seed) {
      var svg = document.querySelector('.spark[data-spark="' + series + '"]');
      if (!svg) return;
      var arr = history[series];
      arr.push(value);
      if (seed && arr.length === 1) arr.push(value);
      if (arr.length > HISTORY_MAX) arr.shift();
      svg.setAttribute('data-tone', tone || 'ok');
      drawSpark(svg, arr);
      /* reveal only when there is a real trend, otherwise the line reads as a divider */
      var range = Math.max.apply(null, arr) - Math.min.apply(null, arr);
      if (arr.length >= 3 && range >= 0.4 && svg.parentElement) {
        svg.parentElement.classList.add('is-live');
      }
    }

    function applyMetrics(d, initial) {
      if (!d) return;
      lastAt = Date.now();

      setText('qv-uptime', d.uptime.human);
      setText('v-uptime', d.uptime.human);

      /* load */
      var l = d.load;
      var loadTone = toneOf(l.percent, 70, 90);
      var spans = document.querySelectorAll('#v-load [data-load]');
      var loadVals = { '1': l['1m'], '5': l['5m'], '15': l['15m'] };
      for (var i = 0; i < spans.length; i++) {
        var k = spans[i].getAttribute('data-load');
        spans[i].textContent = Number(loadVals[k] || 0).toFixed(2);
      }
      setText('m-load-note', '1m / 5m / 15m · ' + l.cpus + ' vCPU' + (l.cpus > 1 ? 's' : '') + ' · ' + l.percent + '% capacity');
      setBar('bar-load', l.percent, loadTone);
      setRibbon('ribbon-load', loadTone, labelOf(loadTone, ['Healthy', 'Busy', 'High']));
      spark('load', l.percent, loadTone, initial);

      /* memory */
      var mem = d.memory;
      var memTone = toneOf(mem.percent, 75, 90);
      setText('v-mem', mem.used_human);
      setText('v-mem-total', mem.total_human);
      var memNote = mem.percent + '% used · ' + mem.available_human + ' available';
      if (mem.swap_total > 0) memNote += ' · swap ' + mem.swap_used_human + '/' + mem.swap_total_human;
      setText('m-mem-note', memNote);
      setBar('bar-mem', mem.percent, memTone);
      setRibbon('ribbon-mem', memTone, labelOf(memTone, ['Normal', 'Elevated', 'Critical']));
      spark('mem', mem.percent, memTone, initial);

      /* storage */
      var disk = d.disk;
      var diskTone = toneOf(disk.percent, 75, 90);
      setText('v-disk', disk.free_human);
      var diskNote = disk.used_human + ' of ' + disk.total_human + ' used · ' + disk.percent + '%';
      if (disk.has_data) diskNote += ' · /data ' + disk.data_free_human + ' free of ' + disk.data_total_human;
      setText('m-disk-note', diskNote);
      setBar('bar-disk', disk.percent, diskTone);
      setRibbon('ribbon-disk', diskTone, labelOf(diskTone, ['Healthy', 'Filling', 'Full']));
      spark('disk', disk.percent, diskTone, initial);

      /* health summary */
      var st = d.status;
      if (healthEl) healthEl.setAttribute('data-status', st.overall);
      if (healthHead) healthHead.textContent = st.headline;
      if (healthNote) healthNote.textContent = st.note;

      if (!initial && st.overall !== lastStatus && announcer) {
        announcer.textContent = 'Status changed. ' + st.headline + '. ' + st.note + '.';
      }
      lastStatus = st.overall;

      var sampled = new Date(d.sampled_at * 1000).toUTCString().replace('GMT', 'UTC');
      setText('sampledAt', sampled);

      if (!initial) {
        flash(byId('v-mem'));
        flash(byId('v-mem-total'));
        flash(byId('v-disk'));
        flash(byId('v-load'));
        flash(byId('qv-uptime'));
        flash(byId('v-uptime'));
      }

      updateRelative();
    }

    function updateRelative() {
      if (!liveUpdated) return;
      if (!lastAt) {
        liveUpdated.textContent = 'updated just now';
        return;
      }
      var s = Math.max(0, Math.round((Date.now() - lastAt) / 1000));
      var msg = s < 5 ? 'updated just now'
              : (s < 60 ? 'updated ' + s + 's ago'
                        : 'updated ' + Math.floor(s / 60) + 'm ago');
      liveUpdated.textContent = liveOn ? msg : msg + ' · paused';
    }

    function setLiveState(state) {
      if (!liveToggle) return;
      liveToggle.classList.toggle('is-error', state === 'error');
      liveToggle.setAttribute('aria-pressed', liveOn ? 'true' : 'false');
      if (liveLabel) {
        liveLabel.textContent = !liveOn ? 'Paused' : (state === 'error' ? 'Reconnecting' : 'Live');
      }
      var label = liveOn ? 'Pause live updates' : 'Resume live updates';
      liveToggle.setAttribute('aria-label', label);
      liveToggle.setAttribute('title', label + ' (L)');
      updateRelative();
    }

    function liveDelay() {
      return Math.min(60000, 10000 * Math.pow(2, Math.min(liveFails, 3)));
    }

    function scheduleLive() {
      window.clearTimeout(liveTimer);
      if (!liveOn || document.hidden) return;
      liveTimer = window.setTimeout(pollLive, liveDelay());
    }

    function pollLive() {
      if (liveInFlight) return;
      liveInFlight = true;
      if (refreshBtn) refreshBtn.classList.add('is-busy');

      fetch('/api/metrics', { cache: 'no-store', headers: { Accept: 'application/json' } })
        .then(function (r) {
          if (!r.ok) throw new Error('HTTP ' + r.status);
          return r.json();
        })
        .then(function (d) {
          liveFails = 0;
          applyMetrics(d, false);
          setLiveState('ok');
        })
        .catch(function () {
          liveFails++;
          setLiveState('error');
        })
        .then(function () {
          liveInFlight = false;
          if (refreshBtn) refreshBtn.classList.remove('is-busy');
          scheduleLive();
        });
    }

    if (liveToggle) {
      liveToggle.addEventListener('click', function () {
        liveOn = !liveOn;
        try { localStorage.setItem(LIVE_KEY, liveOn ? '1' : '0'); } catch (e) {}
        if (liveOn) {
          setLiveState('ok');
          pollLive();
        } else {
          window.clearTimeout(liveTimer);
          liveTimer = null;
          setLiveState('paused');
        }
      });
    }

    if (refreshBtn) {
      refreshBtn.addEventListener('click', function () {
        if (!liveInFlight) pollLive();
      });
    }

    document.addEventListener('visibilitychange', function () {
      if (document.hidden) {
        window.clearTimeout(liveTimer);
        liveTimer = null;
      } else if (liveOn) {
        pollLive();
      }
    });

    window.addEventListener('online', function () {
      syncNetwork();
      if (liveOn) pollLive();
    });

    window.addEventListener('focus', function () {
      if (liveOn && Date.now() - lastAt > 15000) pollLive();
    });

    document.addEventListener('keydown', function (e) {
      if (e.metaKey || e.ctrlKey || e.altKey) return;
      var el = e.target || {};
      var tag = (el.tagName || '').toLowerCase();
      if (tag === 'input' || tag === 'textarea' || tag === 'select' || el.isContentEditable) return;

      if (e.key === 'r' || e.key === 'R') {
        if (refreshBtn) { e.preventDefault(); refreshBtn.click(); }
      } else if (e.key === 'l' || e.key === 'L') {
        if (liveToggle) { e.preventDefault(); liveToggle.click(); }
      }
    });

    window.setInterval(updateRelative, 1000);

    if (INITIAL) {
      applyMetrics(INITIAL, true);
      lastStatus = INITIAL.status.overall;
      setLiveState('ok');
      scheduleLive();
    } else {
      pollLive();
    }

    if (!liveOn) setLiveState('paused');

    /* ---------- active section (scrollspy) ---------- */
    (function () {
      var links = Array.prototype.slice.call(document.querySelectorAll('.nav a[href^="#"]'));
      if (!links.length) return;

      var items = [];
      links.forEach(function (a) {
        var el = document.getElementById(a.getAttribute('href').slice(1));
        if (el) items.push({ link: a, el: el });
      });
      if (!items.length) return;

      var ticking = false;
      function update() {
        ticking = false;
        var line = window.scrollY + 150;
        var active = items[0];
        for (var i = 0; i < items.length; i++) {
          var top = items[i].el.getBoundingClientRect().top + window.scrollY;
          if (top <= line) active = items[i];
        }
        /* the last section may never reach the line on short pages */
        if (window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2) {
          active = items[items.length - 1];
        }
        for (var j = 0; j < items.length; j++) {
          var on = items[j] === active;
          items[j].link.classList.toggle('is-active', on);
          if (on) items[j].link.setAttribute('aria-current', 'true');
          else items[j].link.removeAttribute('aria-current');
        }
      }
      function schedule() {
        if (ticking) return;
        ticking = true;
        window.requestAnimationFrame(update);
      }
      window.addEventListener('scroll', schedule, { passive: true });
      window.addEventListener('resize', schedule);
      update();
    })();

    /* ---------- PWA: install prompt ---------- */
    var installBtn = document.getElementById('installBtn');
    var deferredPrompt = null;

    window.addEventListener('beforeinstallprompt', function (e) {
      e.preventDefault();
      deferredPrompt = e;
      if (installBtn) installBtn.hidden = false;
    });

    if (installBtn) {
      installBtn.addEventListener('click', function () {
        if (!deferredPrompt) return;
        var prompt = deferredPrompt;
        deferredPrompt = null;
        installBtn.hidden = true;
        prompt.prompt();
        if (prompt.userChoice) {
          prompt.userChoice.then(function (choice) {
            if (choice && choice.outcome === 'accepted') {
              showToast('instabox was installed');
            }
          }).catch(function () {});
        }
      });
    }

    window.addEventListener('appinstalled', function () {
      if (installBtn) installBtn.hidden = true;
      showToast('instabox was installed');
    });

    /* ---------- PWA: service worker ---------- */
    if ('serviceWorker' in navigator) {
      var hadController = !!navigator.serviceWorker.controller;

      navigator.serviceWorker.addEventListener('controllerchange', function () {
        if (hadController) showToast('Dashboard updated to the latest version');
        hadController = true;
      });

      window.addEventListener('load', function () {
        navigator.serviceWorker.register('/sw.js').catch(function () { /* silent */ });
      });
    }
  })();
</script>
</body>
</html>
