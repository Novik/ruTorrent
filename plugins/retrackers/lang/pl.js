/*
 * PLUGIN RETRACKERS
 *
 * Polish language file.
 *
 * Author: Dare (piczok@gmail.com)
 */

 theUILang.retrackers		= "Retrackers";
 theUILang.retrackersAdd	= "Dodaj adresy trackerów";
 theUILang.retrackersDel	= "Usuń adresy trackerów";
 theUILang.dontAddToPrivate	= "Nie modyfikuj prywatnych torrentów";
 theUILang.addToBegin		= "Dodaj adresy na początku listy";

 theUILang.retrackersSuppress = "Nie wysyłaj zgłoszeń do pasujących trackerów";
 theUILang.retrackersSuppressPatterns = "Wzorce adresów URL trackerów do wyłączenia";
 theUILang.retrackersSuppressFailed = "Nie udało się zastosować wyłączenia trackerów.";
 theUILang.retrackersSuppressBusy = "Retrackers aktualizuje teraz torrenty; ustawienia nie zostały zapisane. Spróbuj ponownie za chwilę.";
 theUILang.retrackersSuppressInvalid = "Nie udało się zapisać ustawień Retrackers. Wprowadź do 64 niepustych wzorców wyłączania, po maksymalnie 256 bajtów każdy, bez znaków sterujących.";
 theUILang.retrackersSuppressUnsupported = "Wyłączanie trackerów wymaga rTorrent 0.16.21 lub nowszego.";
 theUILang.retrackersSuppressRestart = "Po ponownym uruchomieniu rTorrenta torrenty dodane przed kolejnym otwarciem ruTorrenta lub przed uruchomieniem php/initplugins.php, jeśli uruchamia go rTorrent, do tego czasu wysyłają zgłoszenia do pasujących trackerów.";

thePlugins.get("retrackers").langLoaded();
