/*
 * PLUGIN RETRACKERS
 *
 * Serbian language file.
 *
 * Author: Zoltan Csala (zcsala021 at gmail dot com)
 */

 theUILang.retrackers		= "Ре-тракер";
 theUILang.retrackersAdd	= "Add Announce URLs";
 theUILang.retrackersDel	= "Remove Announce URLs";
 theUILang.dontAddToPrivate	= "Don't touch private torrents";
 theUILang.addToBegin		= "Add announce URLs to the beginning of the trackers list";

 theUILang.retrackersSuppress = "Не шаљи најаве одговарајућим трекерима";
 theUILang.retrackersSuppressPatterns = "Обрасци URL адреса трекера за искључивање";
 theUILang.retrackersSuppressFailed = "Није могуће применити искључивање трекера.";
 theUILang.retrackersSuppressBusy = "Retrackers тренутно ажурира торенте; подешавања нису сачувана. Покушајте поново за тренутак.";
 theUILang.retrackersSuppressInvalid = "Није могуће сачувати подешавања додатка Retrackers. Унесите до 64 непразна обрасца за искључивање, сваки дужине до 256 бајтова и без контролних знакова.";
 theUILang.retrackersSuppressUnsupported = "Искључивање трекера захтева rTorrent 0.16.21 или новији.";
 theUILang.retrackersSuppressRestart = "После поновног покретања rTorrent-а, торенти додати пре следећег отварања ruTorrent-а или пре извршавања php/initplugins.php, ако га покреће rTorrent, до тада шаљу најаве одговарајућим трекерима.";

thePlugins.get("retrackers").langLoaded();
