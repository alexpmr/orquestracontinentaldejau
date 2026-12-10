<?php
// Recebe de /assets/site.js a página vista (p, r, w, l, t, i) e, ao sair da página, o tempo visível (i, d). Responde 204 sempre.
declare(strict_types=1);
define('MTBB_STATS', 1);
header('Cache-Control: no-store');
http_response_code(204);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') exit;
require __DIR__ . '/lib.php';

try {
    $pvid = preg_match('/^[a-z0-9]{8,32}$/', (string)($_POST['i'] ?? '')) ? (string)$_POST['i'] : null;

    // tempo que a página ficou visível, em segundos (limite de 30 min)
    if ($pvid && isset($_POST['d']) && !isset($_POST['p'])) {
        $d = max(0, min(1800, (int)$_POST['d']));
        db()->prepare("UPDATE hits SET dur=? WHERE pvid=? AND t>=?")->execute([$d, $pvid, date('Y-m-d H:i:s', time() - 7200)]);
        exit;
    }

    $path = substr((string)($_POST['p'] ?? ''), 0, 300);
    if ($path === '' || $path[0] !== '/' || !is_page_path($path)) exit;
    $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 400);
    $u = parse_ua($ua);
    if ($u['bot']) exit;
    $ip = client_ip();
    $t = date('Y-m-d H:i:s');
    $vid = visitor_id($ip, $ua, substr($t, 0, 10));
    // tira o nome do site do começo ou do fim do título ("Página « Site", "Site | Página")
    $nome = preg_quote(cfg('nome'), '/');
    $title = trim(mb_substr((string)($_POST['t'] ?? ''), 0, 200));
    if ($nome !== '') $title = trim(preg_replace(['/\s*[«»|–—:·-]\s*' . $nome . '\s*$/u', '/^' . $nome . '\s*[«»|–—:·-]\s*/u'], '', $title));
    if ($nome !== '' && preg_match('/^' . $nome . '$/u', $title)) $title = 'Página inicial';
    $ref = substr((string)($_POST['r'] ?? ''), 0, 400);
    $rh = $ref !== '' ? ref_host($ref) : '';
    // páginas seguintes da mesma visita herdam a origem da primeira
    $visita = current_visit($vid, $t);
    if ($visita !== null && $rh === '') { $rh = (string)$visita['ref_host']; $ref = (string)$visita['ref']; }
    $lang = strtolower(substr(preg_replace('/[^A-Za-z-]/', '', (string)($_POST['l'] ?? '')), 0, 10));
    insert_hit([
        't' => $t, 'src' => 'js', 'page' => 1, 'path' => $path, 'title' => $title !== '' ? $title : null,
        'ref_host' => $rh ?: null, 'ref' => $rh ? $ref : null,
        'browser' => $u['browser'], 'os' => $u['os'], 'device' => $u['device'], 'bot' => 0,
        'lang' => $lang ?: null, 'screen' => (int)($_POST['w'] ?? 0) ?: null,
        'vid' => $vid, 'entry' => $visita === null ? 1 : 0, 'ip' => anon_ip($ip), 'pvid' => $pvid,
    ] + geo($ip));
} catch (Throwable $e) {
    error_log('stats: ' . $e->getMessage());
}
