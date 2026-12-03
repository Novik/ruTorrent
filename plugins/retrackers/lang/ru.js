/*
 * PLUGIN RETRACKERS
 *
 * Russian language file.
 *
 * Author:
 */

 theUILang.retrackers		= "Ретрекеры";
 theUILang.retrackersAdd	= "Добавить анонсеры";
 theUILang.retrackersDel	= "Удалить анонсеры";
 theUILang.dontAddToPrivate	= "Не модифицировать частные раздачи";
 theUILang.addToBegin		= "Добавлять анонсеры в начало списка";

 theUILang.retrackersSuppress = "Не опрашивать подходящие трекеры";
 theUILang.retrackersSuppressPatterns = "Шаблоны URL трекеров, которые не нужно опрашивать";
 theUILang.retrackersSuppressFailed = "Не удалось применить настройку опроса трекеров.";
 theUILang.retrackersSuppressBusy = "Retrackers сейчас обновляет торренты; настройки не сохранены. Повторите попытку чуть позже.";
 theUILang.retrackersSuppressInvalid = "Не удалось сохранить настройки Retrackers. Укажите не более 64 непустых шаблонов отключения, каждый длиной до 256 байт и без управляющих символов.";
 theUILang.retrackersSuppressUnsupported = "Для отключения опроса трекеров нужен rTorrent 0.16.21 или новее.";
 theUILang.retrackersSuppressRestart = "После перезапуска rTorrent раздачи, добавленные до следующего открытия ruTorrent или до запуска php/initplugins.php, если его запускает rTorrent, до этого опрашивают подходящие трекеры.";

thePlugins.get("retrackers").langLoaded();
