<?php
/*
 * Mise à niveau du schéma pour PHP 8.5. Sans effet si elle a déjà été appliquée.
 * Attend $db (connecté) et $dbprefix. Renvoie la liste des erreurs.
 */
$up_requetes = array(
    // Argon2id ne tient pas dans les 32 caractères prévus pour MD5.
    "ALTER TABLE {$dbprefix}joueurs MODIFY passwd varchar(255) default NULL, MODIFY ext_ip varchar(45) default NULL",
    "ALTER TABLE {$dbprefix}equipes MODIFY passwd varchar(255) NOT NULL default ''",
    "ALTER TABLE {$dbprefix}sessions MODIFY id varchar(64) NOT NULL default '0'",
    "CREATE TABLE IF NOT EXISTS {$dbprefix}login_essais (
        id int(11) NOT NULL auto_increment,
        ip varchar(45) NOT NULL default '',
        date int(11) NOT NULL default '0',
        PRIMARY KEY (id), KEY ip (ip)
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci",
    // Comptes techniques livrés avec un mot de passe MD5 identique partout : il est vidé.
    // Un mot de passe choisi depuis le portage (Argon2id) est conservé.
    "UPDATE {$dbprefix}joueurs SET passwd='', grade='z', admin='N' WHERE id=-2 AND LENGTH(passwd)=32",
    "UPDATE {$dbprefix}joueurs SET passwd='' WHERE id=-1 AND LENGTH(passwd)=32",
);

// Accents et émojis : tables encore en latin1 ou en utf8 sur trois octets.
$up_tables = $db->query("SELECT TABLE_NAME AS nom FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME LIKE '" . addcslashes($dbprefix, '_%\\') . "%' AND TABLE_COLLATION NOT LIKE 'utf8mb4%'");
while ($up_tables && $up_table = $up_tables->fetch_assoc()) {
    $up_requetes[] = "ALTER TABLE `{$up_table['nom']}` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci";
}

$up_erreurs = array();
foreach ($up_requetes as $up_requete) {
    if (!$db->query($up_requete)) $up_erreurs[] = $db->getError();
}

return $up_erreurs;
