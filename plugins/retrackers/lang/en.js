/*
 * PLUGIN RETRACKERS
 *
 * English language file.
 *
 * Author:
 */

 theUILang.retrackers		= "Retrackers";
 theUILang.retrackersAdd	= "Add Announce URLs";
 theUILang.retrackersDel	= "Remove Announce URLs";
 theUILang.dontAddToPrivate	= "Don't touch private torrents";
 theUILang.addToBegin		= "Add announce URLs to the beginning of the tracker list";

 theUILang.retrackersSuppress = "Do not announce to matching trackers";
 theUILang.retrackersSuppressPatterns = "Tracker URL patterns to suppress";
 theUILang.retrackersSuppressFailed = "Could not apply tracker suppression.";
 theUILang.retrackersSuppressBusy = "Retrackers is busy updating torrents; settings were not saved. Try again in a moment.";
 theUILang.retrackersSuppressInvalid = "Could not save Retrackers settings. Enter up to 64 nonempty suppression patterns, each at most 256 bytes and without control characters.";
 theUILang.retrackersSuppressUnsupported = "Tracker suppression needs rTorrent 0.16.21 or newer.";
 theUILang.retrackersSuppressRestart = "After an rTorrent restart, torrents added before ruTorrent is next opened, or before php/initplugins.php runs if rTorrent starts it, announce to matching trackers until then.";

thePlugins.get("retrackers").langLoaded();
