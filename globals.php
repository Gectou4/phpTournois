<?php
/*
   +---------------------------------------------------------------------+
   | phpTournois                                                         |
   +---------------------------------------------------------------------+
   +---------------------------------------------------------------------+
   | phpTournoisG4 ©2005 by Gectou4 <Gectou4 Gectou4@hotmail.com>        |
   +---------------------------------------------------------------------+
         This version is based on phpTournois 3.5 realased by :
   | Copyright(c) 2001-2004 Li0n, RV, Gougou (http://www.phptournois.net)|
   +---------------------------------------------------------------------+
   | This file is part of phpTournois.                                   |
   |                                                                     |
   | phpTournois is free software; you can redistribute it and/or modify |
   | it under the terms of the GNU General Public License as published by|
   | the Free Software Foundation; either version 2 of the License, or   |
   | (at your option) any later version.                                 |
   |                                                                     |
   | phpTournois is distributed in the hope that it will be useful,      |
   | but WITHOUT ANY WARRANTY; without even the implied warranty of      |
   | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the       |
   | GNU General Public License for more details.                        |
   |                                                                     |
   | You should have received a copy of the GNU General Public License   |
   | along with AdminBot; if not, write to the Free Software Foundation, |
   | Inc., 59 Temple Place, Suite 330, Boston, MA  02111-1307  USA       |
   |                                                                     |
   +---------------------------------------------------------------------+
   | Authors: Li0n  <li0n@phptournois.net>                               |
   |          RV <rv@phptournois.net>                                    |
   |          Gougou                                                     |
   +---------------------------------------------------------------------+
*/

/*
 * Compatibilité : l'application a été écrite pour « magic_quotes » et « register_globals ».
 * Ces deux comportements sont recréés ici, avec des garde-fous.
 * Ne jamais retirer l'échappement sans avoir paramétré toutes les requêtes SQL.
 */

// PHPT_DEBUG=1 affiche toutes les erreurs ; sinon elles vont dans le journal du serveur.
if (getenv('PHPT_DEBUG')) {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

function phpt_addslashes($value)
{
    if (!is_array($value)) {
        return addslashes((string)$value);
    }
    $out = array();
    foreach ($value as $k => $v) {
        $out[is_int($k) ? $k : addslashes($k)] = phpt_addslashes($v);
    }
    return $out;
}

/**
 * Variables internes qu'une requête ne doit jamais pouvoir définir.
 * Sans cette liste, « ?grade[a]=a » suffisait pour devenir administrateur.
 */
function phpt_variable_protegee($name)
{
    static $interdites = array(
        'GLOBALS', 'this', 'argv', 'argc', 'config', 'mods', 'garde', 'grade', 'tournoi', 'compteur',
        'db', 'dbm4', 'dbab', 'dbdebug', 'Sess', 'Configs', 'useragent', 'phpver', 'logout', 'PHP_SELF', 'HTTP_USER_AGENT',
        'bbTags', 'htmlTags', 'xmlstack', 'xmlcurtag', 'file',
        'getLang', 'getTournois', 'm4url', 'aburl', 'pg_start', 'str', 's_joueur', 's_type', 's_lang', 's_theme', 's_tournois',
    );
    // Saisies légitimes de l'installeur, et de lui seul.
    static $base = array('dbhost', 'dbuser', 'dbpass', 'dbname', 'dbport', 'dbprefix');

    if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name)) return true;
    if ($name[0] === '_') return true;
    // Libellés de langue ($strXxx) : chargés plus tard, mais certains peuvent manquer.
    if (preg_match('/^str[A-Z_]/', $name)) return true;
    if (in_array($name, $base, true)) return !defined('PHPT_INSTALL');
    // Hors installation, « filename » est un paramètre normal (effacement de fichier).
    if (in_array($name, array('filename', 'filenamem4', 'filenameab'), true)) return defined('PHPT_INSTALL');
    return in_array($name, $interdites, true);
}

function make_globals($values)
{
    foreach ($values as $key => $val) {
        if (!phpt_variable_protegee((string)$key)) {
            $GLOBALS[$key] = $val;
        }
    }
}

$_GET = phpt_addslashes($_GET);
$_POST = phpt_addslashes($_POST);
$_COOKIE = phpt_addslashes($_COOKIE);
$_REQUEST = array_merge($_GET, $_POST);

// En-têtes fournis par le client : jamais utilisables tels quels en SQL ou en HTML.
foreach ($_SERVER as $phpt_k => $phpt_v) {
    if (is_string($phpt_v) && (strpos($phpt_k, 'HTTP_') === 0 || in_array($phpt_k, array('PHP_SELF', 'QUERY_STRING', 'REQUEST_URI'), true))) {
        $_SERVER[$phpt_k] = htmlspecialchars($phpt_v, ENT_QUOTES, 'UTF-8');
    }
}
unset($phpt_k, $phpt_v);

$grade = array_fill_keys(range('a', 'z'), '');
$PHP_SELF = isset($_SERVER['PHP_SELF']) ? $_SERVER['PHP_SELF'] : '';
$HTTP_USER_AGENT = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';

make_globals($_GET);
make_globals($_POST);
make_globals($_COOKIE);
