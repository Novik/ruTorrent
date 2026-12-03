/*
 * PLUGIN RETRACKERS
 *
 * Chinese Traditional language file.
 *
 * Author:
 */

 theUILang.retrackers		= "Retrackers";
 theUILang.retrackersAdd	= "Add Announce URLs";
 theUILang.retrackersDel	= "Remove Announce URLs";
 theUILang.dontAddToPrivate	= "Don't touch private torrents";
 theUILang.addToBegin		= "Add announce URLs to the beginning of the trackers list";

 theUILang.retrackersSuppress = "不向相符的 Tracker 傳送通告";
 theUILang.retrackersSuppressPatterns = "要停用的 Tracker URL 比對模式";
 theUILang.retrackersSuppressFailed = "無法套用 Tracker 停用設定。";
 theUILang.retrackersSuppressBusy = "Retrackers 正在更新種子，設定未儲存。請稍後再試。";
 theUILang.retrackersSuppressInvalid = "無法儲存 Retrackers 設定。請輸入最多 64 個非空白的停用模式，每個模式最多 256 位元組，且不得包含控制字元。";
 theUILang.retrackersSuppressUnsupported = "停用 Tracker 需要 rTorrent 0.16.21 或更新版本。";
 theUILang.retrackersSuppressRestart = "rTorrent 重新啟動後，在下次開啟 ruTorrent 或執行 php/initplugins.php（若由 rTorrent 啟動）之前加入的種子，在此之前會向相符的 Tracker 傳送通告。";

thePlugins.get("retrackers").langLoaded();
