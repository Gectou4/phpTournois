<?php
/***
* fichier Member.class.php : gestion des utilisateurs
*
* @author: Gectou4
* @package: phpT 4.0
* @since: 15 december 2006
* @version: 2.0
*
*  © phpTournois
*
* La session est identifiée par un jeton aléatoire gardé dans un cookie.
* La base n'en contient que le condensat : lire la table ne permet pas d'usurper une session.
***/
require_once __DIR__ . '/security.inc.php';

#[AllowDynamicProperties]
class Member
{
    const COOKIE = 'phpt_session';
    const DUREE = 3600;                  // une heure sans activité
    const DUREE_LONGUE = 2592000;        // 30 jours, avec « se rappeler de moi »
    const ESSAIS_MAX = 10;               // échecs tolérés par adresse IP...
    const ESSAIS_PERIODE = 900;          // ...sur 15 minutes

    public $m_ip;                        // IP membre
    public $m_id = 0;                    // ID membre
    public $s_tournois = null;
    public $s_lang = 'english';

    private $sid = null;                 // condensat du jeton, clé de la table sessions
    private $longue = false;

    public function __construct($user = null, $pass = null, $remember = null, $logout = false)
    {
        // Les en-têtes X-Forwarded-For et Client-IP sont falsifiables : on ne les lit pas.
        $this->m_ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';

        $this->member_check();

        if ($logout) {
            $this->logout($this->m_id);
            $this->m_id = 0;
        } elseif (is_string($user) && is_string($pass) && $user !== '' && $pass !== '' && ($this->m_id == 0 || $GLOBALS['op'] === 'login')) {
            if ($this->login($user, $pass)) {
                // Nouveau jeton à chaque connexion, contre la fixation de session.
                $this->effacer_session();
                $this->longue = ($remember == 'ok');
            }
        } elseif ($this->m_id != 0) {
            if (!$this->login_sess()) $this->m_id = 0;
        }

        $this->sess_up();
    }

    /*** Retrouve la session à partir du cookie ***/
    public function member_check()
    {
        global $db, $dbprefix;

        $db->delete("{$dbprefix}sessions");
        $db->where("(vars != 'longue' AND date < '" . (time() - self::DUREE) . "') OR date < '" . (time() - self::DUREE_LONGUE) . "'");
        $db->exec();

        $token = isset($_COOKIE[self::COOKIE]) ? $_COOKIE[self::COOKIE] : '';
        if (!is_string($token) || !preg_match('/^[0-9a-f]{64}$/', $token)) return false;

        $sid = hash('sha256', $token);
        $db->select("joueur,tournois,lang,vars");
        $db->from("{$dbprefix}sessions");
        $db->where("id = '$sid'");
        $result = $db->fetch($db->exec());
        if (empty($result)) return false;

        $this->sid = $sid;
        $this->m_id = (int)$result->joueur;
        $this->s_tournois = $result->tournois;
        $this->longue = ($result->vars == 'longue');
        return true;
    }

    /*** Crée la session ou la prolonge ***/
    public function sess_up($remember = '')
    {
        global $db, $dbprefix;

        $vars = $this->longue ? 'longue' : '';
        if ($this->sid !== null) {
            $db->query("UPDATE {$dbprefix}sessions SET date='" . time() . "', joueur='" . (int)$this->m_id . "', vars='$vars' WHERE id='$this->sid'");
            return true;
        }

        $token = bin2hex(random_bytes(32));
        $this->sid = hash('sha256', $token);
        $db->query("INSERT INTO {$dbprefix}sessions (`id`,`joueur`,`tournois`,`date`,`last_used`,`ip`,`lang`,`vars`)
                    VALUES ('$this->sid','" . (int)$this->m_id . "','" . (int)$this->s_tournois . "','" . time() . "',0,'','','$vars')");
        $this->cookie($token, $this->longue ? time() + self::DUREE_LONGUE : 0);
        return true;
    }

    private function cookie($value, $expires)
    {
        setcookie(self::COOKIE, $value, array(
            'expires' => $expires,
            'path' => '/',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            // Beaucoup d'actions passent par de simples liens : « Strict » empêche un autre site de les déclencher.
            'samesite' => 'Strict',
        ));
    }

    private function effacer_session()
    {
        global $db, $dbprefix;

        if ($this->sid !== null) {
            $db->query("DELETE FROM {$dbprefix}sessions WHERE id='$this->sid'");
            $this->sid = null;
        }
    }

    private function charger($result)
    {
        foreach ($result as $k => $v) {
            if ($k !== 'passwd') $this->$k = $v;
        }
        $this->m_id = $result->id;
    }

    public function login($user = 0, $pass = null)
    {
        global $db, $dbprefix;

        // Hors session, m_id revient à zéro tant que la vérification n'a pas réussi.
        $this->m_id = 0;
        $ip = addslashes($this->m_ip);
        $limite = time() - self::ESSAIS_PERIODE;

        $db->query("DELETE FROM {$dbprefix}login_essais WHERE date < '$limite'");
        $essais = $db->fetch($db->query("SELECT COUNT(*) AS nb FROM {$dbprefix}login_essais WHERE ip='$ip'"));
        if ($essais && $essais->nb >= self::ESSAIS_MAX) return false;

        $result = $db->fetch($db->query("SELECT * FROM {$dbprefix}joueurs WHERE pseudo='$user' AND id != 0"));
        if (empty($result) || !phpt_password_verify($pass, $result->passwd) || !$this->renforcer($result, $pass)) {
            $db->query("INSERT INTO {$dbprefix}login_essais (ip,date) VALUES ('$ip','" . time() . "')");
            return false;
        }

        $id = (int)$result->id;
        $db->query("UPDATE {$dbprefix}joueurs SET ext_ip='" . substr($ip, 0, 45) . "', datelogin='" . time() . "' WHERE id='$id'");

        $this->charger($result);
        return true;
    }

    /**
     * Remplace un ancien condensat MD5 à la première connexion réussie, seulement s'il est toujours
     * celui qui vient d'être vérifié : sinon, un changement de mot de passe simultané serait annulé.
     * Renvoie faux si le mot de passe fourni n'est plus le bon.
     */
    private function renforcer($result, $pass)
    {
        global $db, $dbprefix;

        if (!phpt_password_needs_rehash($result->passwd)) return true;

        $id = (int)$result->id;
        $db->query("UPDATE {$dbprefix}joueurs SET passwd='" . phpt_password_hash($pass) . "'
                    WHERE id='$id' AND passwd='" . addslashes($result->passwd) . "'");
        if ($db->affected_rows() === 1) return true;

        $actuel = $db->fetch($db->query("SELECT passwd FROM {$dbprefix}joueurs WHERE id='$id'"));
        return !empty($actuel) && phpt_password_verify($pass, $actuel->passwd);
    }

    public function login_sess()
    {
        global $db, $dbprefix;

        $db->select("*");
        $db->from("{$dbprefix}joueurs");
        $db->where("id = '" . (int)$this->m_id . "'");
        $result = $db->fetch($db->exec());
        if (empty($result->id)) return false;

        $this->charger($result);
        return true;
    }

    public function getMember()
    {
        return $this;
    }

    public function logout($m_id)
    {
        $this->effacer_session();
        $this->longue = false;
        $this->s_tournois = null;
        return true;
    }

    /*** Ferme toutes les sessions d'un joueur (changement de mot de passe) ***/
    public function fermer_sessions($joueur, $garder_courante = false)
    {
        global $db, $dbprefix;

        $db->delete("{$dbprefix}sessions");
        $db->where("joueur = '" . (int)$joueur . "'");
        if ($garder_courante) $db->where("id != '$this->sid'");
        $db->exec();
    }

    public function tournois($id, $j_id)
    {
        global $db, $dbprefix;

        $db->query("UPDATE {$dbprefix}sessions SET tournois='" . (int)$id . "' WHERE id='$this->sid'");
        $this->s_tournois = $id;
        return true;
    }

    public function getTournois()
    {
        global $db, $dbprefix;

        return $db->fetch($db->query("SELECT tournois FROM {$dbprefix}sessions WHERE id='$this->sid'"));
    }

    /*** $lang doit avoir été validée par phpt_langue() ***/
    public function lang($lang, $j_id)
    {
        global $db, $dbprefix;

        $db->query("UPDATE {$dbprefix}sessions SET lang='$lang' WHERE id='$this->sid'");
        $this->s_lang = $lang;
        if ($j_id != 0) {
            $db->query("UPDATE {$dbprefix}joueurs SET langue='$lang' WHERE id='" . (int)$j_id . "'");
        }
        return true;
    }

    public function getLang()
    {
        global $db, $dbprefix;

        return $db->fetch($db->query("SELECT lang FROM {$dbprefix}sessions WHERE id='$this->sid'"));
    }
}
