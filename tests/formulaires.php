<?php
/*
 * Envoie chaque formulaire du site, rempli de valeurs plausibles, et signale les pages qui ne vont pas au bout.
 * MODIFIE LES DONNÉES : uniquement sur une base jetable.
 * Usage : php tests/formulaires.php http://127.0.0.1 <admin> <mot de passe>
 */
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/client.php';
$c = new Client(rtrim($argv[1], '/') . '/index.php');
$c->post('?page=login&op=login', ['pseudo' => $argv[2], 'passwd' => $argv[3]]);

$file = [];
foreach (glob(__DIR__ . '/../include/files/*.php') as $f)
    foreach (['', '&op=admin', '&op=modify&id=1', '&id=1', '&op=admin&id=1'] as $x) $file[] = '?page=' . basename($f, '.php') . $x;
$vus = $envoyes = []; $ko = 0; $fin = microtime(true) + 75;
while ($file && microtime(true) < $fin) {
    $q = array_shift($file);
    if (isset($vus[$q])) continue;
    $vus[$q] = 1;
    $c->get($q);
    if (!$c->complete()) { $ko++; echo "KO $c->code GET $q\n"; }
    if ($c->body === '') continue;
    $doc = \Dom\HTMLDocument::createFromString($c->body, LIBXML_NOERROR, 'UTF-8');
    $lots = [];
    // Le HTML d'origine ferme souvent les formulaires trop tôt : on répartit les champs dans l'ordre du document.
    $n = -1;
    foreach ($doc->querySelectorAll('form,input,select,textarea') as $e) {
        $t = strtolower($e->localName);
        if ($t === 'form') { $lots[++$n] = [$e->getAttribute('action') ?: $q, []]; continue; }
        $nom = $e->getAttribute('name');
        if ($n < 0 || !$nom) continue;
        $v = $e->getAttribute('value') ?? '';
        $type = strtolower($e->getAttribute('type') ?? 'text');
        if ($t === 'select') { $o = $e->querySelector('option[selected]') ?? $e->querySelector('option:last-child'); $v = $o ? ($o->getAttribute('value') ?? $o->textContent) : ''; }
        elseif ($type === 'file') continue;
        elseif ($type === 'radio' && isset($lots[$n][1][$nom]) && !$e->hasAttribute('checked')) continue;
        elseif ($v === '' && $type !== 'hidden') $v = match (true) {
            (bool)preg_match('/mail/i', $nom) => 'essai' . count($envoyes) . '@example.org',
            (bool)preg_match('/url|site|stats/i', $nom) => 'http://example.org/',
            (bool)preg_match('/date/i', $nom) => '24/12/2026 21:00',
            (bool)preg_match('/nb|places|score|seed|age|port|pts|point|max|ordre|rang/i', $nom) => '4',
            (bool)preg_match('/pass/i', $nom) => 'secret',
            default => "Essai d'été " . count($envoyes),
        };
        if (str_ends_with($nom, '[]')) $lots[$n][1][substr($nom, 0, -2)][] = $v ?: '1'; else $lots[$n][1][$nom] = $v;
    }
    foreach ($lots as [$action, $champs]) {
        $action = preg_replace('/^(\.\/)?(index\.php)?/', '', $action);
        if (!str_starts_with($action, '?') || preg_match('/logout|page=(login|configuration|skin|mod_install)/', $action)) continue;
        parse_str(substr($action, 1), $p);
        $cle = ($p['page'] ?? '') . '|' . ($p['op'] ?? $champs['op'] ?? '') . '|' . implode(',', array_keys($champs));
        if (preg_match('/\|(del|sup|vid|raz|reset)/i', $cle) || isset($envoyes[$cle])) continue;
        $envoyes[$cle] = 1;
        $c->post($action, $champs);
        if (!$c->complete()) { $ko++; echo "KO $c->code POST $action (" . implode(',', array_keys($champs)) . ")\n"; }
        if (preg_match('/location\.href=\'(?:index\.php)?(\?[^\']+)/', $c->body, $m)) $file[] = $m[1];
    }
    preg_match_all('/href=["\']?(?:index\.php)?(\?page=[^"\'\s>]+)/i', $c->body, $m);
    foreach ($m[1] as $l) {
        $l = html_entity_decode($l);
        if (!preg_match('/op=(del|sup|vid|raz|reset|logout|terminer|clot|do_|up)|lang=|theme/i', $l) && count($vus) + count($file) < 900) $file[] = $l;
    }
}
echo count($vus) . ' pages, ' . count($envoyes) . " formulaires envoyés, $ko en échec" . ($file ? ', interrompu' : '') . "\n";
exit($ko ? 1 : 0);
