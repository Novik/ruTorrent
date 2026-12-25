 /*
 * PLUGIN DUMP
 *
 * Chinese Traditional language file.
 *
 * Author:
 */

theUILang.dumpTorrent		= "匯出 .torrent...";
theUILang.dumpErrorNoHash			= "Dump 插件：請求未包含 Torrent 雜湊值。";
theUILang.dumpErrorNoCommand			= "Dump 插件：請求未包含匯出命令。";
theUILang.dumpErrorNoAnswer			= "Dump 插件：rTorrent 未回應，因此找不到 Torrent 檔案。";
theUILang.dumpErrorNoSessionDirectory		= "Dump 插件：rTorrent 未回報工作階段目錄，且此 Torrent 沒有關聯檔案。";
theUILang.dumpErrorNoFile			= "Dump 插件：{file} 處沒有 Torrent 檔案。";
theUILang.dumpErrorUnreadable			= "Dump 插件：無法以使用者 {user} 的身分讀取檔案 {file}，請檢查檔案權限。";
theUILang.dumpErrorUnreadableUnknownUser	= "Dump 插件：無法讀取檔案 {file}，請檢查檔案權限。";

thePlugins.get("dump").langLoaded();
