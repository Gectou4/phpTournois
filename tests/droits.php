<?php
/*
 * Droits : ce qu'un visiteur, un joueur ou un adversaire ne doit pas pouvoir faire. Comprend une rencontre d'échelle complète.
 * À lancer sur une base jetable :  php tests/droits.php http://127.0.0.1 <admin> <mot de passe>
 */
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/client.php';
chdir(__DIR__ . '/..');
$mdp = bin2hex(random_bytes(6));
$_SERVER['PHP_SELF'] = 'test';
require 'config.php';
require 'include/security.inc.php';
$sql = new mysqli($dbhost, $dbuser, $dbpass, $dbname, (int)$dbport);
$sql->set_charset('utf8mb4');
$sql->query("SET SESSION sql_mode=''");
$val = function (string $q) use ($sql) { $r = $sql->query($q)->fetch_row(); return $r ? $r[0] : null; };
$ko = 0; $n = 0;
$ok = function (bool $vrai, string $quoi) use (&$ko, &$n) { $n++; if (!$vrai) $ko++; echo ($vrai ? 'ok  ' : 'KO  ') . "$quoi\n"; };
$client = fn() => new Client(rtrim($argv[1], '/') . '/index.php');
$entrer = function (string $pseudo, string $mdp) use ($client) { $c = $client(); $c->post('?page=login&op=login', ['pseudo' => $pseudo, 'passwd' => $mdp]); return $c; };
$hash = $sql->real_escape_string(phpt_password_hash($mdp));
$creer = function (string $p) use ($mdp, $sql, $hash, $entrer) {
    $e = $sql->real_escape_string($p);
    $id = (int)$sql->query("SELECT MAX(id)+1 FROM phpt_joueurs")->fetch_row()[0];
    $sql->query("INSERT INTO phpt_joueurs (id,pseudo,passwd,email,origine,langue,etat,grade) VALUES ($id,'$e','$hash','x@example.org','FR','francais','I','z')");
    return [$id, $entrer($p, $mdp)];
};
$a = $entrer($argv[2], $argv[3]);
$v = $client();
[$i1, $j1] = $creer("O'Un"); [$i2, $j2] = $creer('Deux'); [$i3, $j3] = $creer('Trois');

echo "-- Forum\n";
$a->post('?page=forum&op=add_cat', ['titre' => 'Général', 'contenu' => 'Tout', 'idcat' => '1']);
$cat = $val("SELECT cattopic FROM phpt_forum WHERE cattitle='Général'");
$ok($cat !== null, 'catégorie créée par un administrateur');
$j1->post('?page=forum&op=add_topic', ['cattopic' => $cat, 'titre' => "L'essai", 'contenu' => 'Premier message']);
$m = $sql->query("SELECT id,topid FROM phpt_forum_message WHERE auteur=$i1")->fetch_assoc();
$ok($m !== null, 'sujet créé par un joueur');
$texte = fn() => $val("SELECT message FROM phpt_forum_message WHERE id=$m[id]");
$v->post('?page=forum&op=add_reply', ['topid' => $m['topid'], 'cattopic' => $cat, 'contenu' => 'anonyme']);
$ok($val("SELECT COUNT(*) FROM phpt_forum_message WHERE message='anonyme'") == 0, 'un visiteur ne répond pas');
foreach ([$v, $j2] as $x) foreach (['edit_reply', 'edit_reply2'] as $op) $x->post("?page=forum&op=$op&id=$m[id]", ['contenu' => 'pirate', 'titre' => 'pirate', 'topid' => $m['topid']]);
$ok($texte() === 'Premier message', "message non modifiable par un autre");
$j1->post("?page=forum&op=edit_reply&id=$m[id]", ['contenu' => 'Corrigé', 'topid' => $m['topid']]);
$ok($texte() === 'Corrigé', 'message modifiable par son auteur');
foreach ([$v, $j2] as $x) {
    foreach (['iwtl', 'dej_topic_end', 'deletereply2', 'deletereply'] as $op) $x->get("?page=forum&op=$op&topid=$m[topid]&id=$m[id]&new_cat=99");
    $x->post('?page=forum&op=add_cat', ['titre' => 'pirate', 'contenu' => 'x', 'idcat' => '1']);
    $x->post('?page=forum&op=edi_cat&id=1', ['titre' => 'pirate', 'contenu' => 'x', 'idcat' => '1']);
}
$ok($val("SELECT COUNT(*) FROM phpt_forum_message WHERE id=$m[id] AND cattopic='$cat' AND locking!=1") == 1 && $val("SELECT COUNT(*) FROM phpt_forum WHERE cattitle='pirate'") == 0, 'modération réservée aux modérateurs');
$a->get("?page=forum&op=iwtl&topid=$m[topid]");
$ok($val("SELECT locking FROM phpt_forum_message WHERE id=$m[id]") == 1, 'un administrateur verrouille');
$x = rawurlencode('x" onmouseover=alert(1) y="');
$p = $j2->get("?page=forum&op=read&topid=$m[topid]&cattopic=$cat$x&topic=TGVzc2Fp$x&titre=TGVzc2Fp$x");
$ok(!preg_match('/ onmouseover=alert/', $p), 'paramètres du forum neutralisés');
$a->get("?page=forum&op=deletereply2&topid=$m[topid]&cat=" . rawurlencode("</script><script>alert(1)</script>"));
$ok(!str_contains($a->body, '<script>alert(1)') && $val("SELECT COUNT(*) FROM phpt_forum_message WHERE id=$m[id]") == 0, 'sujet supprimé, redirection sûre');

echo "-- Équipes et FAQ\n";
$sql->query("INSERT INTO phpt_equipes (nom,tag,manager,etat,passwd) VALUES ('Une','UNE',$i1,'V','')");
$eq = $sql->insert_id;
$j2->post('?page=equipes&op=add_joueur', ['id' => $eq, 'joueur' => $i3, 'jeux' => '2']);
$ok($val("SELECT COUNT(*) FROM phpt_appartient WHERE equipe=$eq") == 0, "un joueur ne gère pas l'équipe d'un autre");
$j1->post('?page=equipes&op=add_joueur', ['id' => $eq, 'joueur' => $i3, 'jeux' => '2']);
$ok($val("SELECT COUNT(*) FROM phpt_appartient WHERE equipe=$eq AND joueur=$i3") > 0, 'le manager gère la sienne');
$sql->query("UPDATE phpt_config SET faq=0");
$ok(!str_contains($v->get('?page=faq&op=admin'), 'name="act"'), 'administration de la FAQ fermée aux visiteurs');
$sql->query("UPDATE phpt_config SET faq=1");

echo "-- Échelle\n";
$sql->query("INSERT INTO phpt_ladder_data (ladder_name,ladder_type,jeux,reglement,maps,def_pts,s_manche,s_round,s_frag,f_manche_win,f_manche_loose,f_round_win,f_round_loose,manche) VALUES ('Échelle','1','cstrike','','de_dust2','1000','1','1','0','10','-5','0','0','1')");
$l = $sql->insert_id;
$j1->get("?page=ladder&op=join_lad&lad_id=$l"); $j2->get("?page=ladder&op=join_lad&lad_id=$l");
$ok($val("SELECT COUNT(*) FROM phpt_lad_part WHERE ladder_id=$l") == 2, 'deux joueurs inscrits');
$j1->get("?page=ladder&op=duel&lad_id=$l&d=$i2");
$ok($j1->complete(), 'formulaire de défi');
$d = ['j' => '24', 'm' => '12', 'a' => '26', 'h' => '21', 'min' => '00', 'server' => 'S', 'maps' => 'de_dust2', 'map_s' => ['de_dust2'], 'manche' => '1', 'message' => "C'est parti"];
$j1->post('?page=ladder&op=do_duel', $d + ['lad_id' => $l, 'adv' => $i2]);
$r = $sql->query("SELECT * FROM phpt_ladder_match WHERE ladder_id=$l")->fetch_assoc();
$ok($r && $r['valide'] === 'D' && $r['j1'] == $i1 && $r['j2'] == $i2, 'défi lancé');
$mid = $r['id'] ?? 0;
$etat = fn() => $val("SELECT valide FROM phpt_ladder_match WHERE id=$mid");
foreach ([$v, $j3] as $x) { $x->post('?page=ladder&op=del_match_j', ['m_id' => $mid, 'lad_id' => $l]); $x->post('?page=ladder&op=do_agree_duel', ['m_id' => $mid, 'lad_id' => $l, 'choix3' => 'refuse', 'adv' => $i1]); }
$ok($etat() === 'D', "un tiers n'annule pas la rencontre");
$j2->get("?page=ladder&op=agree&lad_id=$l&m_id=$mid");
$ok($j2->complete(), 'page de réponse au défi');
$j2->post('?page=ladder&op=do_agree_duel', $d + ['m_id' => $mid, 'lad_id' => $l, 'choix1' => 'agree', 'adv' => $i1]);
$ok($etat() === 'B', 'défi accepté (état : ' . $etat() . ')');
$score = ['nb_manche' => '1', 'j1' => $i1, 'j2' => $i2, 's_round' => '1', 's_manche' => '1', 'f_manche_win' => '9999', 'maps1' => 'de_dust2', 'rs_j1_1' => '13', 'rs_j2_1' => '7', 'fairplay' => '5'];
$url = "?page=ladder&op=do_match_report&lad_id=$l&m_id=$mid";
foreach ([$v, $j3] as $x) $x->post($url, $score);
$ok($etat() === 'B', "un tiers ne saisit pas de score");
$j1->post($url, $score);
$ok($etat() === 'A', 'score saisi par le premier joueur');
$j1->post($url, $score + ['agree' => 'agree', 'save' => '0,0,0,0,13,0!']);
$ok($etat() === 'A', 'il ne le valide pas lui-même');
$j2->get("?page=ladder&op=match_report&lad_id=$l&m_id=$mid");
$ok($j2->complete(), 'page de validation');
$j2->post($url, $score + ['agree' => 'agree', 'save' => '0,0,0,0,0,13!']);
$pts = fn($i) => $val("SELECT pts FROM phpt_lad_part WHERE ladder_id=$l AND joueur_id=$i");
$ok($etat() === 'V' && $pts($i1) > $pts($i2) && $pts($i1) < 2000, "validé selon le score et le barème en base ({$pts($i1)} / {$pts($i2)})");
foreach (['list_lad', 'player_lad', 'match_lad', 'rules_lad', 'see_mylad', 'report_lad', 'match_report'] as $op) foreach ([$a, $j1] as $x) { $x->get("?page=ladder&op=$op&lad_id=$l&m_id=$mid"); if (!$x->complete()) $ok(false, "page $op"); }

echo "\n$n vérifications, $ko en échec\n";
exit($ko ? 1 : 0);
