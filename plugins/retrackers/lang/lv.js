/*
 * PLUGIN RETRACKERS
 *
 * Latvian language file.
 *
 * Author:
 */

 theUILang.retrackers		= "Retrackers";
 theUILang.retrackersAdd	= "Add Announce URLs";
 theUILang.retrackersDel	= "Remove Announce URLs";
 theUILang.dontAddToPrivate	= "Don't touch private torrents";
 theUILang.addToBegin		= "Add announce URLs to the beginning of the trackers list";

 theUILang.retrackersSuppress = "Nesūtīt paziņojumus atbilstošajiem trakeriem";
 theUILang.retrackersSuppressPatterns = "Atspējojamo trakeru URL paraugi";
 theUILang.retrackersSuppressFailed = "Neizdevās piemērot trakeru atspējošanu.";
 theUILang.retrackersSuppressBusy = "Retrackers pašlaik atjaunina torentus; iestatījumi netika saglabāti. Mēģiniet vēlreiz pēc brīža.";
 theUILang.retrackersSuppressInvalid = "Neizdevās saglabāt Retrackers iestatījumus. Ievadiet līdz 64 netukšiem atspējošanas paraugiem, katru līdz 256 baitiem un bez vadības rakstzīmēm.";
 theUILang.retrackersSuppressUnsupported = "Trakeru atspējošanai nepieciešams rTorrent 0.16.21 vai jaunāks.";
 theUILang.retrackersSuppressRestart = "Pēc rTorrent restartēšanas torrenti, kas pievienoti pirms nākamās ruTorrent atvēršanas vai pirms php/initplugins.php izpildes, ja to palaiž rTorrent, līdz tam sūta paziņojumus atbilstošajiem trakeriem.";

thePlugins.get("retrackers").langLoaded();
