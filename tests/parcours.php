<?php
/*
 * Parcours complets : comptes, sécurité, tournoi avec poules puis arbre final.
 * À lancer sur une base jetable :  php tests/parcours.php http://127.0.0.1 <admin> <mot de passe>
 */
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/client.php';
chdir(__DIR__ . '/..');
$_SERVER['PHP_SELF'] = 'test';
require 'config.php';
$sql = new mysqli($dbhost, $dbuser, $dbpass, $dbname, (int)$dbport);
$sql->query("SET SESSION sql_mode=''");
$val = function (string $q) use ($sql) { $r = $sql->query($q)->fetch_row(); return $r ? $r[0] : null; };
$col = function (string $q) use ($sql) { return array_column($sql->query($q)->fetch_all(), 0); };

$racine = rtrim($argv[1], '/');
$nouveau = fn() => new Client($racine . '/index.php');
$brut = new Client($racine);
$ko = 0; $n = 0;
$ok = function (bool $vrai, string $quoi) use (&$ko, &$n) { $n++; if (!$vrai) $ko++; echo ($vrai ? 'ok  ' : 'KO  ') . "$quoi\n"; };
$connecte = fn(Client $c) => !str_contains($c->get('?page=accueil'), 'name="passwd"');

echo "-- Connexion\n";
$a = $nouveau();
$ok(!$connecte($a), 'visiteur non connecté');
$a->post('?page=login&op=login', ['pseudo' => $argv[2], 'passwd' => $argv[3]]);
$ok($connecte($a), 'administrateur connecté');
$ok(str_starts_with($val("SELECT passwd FROM phpt_joueurs WHERE id=1"), '$argon2id$'), 'mot de passe en Argon2id');
$cookie = implode("\n", $a->cookies());
$ok(str_contains($cookie, 'phpt_session') && str_contains($cookie, '#HttpOnly_') && !str_contains($cookie, 'phpt_m_id'), 'jeton de session HttpOnly');

echo "-- Droits\n";
$v = $nouveau();
$admin = fn(Client $c, string $extra = '') => str_contains($c->get('?page=joueurs&op=admin' . $extra), 'op=add');
$ok($admin($a), "l'administrateur voit l'administration");
$ok(!$admin($v), 'pas le visiteur');
$ok(!$admin($v, '&grade[a]=a&s_joueur=1&grade[z]=z'), 'pas avec ?grade[a]=a');
foreach (['tournois&op=add&nom=pirate&nbplaces=4', 'news&op=add_news&titre=pirate&contenu=x', 'joueurs&op=add&pseudo=pirate'] as $q) $v->get("?page=$q&grade[a]=a");
$ok($val("SELECT COUNT(*) FROM phpt_tournois WHERE nom='pirate'") + $val("SELECT COUNT(*) FROM phpt_joueurs WHERE pseudo='pirate'") == 0, 'aucune écriture par un visiteur');
$ok(!in_array('', $col("SELECT passwd FROM phpt_joueurs WHERE id=1")) && $val("SELECT COUNT(*) FROM phpt_joueurs WHERE id<0 AND passwd!=''") == 0, 'comptes livrés sans mot de passe connu');

echo "-- Entrées hostiles\n";
$v->get('?page=accueil&lang=../../config');
$ok($v->complete(), 'langue inexistante ignorée');
$avant = $val("SELECT COUNT(*) FROM phpt_joueurs");
foreach (["1 OR 1=1", "1' OR '1'='1", "-1 UNION SELECT passwd FROM phpt_joueurs", "1;DROP TABLE phpt_news"] as $x)
    foreach (['joueurs&id=', 'equipes&id=', 'tournois&op=select&id=', 'news&id=', 'forum&op=viewtopic&topid=', 'ladder&op=view&lad_id=', 'matchs_report&op=report&id='] as $p) {
        $v->get("?page=$p" . rawurlencode($x));
        if (str_contains($v->body, '$argon2id$')) $ok(false, "fuite par $p$x");
    }
$v->post('?page=search&op=searching', ['search' => "x' OR '1'='1", 'type' => 'joueurs']);
$ok($val("SELECT COUNT(*) FROM phpt_joueurs") === $avant && $val("SHOW TABLES LIKE 'phpt_news'") !== null, 'injections SQL sans effet');
foreach (['/install.php', '/update.php', '/config.php', '/db/g4.php', '/docker/setup.php', '/include/functions.inc.php', '/vendor/autoload.php', '/tests/client.php', '/composer.json'] as $f) {
    $brut->get($f);
    if ($brut->code < 400) $ok(false, "$f accessible ($brut->code)");
}
file_put_contents('images/avatars/essai.php', '<?php echo "EXEC" . "UTE";');
$brut->get('/images/avatars/essai.php');
$ok($brut->code === 403 && !str_contains($brut->body, 'EXECUTE'), 'fichier PHP déposé non exécuté');
unlink('images/avatars/essai.php');

echo "-- Comptes\n";
$mdp = "L'été \"42\" \\o/";
$mdp2 = bin2hex(random_bytes(6));
$mdp3 = bin2hex(random_bytes(6));
$j = $nouveau();
$j->post('?page=joueurs&op=do_inscription', ['pseudo' => "D'Artagnan", 'passwd' => $mdp, 'passwd2' => $mdp, 'nom' => 'Dé', 'prenom' => 'Jo', 'email' => 'dartagnan@example.org', 'age' => '30', 'ville' => 'Auch', 'origine' => 'FR', 'langue' => 'francais', 'steamid' => 'STEAM_0:0:00000', 'nosteam' => 'nosteam', 'ok' => '1']);
$idj = $val("SELECT id FROM phpt_joueurs WHERE email='dartagnan@example.org'");
$ok($idj !== null, "inscription d'un joueur");
$j->post('?page=login&op=login', ['pseudo' => "D'Artagnan", 'passwd' => $mdp]);
$ok($connecte($j), 'connexion avec apostrophes, guillemets et accents');
$ok(!$admin($j), "un joueur n'a pas l'administration");
$j->post('?page=joueurs&op=do_change_passwd', ['pass' => 'faux', 'nv_pass' => 'n', 'nv_pass2' => 'n']);
$j2 = $nouveau(); $j2->post('?page=login&op=login', ['pseudo' => "D'Artagnan", 'passwd' => $mdp]);
$ok($connecte($j2), 'mauvais ancien mot de passe refusé');
$j->post('?page=joueurs&op=do_change_passwd', ['pass' => $mdp, 'nv_pass' => $mdp2, 'nv_pass2' => $mdp2]);
$ok($connecte($j) && !$connecte($j2), 'changement : les autres sessions sont fermées');
$sql->query("UPDATE phpt_joueurs SET passwd='" . md5($mdp3) . "' WHERE id=$idj");
$j->get('?page=index&op=logout');
$ok(!$connecte($j), 'déconnexion');
$j->post('?page=login&op=login', ['pseudo' => "D'Artagnan", 'passwd' => $mdp3]);
$ok($connecte($j) && str_starts_with($val("SELECT passwd FROM phpt_joueurs WHERE id=$idj"), '$argon2id$'), 'ancien MD5 accepté puis remplacé');

// Le mot de passe change entre la vérification et le remplacement du MD5 : le verrou force cet ordre.
$pendant = function (string $nouveau) use ($sql, $racine, $idj, $mdp3) {
    $sql->query("UPDATE phpt_joueurs SET passwd='" . md5($mdp3) . "' WHERE id=$idj");
    $sql->begin_transaction();
    $sql->query("UPDATE phpt_joueurs SET passwd='" . password_hash($nouveau, PASSWORD_ARGON2ID) . "' WHERE id=$idj");
    $h = curl_init("$racine/index.php?page=login&op=login");
    curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_TIMEOUT => 20, CURLOPT_POSTFIELDS => http_build_query(['pseudo' => "D'Artagnan", 'passwd' => $mdp3])]);
    $m = curl_multi_init();
    curl_multi_add_handle($m, $h);
    $attend = false; $fin = microtime(true) + 10;
    do {
        curl_multi_exec($m, $actif);
        $attend = (int)$sql->query("SELECT COUNT(*) FROM information_schema.processlist WHERE info LIKE 'UPDATE phpt_joueurs%'")->fetch_row()[0] > 0;
        usleep(5000);
    } while (!$attend && $actif && microtime(true) < $fin);
    $sql->commit();
    do { curl_multi_exec($m, $actif); curl_multi_select($m, 0.05); } while ($actif);
    // Un visiteur a aussi une session : seule compte celle qui appartient au joueur.
    preg_match('/phpt_session\t([0-9a-f]{64})/', implode("\n", curl_getinfo($h, CURLINFO_COOKIELIST)), $jeton);
    $joueur = $sql->query("SELECT joueur FROM phpt_sessions WHERE id='" . hash('sha256', $jeton[1] ?? '') . "'")->fetch_row();
    return [$attend, $joueur ? $joueur[0] == $idj : null];
};
$mdp4 = bin2hex(random_bytes(6));
[$attend, $entre] = $pendant($mdp4);
$passwd = $val("SELECT passwd FROM phpt_joueurs WHERE id=$idj");
$ok($attend && password_verify($mdp4, $passwd), "une connexion simultanée ne rétablit pas l'ancien mot de passe");
$ok($attend && $entre === false, "l'ancien mot de passe est alors refusé");
[$attend, $entre] = $pendant($mdp3);
$ok($attend && $entre, 'deux premières connexions simultanées sont acceptées');

echo "-- Tournoi\n";
$noms = ['Alpha', "L'Ours", 'Gamma', 'Delta'];
foreach ($noms as $p) $a->post('?page=joueurs&op=add', ['pseudo' => $p]);
$ids = $col("SELECT id FROM phpt_joueurs WHERE pseudo IN ('Alpha','L\\\\\\'Ours','L\\'Ours','Gamma','Delta') ORDER BY id");
$ok(count($ids) === 4, 'quatre joueurs ajoutés');
$a->post('?page=tournois&op=add', ['nom' => "Coupe d'hiver", 'type' => 'T', 'jeux' => '2', 'modeequipe' => 'J', 'modematchscore' => 'R', 'nbplaces' => '8']);
$t = $val("SELECT MAX(id) FROM phpt_tournois");
$ok($t !== null && $a->get("?page=tournois&op=modify&id=$t&id_tournois=$t") && $a->complete(), 'tournoi créé');
$a->get("?page=tournois&op=poules&id=$t&value=1");
$a->get("?page=tournois&op=winner&id=$t&value=2");
$post = [];
foreach ($ids as $i => $id) $post += ["id_$id" => $id, "participe_$id" => '1', "seed_$id" => $i + 1];
$a->post('?page=inscriptions&op=modify', $post);
$ok($val("SELECT COUNT(*) FROM phpt_participe WHERE tournois=$t") == 4, 'quatre inscrits');
$statut = fn() => $val("SELECT status FROM phpt_tournois WHERE id=$t");
$a->get('?page=tournois&op=cloturer_inscriptions');
$ok($statut() === 'G', 'inscriptions closes');
$a->get('?page=poules&op=random');
$a->get('?page=tournois&op=valider_poules');
$a->get('?page=matchs_poules&op=generate');
$ok($statut() === 'P' && $val("SELECT COUNT(*) FROM phpt_matchs WHERE tournois=$t AND type='P' AND equipe1>0 AND equipe2>0") == 6, 'poule de 4 : 6 matchs');
$a->get('?page=matchs_poules&op=generate');
$ok($val("SELECT COUNT(*) FROM phpt_matchs WHERE tournois=$t AND type='P'") == 6, 'nouvelle génération sans doublon');

// Le joueur le mieux classé (plus petit id) gagne toujours 16-7.
$jouer = function (string $type) use ($a, $sql, $t, $ok) {
    $r = $sql->query("SELECT * FROM phpt_matchs WHERE tournois=$t AND type='$type' AND status!='T' AND equipe1>0 AND equipe2>0 ORDER BY id")->fetch_all(MYSQLI_ASSOC);
    foreach ($r as $m) {
        $un = $m['equipe1'] < $m['equipe2'];
        $a->post('?page=matchs_gestion&op=modify', ['id' => $m['id'], 'equipe1' => $m['equipe1'], 'equipe2' => $m['equipe2'], 'status' => 'T',
            'statusequipe' => $m['statusequipe'], 'serveur' => '0', 'date' => '24/12/2026 21:00', 'map_0' => 'de_dust2', 'score1_0' => $un ? 16 : 7, 'score2_0' => $un ? 7 : 16, 'mancheencours' => '0']);
        if (!$a->complete()) $ok(false, "saisie du match $m[id]");
    }
    return count($r);
};
$ok($jouer('P') === 6 && $val("SELECT COUNT(*) FROM phpt_matchs WHERE tournois=$t AND type='P' AND status='T'") == 6, 'scores de poule saisis');
$ok(str_contains($a->get('?page=poules'), 'Alpha') && $a->complete(), 'classement de poule affiché');
$a->get('?page=tournois&op=terminer_poules');
$a->get('?page=finales&op=admin');
$ok($val("SELECT COUNT(*) FROM phpt_matchs WHERE tournois=$t AND type='W' AND finale=2") == 2, 'demi-finales créées');
$a->get('?page=finales&op=seed');
$paires = $sql->query("SELECT equipe1,equipe2 FROM phpt_matchs WHERE tournois=$t AND type='W' AND finale=2 ORDER BY numero")->fetch_all();
$rang = array_flip($ids);
$ok(count($paires) === 2 && array_sum(array_map(fn($p) => ($rang[$p[0]] ?? 9) + ($rang[$p[1]] ?? 9) === 3 ? 1 : 0, $paires)) === 2, 'têtes de série : 1-4 et 2-3');
$a->get('?page=tournois&op=valider_finales');
$a->get('?page=matchs_finales&op=generate');
$jouer('W');
$f = $sql->query("SELECT * FROM phpt_matchs WHERE tournois=$t AND type='W' AND finale=1")->fetch_assoc();
$ok($f && [$f['equipe1'], $f['equipe2']] == [$ids[0], $ids[1]], 'finale : les deux gagnants avancent');
$ok($jouer('W') === 1, 'finale jouée');
$a->get('?page=tournois&op=terminer_tournois');
$ok($statut() === 'T', 'tournoi terminé');
foreach (['matchs_finales', 'matchs_poules', 'matchs_liste', 'finales', 'poules', 'matchs_calendrier', 'inscriptions', 'arbitre', 'matchs_finales&op=admin', "joueurs&id=$ids[1]"] as $p) {
    $v->get("?page=$p&id_tournois=$t");
    $a->get("?page=$p&id_tournois=$t");
    if (!$a->complete()) $ok(false, "page $p après le tournoi");
}
$ok(str_contains($a->get('?page=matchs_finales'), 'Alpha'), 'arbre final affiché');
$a->get('?page=matchs_finales_exp');
$ok(str_contains($v->get("?page=e&id=f_$t"), 'Alpha'), "export de l'arbre");

echo "-- Contenus\n";
$a->post('?page=news&op=add_news', ['titre' => "L'annonce", 'contenu' => "Ça marche : [b]été[/b] 🎮 <script>alert(1)</script><b OnClick=alert(2)>gras</b>[img]x ONERROR=alert(3)[/img][url=javascript:alert(4)]l[/url]"]);
$p = $v->get('?page=news');
$ok(str_contains($p, "L'annonce") && str_contains($p, 'été') && str_contains($p, '🎮'), 'actualité avec accents et émoji');
$ok(!preg_match('/<script>alert|onclick=.?alert\(2|onerror=.?alert|href=.?javascript:alert/i', $p) && str_contains($p, 'gras'), 'scripts neutralisés dans une actualité');
$ok((bool)preg_match('#<(b|strong|span)[^>]*>été</#u', $p), 'BBCode rendu');
$j->post('?page=shoutbox&op=addshout', ['contenu' => "J'arrive <img src=x onerror=alert(1)>"]);
$ok(str_contains($p = $v->get('?page=shoutbox&op=archive'), "J'arrive") && !str_contains($p, '<img src=x'), 'shoutbox');

echo "-- Essais de connexion\n";
$b = $nouveau();
for ($i = 0; $i < 10; $i++) $b->post('?page=login&op=login', ['pseudo' => 'Alpha', 'passwd' => "x$i"]);
$b->post('?page=login&op=login', ['pseudo' => $argv[2], 'passwd' => $argv[3]]);
$ok(!$connecte($b), 'connexion bloquée après 10 échecs');
$sql->query("DELETE FROM phpt_login_essais");

echo "\n$n vérifications, $ko en échec\n";
exit($ko ? 1 : 0);
