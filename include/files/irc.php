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
if (preg_match("/irc.php/i", $_SERVER['PHP_SELF'])) {
    die ("You cannot open this page directly");
}

if (!$config['irc']) js_goto('?page=index');

/********************************************************
 * Affichage : les applets Java n'existent plus, on propose un lien pour un client IRC
 */
{

    echo "<p class=title>.:: $strIrc ::.</p>";
    $channels = explode(" ", $config['ircchannels']);
    $chan = $channels[0];
    $chan = str_replace("#", '', $chan);

    $array1 = array("%serveur%", "%chans%", "%chan%");
    $array2 = array($config['ircserver'] . ':' . $config['ircport'], $config['ircchannels'], $chan);
    $strIRCMessage = str_replace($array1, $array2, $strIRCMessage);

    echo "<table cellspacing=0 cellpadding=0 border=0 width=500 align=center>";
    echo "<tr><td class=title><div align=center>$strIRCMessage</div></td></tr>";
    echo "</table><br>";

    $lien = 'irc://' . $config['ircserver'] . ':' . (int)$config['ircport'] . '/' . rawurlencode($chan);
    echo '<a class="action" href="' . htmlspecialchars($lien, ENT_QUOTES) . '">' . $strConnecter . '</a><br><br>';

    echo "<img src=\"images/back.gif\" border=0 align=align=absmiddle> <a href=javascript:back() class=action>$strRetour</a><br>";

}


?>
