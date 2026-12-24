<?php
// Installation ou mise à niveau non interactive, lancée au démarrage du conteneur.
if (PHP_SAPI !== 'cli') exit(1);

chdir(dirname(__DIR__));
$_SERVER['PHP_SELF'] = 'setup';
$config = array();
require 'config.php';
require 'db/mysql.inc.php';
require 'include/security.inc.php';

function echec($message)
{
    fwrite(STDERR, "phpTournois : $message\n");
    exit(1);
}

mysqli_report(MYSQLI_REPORT_OFF);
for ($essai = 1; ; $essai++) {
    $link = @mysqli_connect($dbhost, $dbuser, $dbpass, $dbname, (int)$dbport);
    if ($link) break;
    if ($essai >= 30) echec('base de données injoignable : ' . mysqli_connect_error());
    sleep(2);
}
mysqli_close($link);

$db = new database($dbhost, $dbuser, $dbpass, $dbname, $dbport);
$db->debug(0);
$db->connect();

// Cette table n'est créée qu'à la toute fin : elle marque une installation complète.
$marque = $db->query("SHOW TABLES LIKE '" . addcslashes($dbprefix, '_%\\') . "installation'");
if ($marque && $marque->num_rows > 0) {
    foreach (require 'db/up_php85.php' as $erreur) echec("mise à niveau : $erreur");
    echo "phpTournois : base à jour.\n";
    exit(0);
}

$tables = $db->query("SHOW TABLES LIKE '" . addcslashes($dbprefix, '_%\\') . "joueurs'");
if ($tables && $tables->num_rows > 0) {
    // Base importée d'un ancien site : on la met à niveau sans toucher aux données.
    foreach (require 'db/up_php85.php' as $erreur) echec("mise à niveau : $erreur");
} else {
    require 'db/g4.php';
    foreach (explode(';', $req) as $requete) {
        if (trim($requete) === '') continue;
        if (!$db->query($requete)) echec('installation : ' . $db->getError());
    }

    $pseudo = getenv('PHPT_ADMIN_USER') ?: 'admin';
    $email = getenv('PHPT_ADMIN_EMAIL') ?: 'admin@example.org';
    $motdepasse = getenv('PHPT_ADMIN_PASSWORD') ?: '';
    $genere = ($motdepasse === '');
    if ($genere) $motdepasse = bin2hex(random_bytes(8));

    $nom = addslashes(getenv('PHPT_SITE_NAME') ?: 'phpTournois');
    $url = addslashes(getenv('PHPT_SITE_URL') ?: 'http://localhost:8090');
    if (!$db->query("UPDATE {$dbprefix}config SET nomsite='$nom', urlsite='$url'")
        || !$db->query("UPDATE {$dbprefix}joueurs SET pseudo='" . addslashes($pseudo) . "', email='" . addslashes($email)
            . "', passwd='" . phpt_password_hash(addslashes($motdepasse)) . "' WHERE id=1")) {
        echec('compte administrateur : ' . $db->getError());
    }

    echo "phpTournois : installation terminée.\n";
    echo "  Site           : " . stripslashes($url) . "\n";
    echo "  Administrateur : $pseudo\n";
    echo $genere
        ? "  Mot de passe   : $motdepasse   (généré, affiché une seule fois : à changer après connexion)\n"
        : "  Mot de passe   : celui de PHPT_ADMIN_PASSWORD\n";
}

if (!$db->query("CREATE TABLE {$dbprefix}installation (date int(11) NOT NULL)")
    || !$db->query("INSERT INTO {$dbprefix}installation VALUES ('" . time() . "')")) {
    echec($db->getError());
}
