<?php
// Estatísticas de acesso (/stats) — funções comuns. O que é próprio do site fica em config.php.
// Dados (SQLite, base de localização, senha) ficam FORA da pasta pública quando possível.
declare(strict_types=1);
if (!defined('MTBB_STATS')) { http_response_code(403); exit; }

function cfg(string $k): string {
    static $c = null;
    $c = $c ?? require __DIR__ . '/config.php';
    return (string)($c[$k] ?? '');
}

date_default_timezone_set('America/Sao_Paulo');

function data_dir(): string {
    static $d = null;
    if ($d !== null) return $d;
    $root = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');
    $cands = [];
    if ($root !== '') $cands[] = dirname($root) . '/' . cfg('pasta_dados');   // ex.: domains/site/<pasta> (fora do public_html)
    $cands[] = __DIR__ . '/dados';                                   // reserva: protegida por .htaccess
    foreach ($cands as $c) {
        if ((is_dir($c) || @mkdir($c, 0750, true)) && is_writable($c)) return $d = $c;
    }
    return $d = __DIR__ . '/dados';
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO('sqlite:' . data_dir() . '/acessos.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA synchronous=NORMAL; PRAGMA busy_timeout=4000;');
    $pdo->exec('CREATE TABLE IF NOT EXISTS hits(
        id INTEGER PRIMARY KEY,
        t TEXT NOT NULL,            -- hora local de Brasília, AAAA-MM-DD HH:MM:SS
        src TEXT NOT NULL,          -- js = script nas páginas
        page INTEGER NOT NULL DEFAULT 1, -- 1 = página; 0 = arquivo (css, imagem...)
        path TEXT, ref_host TEXT, ref TEXT,
        country TEXT, region TEXT, city TEXT, lat REAL, lon REAL,
        browser TEXT, os TEXT, device TEXT, bot INTEGER NOT NULL DEFAULT 0,
        lang TEXT, screen INTEGER, status INTEGER,
        vid TEXT, entry INTEGER NOT NULL DEFAULT 0, ip TEXT, lh TEXT)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS hits_t ON hits(src, t)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS hits_vid ON hits(vid, t)');
    $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS hits_lh ON hits(lh) WHERE lh IS NOT NULL');
    $pdo->exec('CREATE TABLE IF NOT EXISTS kv(k TEXT PRIMARY KEY, v TEXT)');
    // colunas acrescentadas depois da primeira versão
    $cols = array_column($pdo->query('PRAGMA table_info(hits)')->fetchAll(), 'name');
    foreach (['title' => 'TEXT', 'pvid' => 'TEXT', 'dur' => 'INTEGER'] as $c => $type)
        if (!in_array($c, $cols, true)) $pdo->exec("ALTER TABLE hits ADD COLUMN $c $type");
    $pdo->exec('CREATE INDEX IF NOT EXISTS hits_pvid ON hits(pvid) WHERE pvid IS NOT NULL');
    return $pdo;
}

function kv(string $k, ?string $v = null): ?string {
    if ($v !== null) { db()->prepare('REPLACE INTO kv(k,v) VALUES(?,?)')->execute([$k, $v]); return $v; }
    $s = db()->prepare('SELECT v FROM kv WHERE k=?'); $s->execute([$k]);
    $r = $s->fetchColumn(); return $r === false ? null : (string)$r;
}

function client_ip(): string {
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $h) {
        if (empty($_SERVER[$h])) continue;
        $ip = trim(explode(',', $_SERVER[$h])[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
    }
    return '0.0.0.0';
}

// IP anonimizado para guardar (IPv4 sem o último octeto, IPv6 só /48).
function anon_ip(string $ip): string {
    if (strpos($ip, ':') === false) return preg_replace('/\.\d+$/', '.0', $ip);
    $b = @inet_pton($ip); if ($b === false) return '';
    return (string)inet_ntop(substr($b, 0, 6) . str_repeat("\0", 10));
}

// Identificador do visitante: hash diário de IP + navegador, com sal secreto. Sem cookies.
function visitor_id(string $ip, string $ua, string $day): string {
    $salt = kv('salt') ?? kv('salt', bin2hex(random_bytes(16)));
    return substr(hash('sha256', $salt . '|' . $day . '|' . $ip . '|' . $ua), 0, 16);
}

// Nova visita = primeiro acesso do visitante ou depois de 30 min parado.
// Devolve null para visita nova, ou a origem (ref_host, ref) da visita em andamento.
function current_visit(string $vid, string $t): ?array {
    $s = db()->prepare("SELECT ref_host, ref FROM hits WHERE vid=? AND src='js' AND t>=? AND t<=? ORDER BY t DESC, id DESC LIMIT 1");
    $s->execute([$vid, date('Y-m-d H:i:s', strtotime($t) - 1800), $t]);
    $r = $s->fetch();
    return $r === false ? null : $r;
}

// Canal da visita, a partir do site de origem.
const CANAL_SQL = "CASE WHEN ref_host IS NULL OR ref_host='' THEN 'Direto (digitou ou favorito)'
 WHEN ref_host IN ('Google','Bing','DuckDuckGo','Yahoo') OR ref_host LIKE '%yandex%' OR ref_host LIKE '%ecosia%' OR ref_host LIKE '%brave%' THEN 'Busca'
 WHEN ref_host IN ('Facebook','Instagram','X/Twitter','WhatsApp') OR ref_host LIKE '%youtube%' OR ref_host LIKE '%linkedin%' OR ref_host LIKE '%strava%' OR ref_host LIKE '%reddit%' OR ref_host LIKE '%pinterest%' OR ref_host LIKE '%tiktok%' OR ref_host LIKE '%threads%' THEN 'Redes sociais'
 WHEN ref_host='ChatGPT' OR ref_host LIKE '%perplexity%' OR ref_host LIKE '%gemini%' OR ref_host LIKE '%claude.ai%' OR ref_host LIKE '%copilot%' THEN 'Assistentes de IA'
 ELSE 'Outros sites' END";

const BOT_RE = '/bot|crawl|spider|slurp|archiver|fetch|scan|curl|wget|python|java\/|go-http|okhttp|axios|node-fetch|headless|phantom|lighthouse|pingdom|uptime|monitor|facebookexternalhit|whatsapp|telegram|preview|semrush|ahrefs|mj12|dotbot|petal|bytespider|gptbot|claude|perplexity|ccbot|dataforseo|httpclient|libwww|^$/i';

function parse_ua(string $ua): array {
    $bot = preg_match(BOT_RE, $ua) ? 1 : 0;
    $b = 'Outro';
    $map = ['SamsungBrowser' => 'Samsung Internet', 'OPR/|Opera' => 'Opera', 'Edg/|Edge/' => 'Edge', 'YaBrowser' => 'Yandex',
            'FxiOS|Firefox' => 'Firefox', 'CriOS|Chrome' => 'Chrome', 'Version\/[\d.]+.*Safari' => 'Safari', 'MSIE|Trident' => 'Internet Explorer'];
    foreach ($map as $re => $name) if (preg_match('#' . $re . '#', $ua)) { $b = $name; break; }
    if (preg_match('/FBAN|FBAV|Instagram/', $ua)) $b = 'App Facebook/Instagram';
    $o = 'Outro';
    $omap = ['Windows' => 'Windows', 'Android' => 'Android', 'iPhone|iPad|iPod' => 'iOS', 'Mac OS X|Macintosh' => 'macOS', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux'];
    foreach ($omap as $re => $name) if (preg_match('#' . $re . '#', $ua)) { $o = $name; break; }
    if ($bot) $d = 'Robô';
    elseif (preg_match('/iPad|Tablet|Android(?!.*Mobile)/', $ua)) $d = 'Tablet';
    elseif (preg_match('/Mobi|iPhone|Android/', $ua)) $d = 'Celular';
    else $d = 'Computador';
    if ($bot) {
        if (preg_match('/([A-Za-z][\w.-]*(?:bot|spider|crawler))/i', $ua, $m)) $b = $m[1];
        elseif (preg_match('/^([\w.-]+)\//', $ua, $m)) $b = $m[1];
        else $b = $ua === '' ? '(sem navegador)' : 'Robô';
    }
    return ['browser' => $b, 'os' => $o, 'device' => $d, 'bot' => $bot];
}

function ref_host(string $ref): string {
    $h = strtolower((string)parse_url($ref, PHP_URL_HOST));
    $h = preg_replace('/^(www\.|m\.|l\.|lm\.)/', '', $h);
    if ($h === preg_replace('/^www\./', '', strtolower(cfg('dominio')))) return '';
    if (preg_match('/(^|\.)google\./', $h)) return 'Google';
    if (preg_match('/(^|\.)bing\.com$/', $h)) return 'Bing';
    if (preg_match('/facebook\.com$|fb\.me$/', $h)) return 'Facebook';
    if (preg_match('/instagram\.com$/', $h)) return 'Instagram';
    if (preg_match('/duckduckgo\.com$/', $h)) return 'DuckDuckGo';
    if (preg_match('/(^|\.)yahoo\./', $h)) return 'Yahoo';
    if (preg_match('/(t\.co|twitter\.com|x\.com)$/', $h)) return 'X/Twitter';
    if (preg_match('/whatsapp/', $h)) return 'WhatsApp';
    if (preg_match('/chatgpt\.com|openai\.com/', $h)) return 'ChatGPT';
    return $h;
}

// ---------- Localização por IP (base offline DB-IP City Lite, formato MMDB) ----------
function geo_file(): string { return data_dir() . '/dbip-city-lite.mmdb'; }

function geo(string $ip): array {
    static $r = false;
    $empty = ['country' => null, 'region' => null, 'city' => null, 'lat' => null, 'lon' => null];
    if ($r === false) { require_once __DIR__ . '/mmdb.php'; $r = is_file(geo_file()) ? new Mmdb(geo_file()) : null; }
    if (!$r) return $empty;
    try { $g = $r->get($ip); } catch (Throwable $e) { return $empty; }
    if (!is_array($g)) return $empty;
    // a base gratuita traz nomes em inglês; estados brasileiros com nome diferente em português
    static $pt = ['Federal District' => 'Distrito Federal', 'Sao Paulo' => 'São Paulo', 'Parana' => 'Paraná', 'Para' => 'Pará',
        'Goias' => 'Goiás', 'Maranhao' => 'Maranhão', 'Piaui' => 'Piauí', 'Ceara' => 'Ceará', 'Amapa' => 'Amapá', 'Rondonia' => 'Rondônia',
        'Espirito Santo' => 'Espírito Santo', 'Paraiba' => 'Paraíba', 'Brasilia' => 'Brasília'];
    $nm = function ($x) use ($pt) { $n = $x['names']['pt-BR'] ?? $x['names']['en'] ?? null; return $n === null ? null : ($pt[$n] ?? $n); };
    return [
        'country' => $g['country']['iso_code'] ?? null,
        'region'  => isset($g['subdivisions'][0]) ? $nm($g['subdivisions'][0]) : null,
        'city'    => isset($g['city']) ? $nm($g['city']) : null,
        'lat'     => isset($g['location']['latitude']) ? round((float)$g['location']['latitude'], 2) : null,
        'lon'     => isset($g['location']['longitude']) ? round((float)$g['location']['longitude'], 2) : null,
    ];
}

// Baixa a base gratuita do mês (ou do anterior) da DB-IP. Licença CC BY 4.0 (crédito no painel).
function geo_update(): string {
    @set_time_limit(600);
    $tmp = data_dir() . '/geo.tmp';
    foreach ([date('Y-m'), date('Y-m', strtotime('first day of last month'))] as $m) {
        $url = "https://download.db-ip.com/free/dbip-city-lite-$m.mmdb.gz";
        $in = @fopen('compress.zlib://' . $url, 'rb');
        if (!$in) continue;
        $out = fopen($tmp, 'wb'); $n = stream_copy_to_stream($in, $out); fclose($in); fclose($out);
        if ($n > 1000000) {
            rename($tmp, geo_file()); kv('geo_version', $m);
            return "Base de localização atualizada ($m, " . round($n / 1048576) . ' MB).';
        }
    }
    @unlink($tmp);
    return 'Não foi possível baixar a base da DB-IP. Envie dbip-city-lite.mmdb manualmente para ' . data_dir() . '.';
}

function insert_hit(array $h): bool {
    static $st = null;
    $cols = ['t','src','page','path','title','ref_host','ref','country','region','city','lat','lon','browser','os','device','bot','lang','screen','vid','entry','ip','pvid'];
    $st = $st ?? db()->prepare('INSERT OR IGNORE INTO hits(' . implode(',', $cols) . ') VALUES(:' . implode(',:', $cols) . ')');
    $p = [];
    foreach ($cols as $c) $p[':' . $c] = $h[$c] ?? null;
    $st->execute($p);
    return $st->rowCount() > 0;
}

function is_page_path(string $path): bool {
    return !preg_match('/\.(css|js|mjs|map|png|jpe?g|gif|webp|svg|ico|woff2?|ttf|eot|gpx|kml|json|xml|txt|pdf|zip|mp4|webm|mp3)$/i', $path)
        && strpos($path, '/stats/') !== 0;
}
