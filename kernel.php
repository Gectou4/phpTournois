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

if (strpos(strtolower($_SERVER['PHP_SELF']), 'kernel.php') !== false) {
    die ('You cannot open this page directly');
}

/*** inclusion des globals ***/
include('globals.php');

/*** chargement de la classe base de donnée ***/
include('db/mysql.inc.php');

/*** chargement du fichier de fonctions ***/
include('include/functions.inc.php');

function verif($var)
{
    return !empty($var);
}

/*** chargement de la configuration statique***/
$config = array();
$mods = array();
$garde = array();

include('config.php');

if (!defined("PHPTOURNOIS_INSTALLED")) {
    header("Location: install.php");
    die();
}

if (!isset($op) || !is_string($op)) $op = '';
if (!isset($page) || !is_string($page)) $page = '';

/** Langue ou thème installé, sinon la valeur par défaut : ces noms servent à inclure des fichiers. */
function phpt_langue($lang, $defaut = 'francais')
{
    return is_string($lang) && preg_match('/^[a-z]+$/', $lang) && is_file("lang/$lang.inc.php") ? $lang : $defaut;
}

function phpt_theme($theme, $defaut = 'phpTG4')
{
    return is_string($theme) && preg_match('/^[a-zA-Z0-9_-]+$/', $theme) && is_file("themes/$theme/theme.php") ? $theme : $defaut;
}

/*** ouverture de la base de donnees ***/
$db = new database($dbhost, $dbuser, $dbpass, $dbname, $dbport);
$db->debug($dbdebug);
$db->connect();

/*** chargement de la configuration dynamique***/
$db->select("*");
$db->from("{$dbprefix}config");
$db->exec();
$config = array_merge($config, $db->fetch_array());
if (isset($m4url)) $config['m4url'] = $m4url;
else $config['m4url'] = '';
if (isset($aburl)) $config['aburl'] = $aburl;
else $config['aburl'] = '';

/*** chargement de la configuration des mods***/
$db->select("*");
$db->from("{$dbprefix}mods");
$db->exec();
$mods = array_merge($mods, $db->fetch_array());


/*** compression pour les php > 4.0.4pl1 ***/
$phpver = phpversion();
$useragent = $HTTP_USER_AGENT;

if ($config['gzip'] == 1 && $phpver >= '4.0.4pl1' && (strstr($useragent, 'compatible') || strstr($useragent, 'Gecko')) && extension_loaded('zlib')) {
    ob_start('ob_gzhandler');
} else {
    ob_start();
    $config['gzip'] = 0;
}
/*** demarrage de la session ***/
//include('sessions.inc.php');

include('include/Member.class.php');

if ($op == 'logout') $logout = true;
else $logout = false;

// Les formulaires de la page « joueurs » (inscription, fiches) ont aussi un pseudo et un mot de passe.
$connexion = ($page != 'joueurs');
$Sess = new Member($connexion ? ($_POST['pseudo'] ?? null) : null, $connexion ? ($_POST['passwd'] ?? null) : null, $_POST['remember'] ?? null, $logout);

$s_joueur = $Sess->m_id;
$getLang = $Sess->getLang();
$s_lang = $getLang->lang ?? '';

if ($s_joueur == 0) {
    $s_theme = $config['default_theme'];

    if (empty($s_lang) || !isset($s_lang)) {
        $s_lang = $config['default_lang'];
        $Sess->lang($config['default_lang'], $s_joueur);
    }
    $s_type = 0;
} else {
    //if($Sess->origine == 'FR') $s_lang = 'francais';
    //else if($Sess->origine == 'UK') $s_lang = 'english';
    //else if($Sess->origine == 'EN') $s_lang = 'english';
    if (!empty($Sess->langue) && isset($Sess->langue)) {
        $s_lang = $Sess->langue;
        $Sess->lang($Sess->langue, $s_joueur);
    } else $s_lang = $config['default_lang'];

    if (!empty($Sess->theme)) $s_theme = $Sess->theme;
    else $s_theme = $config['default_theme'];
    $s_type = '1';
}

$getTournois = $Sess->getTournois();
$s_tournois = $getTournois->tournois ?? 0;
//petit hack
if (isset($_GET['id_tournois']) && is_numeric($_GET['id_tournois'])) {
    $s_tournois = (int)$_GET['id_tournois'];
    $Sess->tournois($s_tournois, $Sess->m_id);
}
/*** chargement de la langue ***/
$s_lang = phpt_langue($s_lang, phpt_langue($config['default_lang']));
if (isset($_GET['lang'])) {
    $s_lang = phpt_langue($_GET['lang'], $s_lang);
    $Sess->lang($s_lang, $s_joueur);
}
include("lang/$s_lang.inc.php");

/*** chargement du theme ***/
$s_theme = phpt_theme($Sess->theme ?? '', phpt_theme($config['default_theme']));
include("themes/$s_theme/theme.php");

if (isset($s_tournois) && !empty($s_tournois)) {

    $tournoi = tournois($s_tournois);

    $nom_tournois = $tournoi->nom;
    $status_tournois = $tournoi->status;
    $type_tournois = $tournoi->type;
    $modeelimination_tournois = $tournoi->elimination;
    $modescore_tournois = $tournoi->modescore;
    $modematchscore_tournois = $tournoi->modematchscore;
    $modeinscription_tournois = $tournoi->modeinscription;
    $modefichier_tournois = $tournoi->modefichier;
    $modeequipe_tournois = $tournoi->modeequipe;
    $nb_finales_winner_tournois = $tournoi->winner;
    $nb_finales_looser_tournois = $tournoi->looser;
    $nb_poules_tournois = $tournoi->poules;
    $nb_manches_max_tournois = $tournoi->manchesmax;


    if ($modeequipe_tournois == 'E') {
        $champX = "tag";
        $equipeX = "equipe";
        $equipesX = "equipes";
        $EquipeX = "Equipe";
        $EquipesX = "Equipes";
        $show = "show_equipe";
        $nom_participant = "nom_equipe";

    } else {
        $champX = "pseudo";
        $equipeX = "joueur";
        $equipesX = "joueurs";
        $EquipeX = "Joueur";
        $EquipesX = "Joueurs";
        $show = "show_joueur";
        $nom_participant = "nom_joueur";
    }
}

/*** chargement de la variable des 'gardes' de l'utilisateur  ***/
if ($s_joueur) {

    $db->select("id,grade");
    $db->from("{$dbprefix}joueurs");
    $db->where("id = '$s_joueur'");
    $res = $db->exec();


    while ($grade_ch = $db->fetch($res)) {
        //  A est 'le' chef
        if (preg_match('`a`i', $grade_ch->grade)) {
            $grade['a'] = 'a';
        }
        // B peut tout faire sauf modifier 'le chef'
        if (preg_match('`b`i', $grade_ch->grade)) {
            $grade['b'] = 'b';
        }
        // C peut modifier la configuration (mods comprit)
        if (preg_match('`c`i', $grade_ch->grade)) {
            $grade['c'] = 'c';
        }
        // D gère les downloads
        if (preg_match('`d`i', $grade_ch->grade)) {
            $grade['d'] = 'd';
        }
        //E peut gèrer les équipe
        if (preg_match('`e`i', $grade_ch->grade)) {
            $grade['e'] = 'e';
        }
        //F peut gérer la FAQ
        if (preg_match('`f`i', $grade_ch->grade)) {
            $grade['f'] = 'f';
        }//G peut créer des pages ou des menus (paske G4 il créer lol)
        if (preg_match('`g`i', $grade_ch->grade)) {
            $grade['g'] = 'g';
        }
        //H peut gèrer les liens ( <a Href=''> )
        if (preg_match('`h`i', $grade_ch->grade)) {
            $grade['h'] = 'h';
        }
        //I peut gèrer le livre d'or (???)
        if (preg_match('`i`i', $grade_ch->grade)) {
            $grade['i'] = 'i';
        }
        //J peut gèrer les joueurs
        if (preg_match('`j`i', $grade_ch->grade)) {
            $grade['j'] = 'j';
        }
        // K pour M4 ou AB
        if (preg_match('`k`i', $grade_ch->grade)) {
            $grade['k'] = 'k';
        }
        //L peut utiliser la maling List
        if (preg_match('`l`i', $grade_ch->grade)) {
            $grade['l'] = 'l';
        }
        // M Modérateur
        if (preg_match('`m`i', $grade_ch->grade)) {
            $grade['m'] = 'm';
        }
        // N newser
        if (preg_match('`n`i', $grade_ch->grade)) {
            $grade['n'] = 'n';
        }
        // O indéfinie libre pour des mods ou custom rank
        if (preg_match('`o`i', $grade_ch->grade)) {
            $grade['o'] = 'o';
        }
        // P gère les partenaire
        if (preg_match('`p`i', $grade_ch->grade)) {
            $grade['p'] = 'p';
        }
        // Q gère la gallerie
        if (preg_match('`q`i', $grade_ch->grade)) {
            $grade['q'] = 'q';
        }
        // S gère les server
        if (preg_match('`r`i', $grade_ch->grade)) {
            $grade['r'] = 'r';
        }
        // S gère les sponsors
        if (preg_match('`s`i', $grade_ch->grade)) {
            $grade['s'] = 's';
        }
        // T admin de tous les tournois (est orga & admin)
        if (preg_match('`t`i', $grade_ch->grade)) {
            $grade['t'] = 't';
        }
        // U admin des ladder (créer, gère..).
        if (preg_match('`u`i', $grade_ch->grade)) {
            $grade['u'] = 'u';
        }
        // V indéfinie libre pour des mods ou custom rank
        if (preg_match('`v`i', $grade_ch->grade)) {
            $grade['v'] = 'v';
        }
        // W Peut éditer les pouvoirs
        if (preg_match('`w`i', $grade_ch->grade)) {
            $grade['w'] = 'w';
        }
        // X est manager d'une Team
        if (preg_match('`x`i', $grade_ch->grade)) {
            $grade['x'] = 'x';
        }
        // Y est wararranger ou leader d'une Team
        if (preg_match('`y`i', $grade_ch->grade)) {
            $grade['y'] = 'y';
        }
        //le Z est le rang 'user' un membre qui n'a pas "z" est bannit...
        if (preg_match('`z`i', $grade_ch->grade)) {
            $grade['z'] = 'z';
        }
    }

    /*** Si le joueur est bannit on l'exclut ***/
    if ($grade['z'] != 'z') {
//setcookie("data","banned",time()-9999999);
        if ($page != "banned") {
            js_goto("?page=banned");
        }
        // js_goto termine le script ; sur la page « banned » elle-même, aucun droit ne subsiste.
        $grade = array_fill_keys(range('a', 'z'), '');
        if (!in_array($op, array('', 'logout'), true)) {
            $op = '';
        }
    }
}

/*** Correction du s_type selon rang admin ***/
if (($grade['a'] == 'a' || $grade['b'] == 'b') && $s_type != '2') {
//SessionSetVar("s_type","2");
}

/*** chargement du BBcode de lalex ***/
// Les tableaux contenant les données des BBCodes
// bbTags : contient le nom de chaque tag
$bbTags = Array();
// htmlTags : contient les données de traduction en code HTML
$htmlTags = Array();
// Contient les tags ouverts dans le fichier XML
$xmlstack = Array();
// Contient le tag BBCode en cours du fichier XML
$xmlcurtag = "";


/*** chargement des parametres du mail ***/
require_once 'vendor/autoload.php';

class phpTMailer extends PHPMailer\PHPMailer\PHPMailer
{

    public function __construct()
    {
        global $config;
        parent::__construct();
        $this->CharSet = 'UTF-8';
        $this->WordWrap = 75;
        $this->IsHTML(true);

        if ($config['mail'] == 'S' && $config['smtpserver']) {
            $this->IsSMTP();
            $this->Host = $config['smtpserver'];
            if (getenv('PHPT_SMTP_PORT')) $this->Port = (int)getenv('PHPT_SMTP_PORT');
        }

        if ($config['smtpuser'] && $config['smtppassword']) {
            $this->SMTPAuth = true;
            $this->Username = $config['smtpuser'];
            $this->Password = $config['smtppassword'];
        }
    }
}

$config['version'] = "v3.5 G4.4 php8.5";

if (!empty($db->winlogstring))
{
    echo $db->winlogstring;
}