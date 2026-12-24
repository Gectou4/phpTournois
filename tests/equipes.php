<?php
/*
 * Courriels, avatars, langues, thèmes, et un tournoi par équipes à double élimination dont les managers saisissent les scores.
 * À lancer sur une base jetable, avec Mailpit sous le nom « mail » :
 *   docker compose -f compose.yaml -f tests/compose.mail.yaml up -d --wait
 *   php tests/equipes.php http://127.0.0.1 <admin> <mot de passe>
 */
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/client.php';
chdir(__DIR__ . '/..');
$mdp = bin2hex(random_bytes(6));
$mdpEquipe = bin2hex(random_bytes(6));
$_SERVER['PHP_SELF'] = 'test';
require 'config.php';
$sql = new mysqli($dbhost, $dbuser, $dbpass, $dbname, (int)$dbport);
$sql->query("SET SESSION sql_mode=''");
$val = function (string $q) use ($sql) { $r = $sql->query($q)->fetch_row(); return $r ? $r[0] : null; };
$ko = 0; $n = 0;
$ok = function (bool $vrai, string $quoi) use (&$ko, &$n) { $n++; if (!$vrai) $ko++; echo ($vrai ? 'ok  ' : 'KO  ') . "$quoi\n"; };
$courriel = function (string $a) {
    $l = json_decode((string)@file_get_contents('http://mail:8025/api/v1/search?query=' . rawurlencode("to:$a")));
    return empty($l->messages) ? '' : json_decode(file_get_contents('http://mail:8025/api/v1/message/' . $l->messages[0]->ID))->HTML;
};
$entrer = function (string $pseudo, string $mdp) use ($argv) {
    $c = new Client(rtrim($argv[1], '/') . '/index.php');
    $c->post('?page=login&op=login', ['pseudo' => $pseudo, 'passwd' => $mdp]);
    return $c;
};
$connecte = fn(Client $c) => !str_contains($c->get('?page=accueil'), 'name="passwd"');
$a = $entrer($argv[2], $argv[3]);

echo "-- Courriels\n";
$sql->query("UPDATE phpt_config SET mail='S', smtpserver='mail', emailinscription='site@example.org', emailcontact='site@example.org', inscription_joueur_email=1, avatar_upload=1");
$inscrire = function (string $p) use ($mdp, $argv) {
    $c = new Client(rtrim($argv[1], '/') . '/index.php');
    $c->post('?page=joueurs&op=do_inscription', ['pseudo' => $p, 'passwd' => $mdp, 'passwd2' => $mdp, 'nom' => 'N', 'prenom' => 'P', 'email' => strtolower($p) . '@example.org', 'age' => '30', 'ville' => 'V', 'origine' => 'FR', 'langue' => 'francais', 'steamid' => 'STEAM_0:0:00000', 'nosteam' => 'nosteam', 'ok' => '1']);
    return $c;
};
$c = $inscrire('Capa');
$id = $val("SELECT id FROM phpt_joueurs WHERE pseudo='Capa'");
$etat = fn() => $val("SELECT etat FROM phpt_joueurs WHERE pseudo='Capa'");
$ok($etat() === 'M', "compte en attente d'activation");
$c->get('?page=joueurs&op=activation&key=' . base64_encode((string)($id + 10000)));
$c->get("?page=joueurs&op=activation&id=$id&key=0000000000000000");
$ok($etat() === 'M', 'activation sans la bonne clé refusée');
$lien = preg_match('/href="[^"]*(\?page=joueurs[^"]+)"/', $courriel('capa@example.org'), $m) ? html_entity_decode($m[1]) : '';
$c->get($lien);
$ok($lien !== '' && $etat() === 'I', 'activation par le lien reçu');
$c->post('?page=joueurs&op=do_envoi_passwd', ['pseudo' => 'Capa', 'code' => '']);
$ok(preg_match('/\b[0-9a-f]{16}\b/', $courriel('capa@example.org'), $m) === 1, 'code de réinitialisation reçu');
$code = $m[0] ?? '';
$c->post('?page=joueurs&op=do_envoi_passwd', ['pseudo' => 'Capa', 'code' => 'ffffffffffffffff']);
$ok($connecte($entrer('Capa', $mdp)), 'mauvais code refusé');
$c->post('?page=joueurs&op=do_envoi_passwd', ['pseudo' => 'Capa', 'code' => $code]);
$texte = strip_tags(str_replace('<', ' <', $courriel('capa@example.org')));
$ok(!$connecte($entrer('Capa', $mdp)), 'mot de passe remplacé');
preg_match_all('/\S{12,}/', $texte, $m);
$ok((bool)array_filter($m[0], fn($x) => $connecte($entrer('Capa', $x))), 'connexion avec le mot de passe reçu');
$sql->query("DELETE FROM phpt_login_essais");
$a->post('?page=mailing&op=envoi', ['destinataires' => "$id", 'titre' => "L'info", 'contenu' => "C'est [b]parti[/b]", 'email' => '1', 'messagerie' => '1']);
$ok(str_contains($courriel('capa@example.org'), "C'est <"), 'envoi groupé');
$sql->query("UPDATE phpt_config SET inscription_joueur_email=0");

echo "-- Avatars\n";
$capa = $inscrire('Avatar'); $capa = $entrer('Avatar', $mdp);
$ida = $val("SELECT id FROM phpt_joueurs WHERE pseudo='Avatar'");
$im = imagecreatetruecolor(20, 20); imagepng($im, '/tmp/a.png');
file_put_contents('/tmp/b.php', '<?php echo 1;');
$capa->post("?page=avatars&op=modify&mode=J&id=$ida", ['avatar' => new CURLFile('/tmp/b.php', 'image/png', 'b.php')]);
$ok($val("SELECT avatar_type FROM phpt_joueurs WHERE id=$ida") === 'N', 'fichier PHP déguisé refusé');
$capa->post("?page=avatars&op=modify&mode=J&id=$ida", ['avatar' => new CURLFile('/tmp/a.png', 'image/png', 'a.png')]);
$f = $val("SELECT avatar FROM phpt_joueurs WHERE id=$ida");
$ok($f && is_file("images/avatars/$f") && str_ends_with($f, '.png'), 'image PNG acceptée');
$capa->post("?page=avatars&op=modify&mode=J&id=$ida", ['avatarurl' => 'http://mail:8025/x.png']);
$ok($val("SELECT avatar FROM phpt_joueurs WHERE id=$ida") === $f && str_contains($capa->body, 'connexion') || str_contains($capa->body, 'Connexion'), 'adresse interne refusée');

echo "-- Langues et thèmes\n";
foreach (['francais', 'english', 'italiano'] as $l) foreach (['phpTG4', 'phptournois'] as $th) {
    $sql->query("UPDATE phpt_config SET default_lang='$l', default_theme='$th'");
    $x = new Client(rtrim($argv[1], '/') . '/index.php');
    foreach (['index', 'joueurs', 'login', 'news', 'tournois'] as $p) { $x->get("?page=$p&lang=$l"); if (!$x->complete()) $ok(false, "$l $th $p"); }
    $ok(str_contains($x->body, "themes/$th"), "$l, $th");
}
$sql->query("UPDATE phpt_config SET default_lang='francais', default_theme='phpTG4'");

echo "-- Tournoi par équipes\n";
$eq = $man = [];
foreach ([1, 2, 3, 4] as $i) {
    $inscrire("Manager$i"); $man[$i] = $entrer("Manager$i", $mdp);
    $man[$i]->post('?page=equipes&op=do_inscription', ['nom' => "L'équipe $i", 'tag' => "T'$i", 'passwd' => $mdpEquipe, 'email' => "e$i@example.org", 'origine' => 'FR']);
    $eq[$i] = $val("SELECT id FROM phpt_equipes WHERE tag='T\\'$i'");
}
$ok(count(array_filter($eq)) === 4, 'quatre équipes créées par leur manager');
$sql->query("UPDATE phpt_equipes SET etat='V'");
$capa->post('?page=equipes&op=do_rejoindre', ['id' => $eq[1], 'jeux' => '2', 'passwd' => 'faux']);
$ok($val("SELECT COUNT(*) FROM phpt_appartient WHERE joueur=$ida") == 0, "mauvais mot de passe d'équipe refusé");
$capa->post('?page=equipes&op=do_rejoindre', ['id' => $eq[1], 'jeux' => '2', 'passwd' => $mdpEquipe]);
$ok($val("SELECT COUNT(*) FROM phpt_appartient WHERE joueur=$ida") > 0, "joueur dans l'équipe");
$a->post('?page=tournois&op=add', ['nom' => 'Coupe', 'type' => 'E', 'jeux' => '2', 'modeequipe' => 'E', 'modematchscore' => 'R', 'nbplaces' => '4']);
$t = $val("SELECT MAX(id) FROM phpt_tournois");
$a->get("?page=tournois&op=modify&id=$t&id_tournois=$t");
$a->get("?page=tournois&op=elimination&id=$t&value=D");
$a->get("?page=tournois&op=winner&id=$t&value=2");
$a->get("?page=tournois&op=looser&id=$t&value=2");
$sql->query("UPDATE phpt_tournois SET modescore='J', modeinscription='J' WHERE id=$t");
foreach ($man as $i => $m) $m->get("?page=inscriptions&op=sinscire&id=$t&equipe=$eq[$i]&id_tournois=$t");
$ok($val("SELECT COUNT(*) FROM phpt_participe WHERE tournois=$t") == 4, "équipes inscrites par leur manager");
$capa->get("?page=inscriptions&op=sinscire&id=$t&equipe=$eq[2]");
foreach ($eq as $i => $e) $sql->query("UPDATE phpt_participe SET seed=$i WHERE tournois=$t AND equipe=$e");
$a->get('?page=tournois&op=cloturer_inscriptions');
$a->get('?page=finales&op=admin');
$a->get('?page=finales&op=seed');
$a->get('?page=tournois&op=valider_finales');
$a->get('?page=matchs_finales&op=generate');
$ok($val("SELECT status FROM phpt_tournois WHERE id=$t") === 'F', 'arbre validé');
$rang = array_flip($eq); $joues = 0; $refus = false;
for ($tour = 0; $tour < 8; $tour++) {
    $r = $sql->query("SELECT * FROM phpt_matchs WHERE tournois=$t AND status!='T' AND equipe1>0 AND equipe2>0")->fetch_all(MYSQLI_ASSOC);
    if (!$r) break;
    foreach ($r as $m) {
        $sql->query("INSERT INTO phpt_manches (matchi,map,score1,score2,status) VALUES ($m[id],'de_nuke',0,0,'A')");
        $mc = $sql->insert_id;
        $sql->query("UPDATE phpt_matchs SET status='D', report=0 WHERE id=$m[id]");
        $un = $rang[$m['equipe1']] < $rang[$m['equipe2']];
        $man[$rang[$m['equipe1']]]->post('?page=matchs_gestion&op=modify_report', ['id' => $m['id'], "map_$mc" => 'de_nuke', "score1_$mc" => $un ? 13 : 5, "score2_$mc" => $un ? 5 : 13]);
        // Celui qui a saisi le score ne peut pas le valider lui-même.
        $man[$rang[$m['equipe1']]]->post('?page=matchs_gestion&op=valider_report', ['id' => $m['id'], 'op2' => 'valider']);
        if ($val("SELECT status FROM phpt_matchs WHERE id=$m[id]") !== 'V') $refus = true;
        $man[$rang[$m['equipe2']]]->post('?page=matchs_gestion&op=valider_report', ['id' => $m['id'], 'op2' => 'valider']);
        if ($val("SELECT status FROM phpt_matchs WHERE id=$m[id]") === 'T') $joues++;
    }
}
$ok(!$refus, 'un score attend la validation de l\'adversaire');
$ok($joues === 6, "double élimination à 4 : 6 matchs joués (obtenu : $joues)");
$gf = $sql->query("SELECT equipe1,equipe2,status FROM phpt_matchs WHERE tournois=$t AND type='W' AND finale=0")->fetch_row();
$ok($gf === [$eq[1], $eq[2], 'T'], 'grande finale entre les équipes 1 et 2');
foreach (['matchs_finales', 'matchs_liste', "equipes&id=$eq[1]", 'matchs_calendrier', 'finales', 'inscriptions'] as $p) { $a->get("?page=$p&id_tournois=$t"); if (!$a->complete()) $ok(false, "page $p"); }
$ok(str_contains($a->get('?page=matchs_finales'), "T'1"), 'arbre affiché');

echo "\n$n vérifications, $ko en échec\n";
exit($ko ? 1 : 0);
