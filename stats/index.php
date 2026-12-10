<?php
// Painel de estatísticas de acesso — /stats/
declare(strict_types=1);
define('MTBB_STATS', 1);
require __DIR__ . '/lib.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
// Manutenção depois de entregar a página: base de localização (se faltar ou tiver mais de 35 dias)
// e, uma vez, remoção dos registros da antiga fonte CSV.
function manutencao(): void {
    $lock = fopen(data_dir() . '/manutencao.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return;
    @set_time_limit(900); ignore_user_abort(true);
    if (kv('csv_removido') === null) { db()->exec("DELETE FROM hits WHERE src<>'js' OR bot=1"); kv('csv_removido', date('c')); }
    $geoAge = is_file(geo_file()) ? time() - filemtime(geo_file()) : PHP_INT_MAX;
    $tent = (int)(kv('geo_tentativa') ?? 0);
    if ($geoAge > 35 * 86400 && time() - $tent > 6 * 3600) { kv('geo_tentativa', (string)time()); geo_update(); }
    flock($lock, LOCK_UN);
}
register_shutdown_function(function () {
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
    try { manutencao(); } catch (Throwable $e) { error_log('stats: ' . $e->getMessage()); }
});

// ---------------- Filtros ----------------
$hoje = date('Y-m-d');
$presets = [
    'hoje' => ['Hoje', $hoje, $hoje],
    'ontem' => ['Ontem', date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
    '7d' => ['7 dias', date('Y-m-d', strtotime('-6 days')), $hoje],
    '30d' => ['30 dias', date('Y-m-d', strtotime('-29 days')), $hoje],
    'mes' => ['Este mês', date('Y-m-01'), $hoje],
    'mesant' => ['Mês passado', date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('first day of last month'))],
    '12m' => ['12 meses', date('Y-m-01', strtotime('-11 months', strtotime(date('Y-m-01')))), $hoje],
    'ano' => ['Este ano', date('Y-01-01'), $hoje],
    'tudo' => ['Tudo', null, $hoje],
];
$per = $_GET['per'] ?? (isset($_GET['de']) ? '' : '30d');
$valid = fn($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : null;
if (isset($presets[$per])) { [, $de, $ate] = $presets[$per]; }
else { $per = ''; $de = $valid($_GET['de'] ?? null) ?? date('Y-m-d', strtotime('-29 days')); $ate = $valid($_GET['ate'] ?? null) ?? $hoje; }
if ($de === null) $de = substr((string)(db()->query("SELECT MIN(t) FROM hits WHERE src='js'")->fetchColumn() ?: $hoje), 0, 10);
if ($de > $ate) [$de, $ate] = [$ate, $de];
$dias = (int)round((strtotime($ate) - strtotime($de)) / 86400) + 1;

$grans = ['hora' => 'Hora', 'dia' => 'Dia', 'semana' => 'Semana', 'mes' => 'Mês', 'ano' => 'Ano'];
$g = $_GET['g'] ?? 'auto';
if (!isset($grans[$g])) $g = $dias <= 2 ? 'hora' : ($dias <= 62 ? 'dia' : ($dias <= 1100 ? 'mes' : 'ano'));

$fkeys = ['path' => 'Página', 'canal' => 'Canal', 'ref_host' => 'Origem', 'country' => 'País', 'region' => 'Estado/região', 'city' => 'Cidade',
          'browser' => 'Navegador', 'os' => 'Sistema', 'device' => 'Aparelho', 'lang' => 'Idioma'];
$f = [];
foreach ((array)($_GET['f'] ?? []) as $k => $v) if (isset($fkeys[$k]) && is_string($v)) $f[$k] = $v;

function where(string $de, string $ate, array $f, array &$p): string {
    $w = "src='js' AND bot=0 AND page=1 AND t>=? AND t<=?"; $p = [$de . ' 00:00:00', $ate . ' 23:59:59'];
    foreach ($f as $k => $v) {
        $col = $k === 'canal' ? '(' . CANAL_SQL . ')' : $k;
        if ($v === '(vazio)') $w .= " AND ($col IS NULL OR $col='')";
        else { $w .= " AND $col=?"; $p[] = $v; }
    }
    return $w;
}
function q(string $sql, array $p): array { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }

// visitas: sequência de páginas do mesmo visitante, com no máximo 30 min entre elas
function sessoes(string $W): string {
    return "h AS (SELECT path, title, dur, vid, id, t, SUM(entry) OVER (PARTITION BY vid ORDER BY t, id) sn FROM hits WHERE $W),
            s AS (SELECT vid, sn, COUNT(*) n, SUM(COALESCE(dur,0)) d, COUNT(dur) nd FROM h GROUP BY vid, sn)";
}
function resumo(string $W, array $p): array {
    $a = q("SELECT COUNT(*) pv, COUNT(DISTINCT vid) v, AVG(dur) dp FROM hits WHERE $W", $p)[0];
    $b = q('WITH ' . sessoes($W) . ' SELECT COUNT(*) vis, SUM(n=1) rej, AVG(CASE WHEN nd>0 THEN d END) dv FROM s', $p)[0];
    return $a + $b;
}

$p = []; $W = where($de, $ate, $f, $p);
$kpi = resumo($W, $p);
// período anterior de mesmo tamanho, para comparação
$pde = date('Y-m-d', strtotime($de . " -$dias days")); $pate = date('Y-m-d', strtotime($de . ' -1 day'));
$pp = []; $PW = where($pde, $pate, $f, $pp);
$prev = resumo($PW, $pp);
$agora = q("SELECT COUNT(DISTINCT vid) n FROM hits WHERE src='js' AND bot=0 AND t>=?", [date('Y-m-d H:i:s', time() - 1800)])[0]['n'];
$agora = (int)$agora;

$bucket = ['hora' => "substr(t,1,13)", 'dia' => "substr(t,1,10)", 'semana' => "date(t,'-6 days','weekday 1')",
           'mes' => "substr(t,1,7)", 'ano' => "substr(t,1,4)"][$g];
$serie = [];
foreach (q("SELECT $bucket b, COUNT(*) pv, COUNT(DISTINCT vid) v, SUM(entry) vis FROM hits WHERE $W GROUP BY b ORDER BY b", $p) as $r) $serie[$r['b']] = $r;
// preenche os intervalos sem acesso
$keys = []; $c = strtotime($de); $end = strtotime($ate . ' 23:59:59');
if ($g === 'semana') $c = strtotime('monday this week', $c);
while ($c <= $end && count($keys) < 5000) {
    switch ($g) {
        case 'hora': $keys[] = date('Y-m-d H', $c); $c += 3600; break;
        case 'dia': $keys[] = date('Y-m-d', $c); $c = strtotime('+1 day', $c); break;
        case 'semana': $keys[] = date('Y-m-d', $c); $c = strtotime('+1 week', $c); break;
        case 'mes': $keys[] = date('Y-m', $c); $c = strtotime('first day of next month', $c); break;
        case 'ano': $keys[] = date('Y', $c); $c = strtotime((date('Y', $c) + 1) . '-01-01'); break;
    }
}
$serieOut = array_map(fn($k) => [$k, (int)($serie[$k]['pv'] ?? 0), (int)($serie[$k]['v'] ?? 0), (int)($serie[$k]['vis'] ?? 0)], array_values(array_unique($keys)));

$heat = q("SELECT CAST(strftime('%w',t) AS INT) d, CAST(strftime('%H',t) AS INT) hr, COUNT(*) n FROM hits WHERE $W GROUP BY d, hr", $p);

$tabs = [];
$tabs['path'] = q("SELECT path k, MAX(title) title, COUNT(*) pv, COUNT(DISTINCT vid) v, ROUND(AVG(dur)) dur FROM hits WHERE $W GROUP BY path ORDER BY pv DESC LIMIT 200", $p);
$tabs['entrada'] = q("SELECT path k, MAX(title) title, COUNT(*) pv, COUNT(DISTINCT vid) v FROM hits WHERE $W AND entry=1 GROUP BY 1 ORDER BY pv DESC LIMIT 100", $p);
$tabs['saida'] = q('WITH ' . sessoes($W) . ", x AS (SELECT path, title, vid, ROW_NUMBER() OVER (PARTITION BY vid, sn ORDER BY t DESC, id DESC) rn FROM h)
    SELECT path k, MAX(title) title, COUNT(*) pv, COUNT(DISTINCT vid) v FROM x WHERE rn=1 GROUP BY 1 ORDER BY pv DESC LIMIT 100", $p);
$tabs['canal'] = q('SELECT (' . CANAL_SQL . ") k, SUM(entry) pv, COUNT(DISTINCT vid) v FROM hits WHERE $W GROUP BY 1 HAVING SUM(entry)>0 ORDER BY pv DESC", $p);
$tabs['ref_host'] = q("SELECT ref_host k, SUM(entry) pv, COUNT(DISTINCT vid) v FROM hits WHERE $W AND ref_host IS NOT NULL AND ref_host<>'' GROUP BY 1 HAVING SUM(entry)>0 ORDER BY pv DESC LIMIT 100", $p);
foreach (['country', 'region', 'city', 'device', 'browser', 'os', 'lang'] as $k)
    $tabs[$k] = q("SELECT COALESCE(NULLIF($k,''),'(vazio)') k, COUNT(*) pv, COUNT(DISTINCT vid) v FROM hits WHERE $W GROUP BY 1 ORDER BY v DESC, pv DESC LIMIT 100", $p);
$tabs['screen'] = q("SELECT CASE WHEN screen IS NULL THEN '(vazio)' WHEN screen<480 THEN 'até 479 px' WHEN screen<768 THEN '480–767 px' WHEN screen<1024 THEN '768–1023 px' WHEN screen<1440 THEN '1024–1439 px' ELSE '1440 px ou mais' END k, COUNT(*) pv, COUNT(DISTINCT vid) v FROM hits WHERE $W GROUP BY 1 ORDER BY v DESC", $p);
$recentes = q("SELECT t, path, title, city, region, country, device, browser, os, ref_host, dur, entry FROM hits WHERE $W ORDER BY t DESC, id DESC LIMIT 100", $p);
$mapa = q("SELECT city, region, country, lat, lon, COUNT(DISTINCT vid) v, COUNT(*) pv FROM hits WHERE $W AND lat IS NOT NULL GROUP BY lat, lon ORDER BY v DESC LIMIT 400", $p);

$total = q("SELECT COUNT(*) n, MIN(t) a, MAX(t) b FROM hits WHERE src='js' AND bot=0", [])[0];
$geoOk = is_file(geo_file());

$data = ['serie' => $serieOut, 'g' => $g, 'heat' => $heat, 'tabs' => $tabs, 'mapa' => $mapa, 'recentes' => $recentes, 'multiDia' => $dias > 1];
$qs = function (array $over = []) use ($per, $de, $ate, $f) {
    $a = ['g' => $_GET['g'] ?? 'auto'];
    if ($per) $a['per'] = $per; else { $a['de'] = $de; $a['ate'] = $ate; }
    if ($f) $a['f'] = $f;
    $a = array_replace_recursive($a, $over);
    foreach ($a as $k => $v) if ($v === null) unset($a[$k]);
    if (isset($a['f'])) { foreach ($a['f'] as $k => $v) if ($v === null) unset($a['f'][$k]); if (!$a['f']) unset($a['f']); }
    return '?' . http_build_query($a);
};
$fmt = fn($n) => number_format((float)$n, 0, ',', '.');
$pct = fn($a, $b) => $b ? number_format($a / $b * 100, 0, ',', '.') . '%' : '–';
$tempo = function ($s) { if ($s === null || $s === '') return '–'; $s = (int)round((float)$s); return $s < 60 ? $s . 's' : intdiv($s, 60) . 'm ' . str_pad((string)($s % 60), 2, '0', STR_PAD_LEFT) . 's'; };
// variação contra o período anterior; $menorMelhor inverte a cor (ex.: rejeição)
$delta = function ($a, $b, bool $menorMelhor = false) {
    if (!$b || $a === null) return '';
    $d = ($a - $b) / $b * 100; $bom = $menorMelhor ? $d <= 0 : $d >= 0;
    return '<span class="d ' . ($bom ? 'up' : 'dn') . '" title="em relação ao período anterior">' . ($d >= 0 ? '▲' : '▼') . ' ' . number_format(abs($d), 0, ',', '.') . '%</span>';
};
$brd = fn($d) => date('d/m/Y', strtotime($d));
$rej = $kpi['vis'] ? $kpi['rej'] / $kpi['vis'] : null; $prej = $prev['vis'] ? $prev['rej'] / $prev['vis'] : null;
?>
<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Estatísticas de acesso — <?= h(cfg('nome')) ?></title>
<?php if (cfg('icone') !== ''): ?><link rel="icon" href="<?= h(cfg('icone')) ?>"><?php endif; ?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">
<style>
.viz-root{--surface-1:#fff;--text-primary:#191919;--text-secondary:#666;--grid:#e6e6e6;--series-1:#257de0;--series-2:#f47230;--bar-bg:#cce3fd;
 --y:<?= h(cfg('cor')) ?>;--yd:<?= h(cfg('cor_borda')) ?>;--link:<?= h(cfg('cor_link')) ?>;--k:#111;color-scheme:light}
*{box-sizing:border-box}
body{margin:0;background:#f6f5f1;color:var(--text-primary);font:15px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif}
a{color:var(--link)}
header.top{background:#000;border-bottom:4px solid var(--y);color:#fff;padding:12px 22px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
header.top h1{margin:0;font-size:19px}header.top h1 a{color:var(--y);text-decoration:none}header.top .r{font-size:13px;color:#bbb}header.top .r a{color:#fff}
main{max-width:1240px;margin:0 auto;padding:18px 20px 60px}
.filters{display:flex;flex-wrap:wrap;gap:8px 14px;align-items:center;background:#fff;border:1px solid #e4e4e4;border-radius:10px;padding:12px 14px;position:sticky;top:0;z-index:600}
.pills{display:flex;flex-wrap:wrap;gap:4px}.pills a{padding:5px 10px;border-radius:16px;border:1px solid #ddd;color:#222;text-decoration:none;font-size:13px;background:#fafafa}
.pills a.on{background:var(--y);border-color:var(--yd);font-weight:700}
.filters label{font-size:13px;color:var(--text-secondary);display:flex;gap:5px;align-items:center}
.filters input,.filters select,.filters button{font:inherit;font-size:13px;padding:5px 8px;border:1px solid #ccc;border-radius:6px;background:#fff}
.filters button{background:#111;color:#fff;border-color:#111;cursor:pointer}
.chips{margin:10px 0 0;display:flex;gap:6px;flex-wrap:wrap}.chip{background:#111;color:#fff;border-radius:14px;padding:3px 10px;font-size:13px;text-decoration:none}.chip:hover{background:#444;color:#fff}
.msg{background:#fff7d1;border:1px solid var(--yd);padding:10px 14px;border-radius:8px;margin:12px 0}
.kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(145px,1fr));gap:12px;margin:16px 0}
.kpi{background:#fff;border:1px solid #e4e4e4;border-radius:10px;padding:12px 14px}.kpi b{display:block;font-size:26px;white-space:nowrap;line-height:1.2;font-variant-numeric:tabular-nums}
.kpi span.l{color:var(--text-secondary);font-size:13px}.d{font-size:12px;margin-left:6px}.d.up{color:#00754a}.d.dn{color:#b42318}
.card{background:#fff;border:1px solid #e4e4e4;border-radius:10px;padding:14px 16px;margin:0 0 14px;min-width:0}
.card h2{font-size:15px;margin:0 0 2px}.card .sub{color:var(--text-secondary);font-size:12.5px;margin:0 0 10px}
.grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(340px,100%),1fr));gap:14px}
.legend{display:flex;gap:16px;font-size:13px;color:var(--text-secondary);margin:0 0 6px}.legend i{display:inline-block;width:12px;height:12px;border-radius:3px;vertical-align:-1px;margin-right:5px}
.legend i.ln{height:3px;border-radius:2px;vertical-align:3px}
svg text{fill:var(--text-secondary);font:11px system-ui,sans-serif}
.tip{position:fixed;pointer-events:none;background:#111;color:#fff;font-size:12.5px;padding:7px 10px;border-radius:6px;z-index:1000;display:none;white-space:nowrap;box-shadow:0 2px 8px rgba(0,0,0,.25)}
.tip b{color:var(--y)}
table.bk{width:100%;border-collapse:collapse;font-size:13.5px}table.bk th{font-size:12px;color:var(--text-secondary);text-align:right;font-weight:600;padding:2px 6px;border-bottom:1px solid #eee}
table.bk th:first-child{text-align:left}table.bk td{white-space:nowrap;padding:4px 6px;border-bottom:1px solid #f2f2f2;text-align:right;font-variant-numeric:tabular-nums}
table.bk td:first-child{text-align:left;position:relative;max-width:0;width:70%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
table.bk td:first-child .bar{position:absolute;left:0;top:3px;bottom:3px;background:var(--bar-bg);border-radius:0 4px 4px 0;z-index:0}
table.bk td:first-child a,table.bk td:first-child span.t{position:relative;z-index:1;color:var(--text-primary);text-decoration:none}
table.bk td:first-child a:hover{text-decoration:underline}
.more{background:none;border:0;color:var(--link);cursor:pointer;font:inherit;font-size:13px;padding:6px 0}
#map{height:380px;border-radius:8px}
details.tbl summary,details.adm summary{cursor:pointer;color:var(--link);font-size:13px;margin-top:6px}
details.tbl table{font-size:12.5px;border-collapse:collapse;margin-top:6px}details.tbl td,details.tbl th{padding:2px 10px;border-bottom:1px solid #eee;text-align:right}
.adm form{margin:10px 0}.adm .note{font-size:13px;color:var(--text-secondary)}
.empty{color:var(--text-secondary);font-size:13px;padding:8px 0}
.heatwrap,.scrollx{overflow-x:auto}
table.rc{width:100%;border-collapse:collapse;font-size:13px}table.rc th{font-size:12px;color:var(--text-secondary);text-align:left;font-weight:600;padding:3px 8px;border-bottom:1px solid #eee;white-space:nowrap}
table.rc td{padding:4px 8px;border-bottom:1px solid #f2f2f2;white-space:nowrap;max-width:320px;overflow:hidden;text-overflow:ellipsis}table.rc tr.nova td{border-top:2px solid #e4e4e4}
.pt{display:inline-block;vertical-align:top;max-width:calc(100% - 22px);overflow:hidden;text-overflow:ellipsis;line-height:1.3}.pt small{display:block;color:var(--text-secondary);font-size:11.5px;overflow:hidden;text-overflow:ellipsis}
@media (max-width:760px){.filters{position:static}.kpis{grid-template-columns:repeat(2,1fr)}.kpi b{font-size:22px}header.top h1{font-size:16px}}
footer{color:var(--text-secondary);font-size:12px;text-align:center;margin-top:24px}
</style></head>
<body class="viz-root">
<header class="top"><h1><a href="/"><?= h(cfg('nome')) ?></a> · Estatísticas de acesso</h1>
<div class="r">Agora: <b style="color:#fff"><?= $agora ?></b> visitante<?= $agora === 1 ? '' : 's' ?> (últimos 30 min)</div></header>
<main>
<?php if (!$geoOk): ?><div class="msg">A base de localização por IP está sendo baixada; países, estados e cidades aparecem nos próximos acessos.</div><?php endif; ?>

<form class="filters" method="get">
  <div class="pills"><?php foreach ($presets as $k => [$lbl]) echo '<a class="' . ($per === $k ? 'on' : '') . '" href="' . h($qs(['per' => $k, 'de' => null, 'ate' => null])) . '">' . h($lbl) . '</a>'; ?></div>
  <label>De <input type="date" name="de" value="<?= h($de) ?>"></label>
  <label>até <input type="date" name="ate" value="<?= h($ate) ?>"></label>
  <label>Agrupar por <select name="g"><option value="auto">Automático</option><?php foreach ($grans as $k => $l) echo '<option value="' . $k . '"' . (($_GET['g'] ?? '') === $k ? ' selected' : '') . ">$l</option>"; ?></select></label>
  <?php foreach ($f as $k => $v) echo '<input type="hidden" name="f[' . h($k) . ']" value="' . h($v) . '">'; ?>
  <button>Aplicar</button>
</form>
<?php if ($f): ?><div class="chips"><?php foreach ($f as $k => $v) echo '<a class="chip" title="Remover filtro" href="' . h($qs(['f' => [$k => null]])) . '">' . h($fkeys[$k]) . ': ' . h($v) . ' ✕</a>'; ?></div><?php endif; ?>

<p class="sub" style="margin:12px 0 0;color:#666;font-size:13px"><?= $brd($de) ?> a <?= $brd($ate) ?> (<?= $dias ?> dia<?= $dias > 1 ? 's' : '' ?>) · comparado com <?= $brd($pde) ?> a <?= $brd($pate) ?> · horários de Brasília</p>
<div class="kpis">
  <div class="kpi"><span class="l">Visitantes</span><b><?= $fmt($kpi['v']) ?></b><?= $delta($kpi['v'], $prev['v']) ?></div>
  <div class="kpi"><span class="l">Visitas</span><b><?= $fmt($kpi['vis']) ?></b><?= $delta($kpi['vis'], $prev['vis']) ?></div>
  <div class="kpi"><span class="l">Páginas vistas</span><b><?= $fmt($kpi['pv']) ?></b><?= $delta($kpi['pv'], $prev['pv']) ?></div>
  <div class="kpi"><span class="l">Páginas por visita</span><b><?= $kpi['vis'] ? number_format($kpi['pv'] / $kpi['vis'], 1, ',', '.') : '–' ?></b><?= $kpi['vis'] && $prev['vis'] ? $delta($kpi['pv'] / $kpi['vis'], $prev['pv'] / $prev['vis']) : '' ?></div>
  <div class="kpi"><span class="l" title="Visitas que viram só uma página e saíram">Rejeição</span><b><?= $rej === null ? '–' : $pct($kpi['rej'], $kpi['vis']) ?></b><?= $delta($rej, $prej, true) ?></div>
  <div class="kpi"><span class="l" title="Tempo com o site visível na tela, somando as páginas da visita">Duração média da visita</span><b><?= $tempo($kpi['dv']) ?></b><?= $delta($kpi['dv'], $prev['dv']) ?></div>
  <div class="kpi"><span class="l" title="Tempo médio com cada página visível na tela">Tempo médio por página</span><b><?= $tempo($kpi['dp']) ?></b><?= $delta($kpi['dp'], $prev['dp']) ?></div>
</div>

<section class="card">
  <h2>Páginas vistas e visitantes por <?= h(strtolower($grans[$g])) ?></h2>
  <div class="legend"><span><i style="background:var(--series-1)"></i>Páginas vistas</span><span><i class="ln" style="background:var(--series-2)"></i>Visitantes</span></div>
  <div id="serie"></div>
  <details class="tbl"><summary>Ver em tabela</summary><div id="serieTbl"></div></details>
</section>

<div class="grid2">
  <section class="card"><h2>Dia da semana × hora do dia</h2><p class="sub">Páginas vistas; quanto mais escuro, mais acessos.</p><div class="heatwrap" id="heat"></div></section>
  <section class="card"><h2>De onde vêm os visitantes</h2><p class="sub">Cidades estimadas pelo IP; o tamanho do círculo é o número de visitantes.</p><div id="map"></div></section>
</div>

<div class="grid2" id="tabs"></div>

<section class="card"><h2>Acessos mais recentes</h2><p class="sub">As últimas páginas vistas no período, com o local estimado e a origem da visita.</p><div id="recentes" class="scrollx"></div></section>

<details class="adm card"><summary><b>Sobre estes dados</b></summary>
  <p class="note">Cada página aberta num navegador é contada por um pequeno script do site. Robôs e quem bloqueia scripts não entram.</p>
  <p class="note"><b>Visitante</b>: mesmo aparelho e navegador no mesmo dia (o código muda todo dia, então quem volta em outro dia conta de novo). <b>Visita</b>: páginas seguidas do mesmo visitante, com no máximo 30 min entre elas. <b>Rejeição</b>: visitas de uma página só. <b>Tempos</b>: só contam enquanto a página está visível na tela.</p>
  <p class="note"><b>Canal</b> e <b>origem</b> vêm do site que trouxe a visita; "Direto" inclui links abertos de aplicativos que não informam a origem (como WhatsApp).</p>
  <p class="note">Localização: <?= $geoOk ? 'base DB-IP ' . h(kv('geo_version') ?? '') : 'ainda não instalada' ?>, estimada pelo IP e atualizada sozinha todo mês.
  Registros guardados: <?= $fmt($total['n']) ?><?= $total['a'] ? ' (' . $brd($total['a']) . ' a ' . $brd($total['b']) . ')' : '' ?>.</p>
  <p class="note">Privacidade: não há cookies de rastreamento nem IPs exibidos. O IP é guardado sem o último número, e o visitante é identificado só por um código que muda a cada dia.</p>
  <p><button type="button" id="eu" class="more"></button></p>
</details>
<footer><a href="https://db-ip.com">IP Geolocation by DB-IP</a> (CC BY 4.0) · Mapa © OpenStreetMap</footer>
</main>
<div class="tip" id="tip"></div>
<script>window.STATS=<?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;window.FKEYS=<?= json_encode($fkeys, JSON_UNESCAPED_UNICODE) ?>;window.QS=<?= json_encode($qs()) ?>;window.NOSTATS=<?= json_encode(cfg('chave_local') ?: 'stats_nostats') ?>;</script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
<script src="stats.js?v=3"></script>
</body></html>
