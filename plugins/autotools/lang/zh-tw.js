/*
 * PLUGIN AUTOTOOLS
 *
 * Chinese Traditional language file.
 *
 * Author:
 */

 var s_PluginFail			= "Plugin will not work.";

 theUILang.autotools			= "Autotools";
 theUILang.autotoolsEnableLabel		= "啟用 \"AutoLabel\" 功能，範本：";
 theUILang.autotoolsPathToFinished	= "已完成下載的路徑";
 theUILang.autotoolsEnableWatch		= "啟用 \"AutoWatch\" 功能";
 theUILang.autotoolsPathToWatch		= "監看基底目錄的路徑";
 theUILang.autotoolsWatchStart		= "自動開始下載";
 theUILang.autotoolsNoPathToFinished	= "Autotools 插件：尚未設定已完成下載的路徑。 " + s_PluginFail;
 theUILang.autotoolsNoPathToWatch	= "Autotools 插件：尚未設定監看基底目錄的路徑。 " + s_PluginFail;
 theUILang.autotoolsFileOpType		= "操作類型";
 theUILang.autotoolsFileOpMove		= "移動";
 theUILang.autotoolsFileOpHardLink	= "硬連結";
 theUILang.autotoolsFileOpCopy		= "複製";
 theUILang.autotoolsFileOpSoftLink	= "軟連結";
 theUILang.autotoolsAddLabel		= "將 Torrent 的標籤加入路徑";
 theUILang.autotoolsAddName		= "將 Torrent 的名稱加入路徑";
 theUILang.autotoolsEnableMove		= "若 Torrent 的標籤符合篩選條件，則啟用 \"AutoMove\"";
 theUILang.autotoolsSkipMoveForFiles	= "略過包含符合樣式檔案的 Torrent";

thePlugins.get("autotools").langLoaded();
