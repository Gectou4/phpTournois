<?php
/*
 * Visite toutes les pages, puis les liens trouvés, et signale celles qui ne vont pas au bout.
 * Usage : php tests/pages.php http://127.0.0.1 <pseudo> <mot de passe>   (sans identifiants : visiteur)
 */
require __DIR__ . '/client.php';
$c = new Client(rtrim($argv[1] ?? 'http://127.0.0.1', '/') . '/index.php');
if (isset($argv[3])) $c->post('?page=login&op=login', ['pseudo' => $argv[2], 'passwd' => $argv[3]]);

$file = [];
foreach (glob(__DIR__ . '/../include/files/*.php') as $f) $file[] = '?page=' . basename($f, '.php');
$vus = []; $ko = 0; $fin = microtime(true) + 50;
while ($file && count($vus) < 600 && microtime(true) < $fin) {
    $q = array_shift($file);
    // Une seule visite par combinaison page + op + noms de paramètres.
    parse_str(ltrim($q, '?'), $p);
    ksort($p);
    $cle = ($p['page'] ?? '') . '|' . (is_string($p['op'] ?? '') ? $p['op'] ?? '' : '') . '|' . implode(',', array_keys($p));
    if (isset($vus[$cle])) continue;
    // Pas d'action destructrice ni de déconnexion pendant la visite.
    if (preg_match('/^(del|sup|vid|raz|reset|logout|gen|start|clot|do_|up|add|modif)/i', (string)($p['op'] ?? '')) || isset($p['lang'])) continue;
    $vus[$cle] = 1;
    $c->get($q);
    if (!$c->complete()) { $ko++; echo "KO $c->code $q : ..." . substr(preg_replace('/\s+/', ' ', strip_tags($c->body)), -90) . "\n"; }
    preg_match_all('/(?:href|action)=["\']?(?:index\.php)?(\?page=[^"\'\s>]+)/i', $c->body, $m);
    foreach ($m[1] as $l) $file[] = str_replace('&amp;', '&', $l);
}
echo count($vus) . " pages visitées, $ko en échec" . ($file ? ', visite interrompue' : '') . "\n";
exit($ko ? 1 : 0);
