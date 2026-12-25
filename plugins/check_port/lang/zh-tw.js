/*
 * PLUGIN CHECK_PORT
 *
 * Chinese Traditional language file.
 *
 * Author:
 */

 theUILang.checkWebsiteNotFound = "Check_port 插件：此插件將無法運作。設定無效。";
 theUILang.checkPort		= "檢查連接埠狀態";
 theUILang.checkingPort		= "正在檢查連接埠狀態";
 theUILang.portStatus		= [
 				  "Port status is unknown",
 				  "Port is closed",
 				  "Port is open"
 				  ];
 theUILang.notAvailable = "-";
 theUILang.portNotConfigured = "此伺服器上無法使用";

 theUILang.forcePort		= "強制使用特定連接埠...";
 theUILang.forcePortPrompt	= "設定監聽連接埠 (1-65535)：";
 theUILang.forcePortInvalid	= "連接埠號碼無效。";

thePlugins.get("check_port").langLoaded();
