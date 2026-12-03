/*
 * PLUGIN RETRACKERS
 *
 * Dutch language file.
 *
 * Author:
 */

 theUILang.retrackers		= "Retrackers";
 theUILang.retrackersAdd	= "Add Announce URLs";
 theUILang.retrackersDel	= "Remove Announce URLs";
 theUILang.dontAddToPrivate	= "Don't touch private torrents";
 theUILang.addToBegin		= "Add announce URLs to the beginning of the trackers list";

 theUILang.retrackersSuppress = "Geen aankondigingen naar overeenkomende trackers sturen";
 theUILang.retrackersSuppressPatterns = "URL-patronen van uit te schakelen trackers";
 theUILang.retrackersSuppressFailed = "Uitschakelen van trackers kon niet worden toegepast.";
 theUILang.retrackersSuppressBusy = "Retrackers is bezig torrents bij te werken; de instellingen zijn niet opgeslagen. Probeer het zo opnieuw.";
 theUILang.retrackersSuppressInvalid = "De Retrackers-instellingen konden niet worden opgeslagen. Voer maximaal 64 niet-lege patronen voor uitschakeling in, elk maximaal 256 bytes lang en zonder besturingstekens.";
 theUILang.retrackersSuppressUnsupported = "Uitschakelen van trackers vereist rTorrent 0.16.21 of nieuwer.";
 theUILang.retrackersSuppressRestart = "Na een herstart van rTorrent sturen torrents die worden toegevoegd voordat ruTorrent opnieuw wordt geopend, of voordat php/initplugins.php draait als rTorrent het start, tot dan aankondigingen naar overeenkomende trackers.";

thePlugins.get("retrackers").langLoaded();
