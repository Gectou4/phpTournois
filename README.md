# phpTournois (version phpTG4)

CMS libre (GPL v2) d'aide à l'organisation de tournois, surtout de jeux vidéo, en LAN ou en ligne : inscriptions des joueurs et des équipes, matchs et résultats, galerie, shoutbox.

L'intégration de MatchMod (dJeyL.net) et d'AdminBot-MX (neXen.org) permet de lancer et de récupérer directement les matchs Counter-Strike sur les serveurs, avec la carte et les paramètres voulus.

## Historique

| Période | Étape |
|---|---|
| 2001 - 2004 | phpTournois, par Li0n, RV et Gougou |
| 2005 | phpTG4 : version maintenue par Gectou4 |
| 2012 | Import sur GitHub, compatibilité PHP 5.4 |
| 2017 | Portage PHP 7 : `ereg` et `split` remplacés, `mysql` vers `mysqli`, passage en UTF-8, PHPMailer à jour |
| 2026 | Portage PHP 8.5, Docker, renforcement de la sécurité |

## Statut

Le code principal date d'avant 2005. Il fonctionne sous PHP 8.5 et ses failles connues les plus graves sont corrigées, mais il n'a pas été réécrit selon les pratiques actuelles. Il est conservé comme projet historique : à utiliser de préférence en LAN, sur un réseau fermé.

Ce que le portage de 2026 change :

- mots de passe en Argon2id ; les anciens MD5 sont remplacés à la première connexion ;
- sessions par jeton aléatoire, et blocage après 10 échecs de connexion en 15 minutes depuis la même adresse ;
- les paramètres d'URL ne peuvent plus écraser les variables internes, et le HTML des contenus est filtré ;
- des contrôles de droits manquants sont ajoutés : messages et catégories du forum, scores et défis de l'échelle, gestion d'une équipe par un autre joueur, administration de la FAQ ;
- PHPMailer est installé par Composer ;
- l'éditeur FCKeditor et l'applet Java pjirc sont retirés : la saisie se fait en BBCode, et la page IRC propose un lien `irc://`.

Limites connues : pas de jeton anti-CSRF (le cookie `SameSite=Strict` en tient lieu), et les requêtes SQL reposent toujours sur l'échappement des entrées, pas sur des requêtes préparées.

## Démarrer avec Docker

```sh
docker compose up
```

Le site est sur http://localhost:8090. Au premier démarrage, la base est créée et le mot de passe du compte `admin` s'affiche dans les journaux. Les données sont conservées d'un démarrage à l'autre ; `docker compose down -v` les efface.

Réglages facultatifs, dans un fichier `.env` :

| Variable | Rôle | Défaut |
|---|---|---|
| `PHPT_PORT` | Port local | `8090` |
| `PHPT_ADMIN_USER`, `PHPT_ADMIN_EMAIL`, `PHPT_ADMIN_PASSWORD` | Compte administrateur créé au premier démarrage | `admin`, mot de passe généré |
| `PHPT_DB_PASSWORD` | Mot de passe de la base, à fixer avant le premier démarrage | généré |
| `PHPT_SMTP_PORT` | Port du serveur SMTP réglé dans la configuration du site | `25` |
| `PHPT_SECRET` | Clé des liens envoyés par courriel | déduite du mot de passe de la base |
| `PHPT_DEBUG` | `1` affiche les erreurs PHP | vide |

### Reprendre un ancien site

Importer la sauvegarde avant de démarrer l'application, qui met alors le schéma à niveau en gardant les données. Les tables doivent avoir le préfixe `phpt_`.

```sh
docker compose up -d --wait db
docker compose exec -T db sh -c 'mariadb -u"$MARIADB_USER" -p"$(cat /run/phpt/db)" "$MARIADB_DATABASE"' < sauvegarde.sql
docker compose up
```

### Tests

Ils modifient les données : à lancer sur une base jetable.

```sh
docker compose exec app php tests/parcours.php http://127.0.0.1 admin <mot de passe>
docker compose exec app php tests/droits.php http://127.0.0.1 admin <mot de passe>
docker compose exec app php tests/pages.php http://127.0.0.1 admin <mot de passe>
docker compose exec app php tests/formulaires.php http://127.0.0.1 admin <mot de passe>
```

`tests/equipes.php` a aussi besoin d'un faux serveur de courriel : voir l'en-tête du fichier.

## Installation sans Docker

Il faut PHP 8.5 avec `mysqli`, `gd` et `dom`, MySQL ou MariaDB, et Composer.

0. Lancer `composer install --no-dev`.
1. Créer une base de données MySQL, par exemple `phptournois`.
2. Copier les fichiers dans un dossier web servi par PHP.
3. Ouvrir l'URL du site et suivre l'installation pas à pas.
4. Vérifier que les fichiers d'installation ont bien été supprimés à la fin.

## Équipe

**Développement** : Li0n (code leader), RV (project leader)

**Version phpTG4** : Gectou4

**Bêta-tests** : Killercool, S4ruman, Fatboy

**Contributeurs** : Ben64 (algorithmes), Nono (intégration M4), Florian95 (modules), Gimlur, PsYcO et OlyM4rs (idées et soutien)

## Licence

GNU General Public License v2 ou ultérieure, voir [LICENCE](LICENCE).
