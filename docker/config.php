<?php
// Configuration de l'image Docker : tout vient des variables d'environnement (voir compose.yaml).
if (preg_match('/config.php/i', $_SERVER['PHP_SELF'])) {
	die ('You cannot open this page directly');
}

$dbhost = getenv('PHPT_DB_HOST') ?: 'db';
$dbuser = getenv('PHPT_DB_USER') ?: 'phptournois';
$dbpass = getenv('PHPT_DB_PASSWORD') ?: trim((string)@file_get_contents(getenv('PHPT_DB_PASSWORD_FILE') ?: '/run/phpt/db'));
$dbname = getenv('PHPT_DB_NAME') ?: 'phptournois';
$dbport = getenv('PHPT_DB_PORT') ?: '3306';
$dbdebug = 0;
$dbprefix = getenv('PHPT_DB_PREFIX') ?: 'phpt_';

$config['phpt_type'] = 'all'; // lan, online ou all

/************************************************/
/*** Sessions variables ***/
$config['sess_cookie_min']=120;
$config['sess_gc_days']=1;
$config['stats_timeout']=600;

/************************************************/
/*** Flood variable ***/
$config['flood_time']=30; // must be in minutes !!! Doit être en minutes !!! 

/************************************************/
/*** Screening variables for drawing <table> ***/
// leave default is recommended

/*** Arbres ***/
$config['x_delta_simple'] = 2;
$config['x_delta_double'] = 1;

/*** Affichage Equipes ***/
$config['col_equipes'] = 2;

/*** Affichage Joueur ***/
$config['col_joueurs'] = 2;

/*** Affichage Poules ***/
$config['col_poules'] = 2;

/*** Affichage Matchs Poules ***/
$config['col_matchs_poules'] = 2;

/*** Affichage Maps ***/
$config['col_maps'] = 3;

/*** Affichage Maps ***/
$config['col_jeux'] = 2;

/*** Affichage Serveurs ***/
$config['col_serveurs'] = 1;

/*** Affichage Administrateurs ***/
$config['col_administrateurs'] = 2;

/*** Affichage Gallerie ***/
$config['col_avatar_gallerie'] = 5;

/*** Affichage Sponsors ***/
$config['col_sponsors'] = 4;

/*** Affichage Catégorie ***/
$config['col_categories']=4;

/*** Affichage des miniature ***/
$config['col_gallery_thumb'] = 4;

/*** Nb de X max / page ***/
$config['nb_news_max']=5;
$config['nb_news_commentaires_max']=5;
$config['nb_matchs_commentaires_max']=10;
$config['nb_livredor_max']=10;
$config['nb_gallery_thumb'] = 16;
$config['nb_sondage_commentaires_max']=10;


/** do not touch **/
include('config.m4.php');
include('config.ab.php');

define('PHPTOURNOIS_INSTALLED', true);
define('PHPTOURNOIS_DEV', false);
