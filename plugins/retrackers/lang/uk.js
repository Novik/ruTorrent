/*
 * PLUGIN RETRACKERS
 *
 * Ukrainian language file.
 *
 * Author: Oleksandr Natalenko (oleksandr@natalenko.name)
 */

 theUILang.retrackers		= "Ретрекери";
 theUILang.retrackersAdd	= "Додати анонси";
 theUILang.retrackersDel	= "Видалити анонси";
 theUILang.dontAddToPrivate	= "Не змінювати приватні торенти";
 theUILang.addToBegin		= "Додавати анонси на початок списку трекерів";

 theUILang.retrackersSuppress = "Не опитувати відповідні трекери";
 theUILang.retrackersSuppressPatterns = "Шаблони URL трекерів, які не потрібно опитувати";
 theUILang.retrackersSuppressFailed = "Не вдалося застосувати налаштування опитування трекерів.";
 theUILang.retrackersSuppressBusy = "Retrackers зараз оновлює торенти; налаштування не збережено. Спробуйте ще раз трохи згодом.";
 theUILang.retrackersSuppressInvalid = "Не вдалося зберегти налаштування Retrackers. Вкажіть не більше 64 непорожніх шаблонів вимкнення довжиною до 256 байтів кожен, без керівних символів.";
 theUILang.retrackersSuppressUnsupported = "Для вимкнення опитування трекерів потрібен rTorrent 0.16.21 або новіший.";
 theUILang.retrackersSuppressRestart = "Після перезапуску rTorrent роздачі, додані до наступного відкриття ruTorrent або до запуску php/initplugins.php, якщо його запускає rTorrent, до того часу опитують відповідні трекери.";

thePlugins.get("retrackers").langLoaded();
