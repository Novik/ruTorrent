/*
 * PLUGIN RETRACKERS
 *
 * Chinese Simplified language file.
 *
 * Author:
 */

 theUILang.retrackers		= "Retrackers";
 theUILang.retrackersAdd	= "增加 Announce URLs";
 theUILang.retrackersDel	= "移除 Announce URLs";
 theUILang.dontAddToPrivate	= "不要修改私有的 torrents";
 theUILang.addToBegin		= "将 announce URLs 添加到 trackers 列表的开头";

 theUILang.retrackersSuppress = "不向匹配的 Tracker 发送通告";
 theUILang.retrackersSuppressPatterns = "要停用的 Tracker URL 匹配模式";
 theUILang.retrackersSuppressFailed = "无法应用 Tracker 停用设置。";
 theUILang.retrackersSuppressBusy = "Retrackers 正在更新种子，设置未保存。请稍后重试。";
 theUILang.retrackersSuppressInvalid = "无法保存 Retrackers 设置。请输入最多 64 个非空的停用模式，每个模式最多 256 字节，且不得包含控制字符。";
 theUILang.retrackersSuppressUnsupported = "停用 Tracker 需要 rTorrent 0.16.21 或更高版本。";
 theUILang.retrackersSuppressRestart = "rTorrent 重启后，在下次打开 ruTorrent 或运行 php/initplugins.php（若由 rTorrent 启动）之前添加的种子会在此之前向匹配的 Tracker 发送通告。";

thePlugins.get("retrackers").langLoaded();
