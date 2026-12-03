/*
 * PLUGIN RETRACKERS
 *
 * German language file.
 *
 * Author: Dario Rugani (kontakt@rugani.de)
 */

 theUILang.retrackers		= "Retrackers";
 theUILang.retrackersAdd	= "Announces hinzufügen";
 theUILang.retrackersDel	= "Announces löschen";
 theUILang.dontAddToPrivate	= "Private Torrents ausschließen";
 theUILang.addToBegin		= "Announces zum Anfang der Trackers-Liste hinzufügen";

 theUILang.retrackersSuppress = "Keine Ankündigungen an passende Tracker senden";
 theUILang.retrackersSuppressPatterns = "URL-Muster der zu deaktivierenden Tracker";
 theUILang.retrackersSuppressFailed = "Die Tracker-Deaktivierung konnte nicht angewendet werden.";
 theUILang.retrackersSuppressBusy = "Retrackers aktualisiert gerade Torrents; die Einstellungen wurden nicht gespeichert. Bitte gleich noch einmal versuchen.";
 theUILang.retrackersSuppressInvalid = "Die Retrackers-Einstellungen konnten nicht gespeichert werden. Geben Sie bis zu 64 nicht leere Muster zum Deaktivieren ein, jeweils höchstens 256 Byte lang und ohne Steuerzeichen.";
 theUILang.retrackersSuppressUnsupported = "Die Tracker-Deaktivierung erfordert rTorrent 0.16.21 oder neuer.";
 theUILang.retrackersSuppressRestart = "Nach einem Neustart von rTorrent senden Torrents, die vor dem nächsten Öffnen von ruTorrent oder, falls rTorrent php/initplugins.php startet, vor dessen Ausführung hinzugefügt werden, bis dahin Ankündigungen an passende Tracker.";

thePlugins.get("retrackers").langLoaded();
