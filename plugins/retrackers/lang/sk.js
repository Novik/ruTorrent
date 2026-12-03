/*
 * PLUGIN RETRACKERS
 *
 * Slovak language file.
 *
 * Author:
 */

 theUILang.retrackers		= "Retrackers";
 theUILang.retrackersAdd	= "Add Announce URLs";
 theUILang.retrackersDel	= "Remove Announce URLs";
 theUILang.dontAddToPrivate	= "Don't touch private torrents";
 theUILang.addToBegin		= "Add announce URLs to the beginning of the trackers list";

 theUILang.retrackersSuppress = "Neoznamovať zodpovedajúcim trackerom";
 theUILang.retrackersSuppressPatterns = "Vzory URL trackerov, ktoré sa majú vypnúť";
 theUILang.retrackersSuppressFailed = "Nepodarilo sa vypnúť trackery.";
 theUILang.retrackersSuppressBusy = "Retrackers práve aktualizuje torrenty; nastavenia sa neuložili. Skúste to znova o chvíľu.";
 theUILang.retrackersSuppressInvalid = "Nastavenia Retrackers sa nepodarilo uložiť. Zadajte najviac 64 neprázdnych vzorov na vypnutie, každý s dĺžkou najviac 256 bajtov a bez riadiacich znakov.";
 theUILang.retrackersSuppressUnsupported = "Vypnutie trackerov vyžaduje rTorrent 0.16.21 alebo novší.";
 theUILang.retrackersSuppressRestart = "Po reštarte rTorrentu torrenty pridané pred ďalším otvorením ruTorrentu alebo pred spustením php/initplugins.php, ak ho spúšťa rTorrent, dovtedy oznamujú zodpovedajúcim trackerom.";

thePlugins.get("retrackers").langLoaded();
