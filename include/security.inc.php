<?php
/*
 * Mots de passe, jetons et noms de fichiers.
 *
 * Les mots de passe reçus ici sont déjà passés par addslashes (voir globals.php).
 * Les anciens condensats MD5 portaient sur cette forme échappée ; les nouveaux portent sur la vraie saisie.
 */

if (preg_match('/security\.inc\.php/i', $_SERVER['PHP_SELF'])) {
    die('You cannot open this page directly');
}

function phpt_password_algo()
{
    return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
}

/** Condensat à stocker (sans apostrophe ni antislash : utilisable tel quel entre quotes SQL). */
function phpt_password_hash($slashed)
{
    return password_hash(stripslashes((string)$slashed), phpt_password_algo());
}

function phpt_password_verify($slashed, $hash)
{
    if (!is_string($slashed) || $slashed === '' || !is_string($hash) || $hash === '') return false;
    if (preg_match('/^[0-9a-f]{32}$/i', $hash)) {
        return hash_equals(strtolower($hash), md5($slashed));
    }
    return password_verify(stripslashes($slashed), $hash);
}

function phpt_password_needs_rehash($hash)
{
    return password_needs_rehash((string)$hash, phpt_password_algo());
}

/** Code de réinitialisation : valable jusqu'au changement du mot de passe, et une journée au plus. */
function phpt_reset_code($id, $hash, $jour = 0)
{
    global $dbpass, $config;

    $secret = getenv('PHPT_SECRET') ?: hash('sha256', $dbpass . '|' . $config['urlsite']);
    return substr(hash_hmac('sha256', $id . '|' . $hash . '|' . (intdiv(time(), 86400) - $jour), $secret), 0, 16);
}

function phpt_reset_verify($code, $id, $hash)
{
    return is_string($code)
        && (hash_equals(phpt_reset_code($id, $hash), $code) || hash_equals(phpt_reset_code($id, $hash, 1), $code));
}

/** Nom d'un fichier dans un dossier, sans aucun chemin possible. */
function phpt_basename($name)
{
    return basename(str_replace(array('\\', "\0"), array('/', ''), (string)$name));
}

/** Chemin relatif dont chaque partie est un simple nom ; les parties « . » et « .. » sont retirées. */
function phpt_safe_path($path)
{
    $parts = preg_split('#[/\\\\]+#', str_replace("\0", '', (string)$path), -1, PREG_SPLIT_NO_EMPTY);
    return implode('/', array_filter($parts, function ($p) {
        return trim($p, '. ') !== '';
    }));
}

/**
 * Nettoie le HTML affiché (actualités, commentaires, messages...) : seules les balises
 * et les attributs de mise en forme listés sont conservés. À appliquer après le BBCode,
 * qui fabrique lui aussi des attributs à partir du texte des utilisateurs.
 */
function phpt_html_filtre($html)
{
    $html = (string)$html;
    if (!str_contains($html, '<')) return $html;

    $balises = array_flip(explode(' ', 'a abbr b big blockquote br caption center code col colgroup dd del div dl dt em fieldset font h1 h2 h3 h4 h5 h6 hr i img ins kbd legend li marquee ol p pre q s small span strike strong sub sup table tbody td tfoot th thead tr tt u ul'));
    $attributs = array_flip(explode(' ', 'align alt bgcolor border cellpadding cellspacing class color colspan direction face height href nowrap rel rowspan size src style target title type valign width'));
    $supprimees = array_flip(explode(' ', 'script style iframe object embed applet frame frameset link meta base form input button textarea select svg math template noscript title'));

    $doc = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><head></head><body>' . $html . '</body></html>', LIBXML_NOERROR, 'UTF-8');
    foreach (iterator_to_array($doc->body->querySelectorAll('*')) as $e) {
        $nom = strtolower($e->localName);
        if (isset($supprimees[$nom])) {
            $e->remove();
            continue;
        }
        if (!isset($balises[$nom])) {
            $e->replaceWith(...iterator_to_array($e->childNodes));
            continue;
        }
        foreach (iterator_to_array($e->attributes) as $a) {
            $cle = strtolower($a->name);
            $valeur = strtolower(preg_replace('/[\x00-\x20]+/', '', $a->value));
            $refuse = !isset($attributs[$cle])
                || (($cle === 'href' || $cle === 'src') && preg_match('/^[^\/?#]*:/', $valeur) && !preg_match('/^(https?|ftp|mailto|irc|steam):/', $valeur))
                || ($cle === 'style' && preg_match('/url\(|expression|position|behavior|@import|\\\\|\/\*/', $valeur));
            if ($refuse) $e->removeAttribute($a->name);
        }
        if ($nom === 'a' && $e->getAttribute('target') === '_blank') $e->setAttribute('rel', 'noopener');
    }
    // Commentaires HTML : sans utilité à l'affichage.
    foreach (iterator_to_array((new \Dom\XPath($doc))->query('//comment()')) as $c) $c->remove();

    return $doc->body->innerHTML;
}
