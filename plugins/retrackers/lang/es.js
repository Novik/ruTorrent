/*
 * PLUGIN RETRACKERS
 *
 * Spanish language file.
 *
 * Author:
 */

 theUILang.retrackers		= "Retrackers";
 theUILang.retrackersAdd	= "Add Announce URLs";
 theUILang.retrackersDel	= "Remove Announce URLs";
 theUILang.dontAddToPrivate	= "Don't touch private torrents";
 theUILang.addToBegin		= "Add announce URLs to the beginning of the trackers list";

 theUILang.retrackersSuppress = "No enviar anuncios a los rastreadores coincidentes";
 theUILang.retrackersSuppressPatterns = "Patrones de URL de los rastreadores que se desactivarán";
 theUILang.retrackersSuppressFailed = "No se pudo aplicar la desactivación de rastreadores.";
 theUILang.retrackersSuppressBusy = "Retrackers está actualizando torrents; la configuración no se ha guardado. Inténtalo de nuevo en un momento.";
 theUILang.retrackersSuppressInvalid = "No se pudo guardar la configuración de Retrackers. Introduce hasta 64 patrones de desactivación no vacíos, de hasta 256 bytes cada uno y sin caracteres de control.";
 theUILang.retrackersSuppressUnsupported = "La desactivación de rastreadores requiere rTorrent 0.16.21 o posterior.";
 theUILang.retrackersSuppressRestart = "Tras reiniciar rTorrent, los torrents añadidos antes de volver a abrir ruTorrent, o antes de que se ejecute php/initplugins.php si rTorrent lo inicia, envían anuncios a los rastreadores coincidentes hasta entonces.";

thePlugins.get("retrackers").langLoaded();
