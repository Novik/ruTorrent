/*
 * PLUGIN RETRACKERS
 *
 * Danish language file.
 *
 * Author:
 */

 theUILang.retrackers		= "Retrackers";
 theUILang.retrackersAdd	= "Add Announce URLs";
 theUILang.retrackersDel	= "Remove Announce URLs";
 theUILang.dontAddToPrivate	= "Don't touch private torrents";
 theUILang.addToBegin		= "Add announce URLs to the beginning of the trackers list";

 theUILang.retrackersSuppress = "Annoncér ikke til matchende trackere";
 theUILang.retrackersSuppressPatterns = "URL-mønstre for trackere, der skal undertrykkes";
 theUILang.retrackersSuppressFailed = "Kunne ikke anvende undertrykkelse af trackere.";
 theUILang.retrackersSuppressBusy = "Retrackers er i gang med at opdatere torrents; indstillingerne blev ikke gemt. Prøv igen om lidt.";
 theUILang.retrackersSuppressInvalid = "Kunne ikke gemme indstillingerne for Retrackers. Indtast højst 64 ikke-tomme mønstre til undertrykkelse på højst 256 byte hver og uden kontroltegn.";
 theUILang.retrackersSuppressUnsupported = "Undertrykkelse af trackere kræver rTorrent 0.16.21 eller nyere.";
 theUILang.retrackersSuppressRestart = "Efter en genstart af rTorrent annoncerer torrents, der tilføjes, før ruTorrent åbnes igen eller, hvis rTorrent starter php/initplugins.php, før det kører, til matchende trackere indtil da.";

thePlugins.get("retrackers").langLoaded();
