/*
 * PLUGIN RETRACKERS
 *
 * Hungarian language file.
 *
 * Author:
 */

 theUILang.retrackers		= "Retrackers";
 theUILang.retrackersAdd	= "Add Announce URLs";
 theUILang.retrackersDel	= "Remove Announce URLs";
 theUILang.dontAddToPrivate	= "Don't touch private torrents";
 theUILang.addToBegin		= "Add announce URLs to the beginning of the trackers list";

 theUILang.retrackersSuppress = "Ne küldjön bejelentést az egyező trackereknek";
 theUILang.retrackersSuppressPatterns = "A letiltandó trackerek URL-mintái";
 theUILang.retrackersSuppressFailed = "Nem sikerült alkalmazni a trackerek letiltását.";
 theUILang.retrackersSuppressBusy = "A Retrackers éppen torrenteket frissít; a beállítások nem lettek mentve. Próbálja újra egy kis idő múlva.";
 theUILang.retrackersSuppressInvalid = "Nem sikerült menteni a Retrackers beállításait. Adjon meg legfeljebb 64 nem üres letiltási mintát, egyenként legfeljebb 256 bájttal, vezérlőkarakterek nélkül.";
 theUILang.retrackersSuppressUnsupported = "A trackerek letiltásához rTorrent 0.16.21 vagy újabb szükséges.";
 theUILang.retrackersSuppressRestart = "Az rTorrent újraindítása után a ruTorrent következő megnyitása vagy, ha az rTorrent indítja, a php/initplugins.php futása előtt hozzáadott torrentek addig bejelentést küldenek az egyező trackereknek.";

thePlugins.get("retrackers").langLoaded();
