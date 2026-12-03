/*
 * PLUGIN RETRACKERS
 *
 * Czech language file.
 *
 * Author:
 */

 theUILang.retrackers		= "Retrackers";
 theUILang.retrackersAdd	= "Add Announce URLs";
 theUILang.retrackersDel	= "Remove Announce URLs";
 theUILang.dontAddToPrivate	= "Don't touch private torrents";
 theUILang.addToBegin		= "Add announce URLs to the beginning of the trackers list";

 theUILang.retrackersSuppress = "Neoznamovat odpovídajícím trackerům";
 theUILang.retrackersSuppressPatterns = "Vzory URL trackerů k potlačení";
 theUILang.retrackersSuppressFailed = "Potlačení trackerů se nepodařilo použít.";
 theUILang.retrackersSuppressBusy = "Retrackers právě aktualizuje torrenty; nastavení nebylo uloženo. Zkuste to za chvíli znovu.";
 theUILang.retrackersSuppressInvalid = "Nastavení Retrackers se nepodařilo uložit. Zadejte nejvýše 64 neprázdných vzorů pro potlačení, každý o délce nejvýše 256 bajtů a bez řídicích znaků.";
 theUILang.retrackersSuppressUnsupported = "Potlačení trackerů vyžaduje rTorrent 0.16.21 nebo novější.";
 theUILang.retrackersSuppressRestart = "Po restartu rTorrentu se torrenty přidané před dalším otevřením ruTorrentu nebo před spuštěním php/initplugins.php, pokud jej spouští rTorrent, do té doby ohlašují odpovídajícím trackerům.";

thePlugins.get("retrackers").langLoaded();
