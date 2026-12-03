/*
 * PLUGIN RETRACKERS
 *
 * Italian language file.
 *
 * Author: Gianni
 */

 theUILang.retrackers		= "Retracker";
 theUILang.retrackersAdd	= "Aggiungi URL Announce";
 theUILang.retrackersDel	= "Rimuovi URL Announce";
 theUILang.dontAddToPrivate	= "Non modificare torrent privati";
 theUILang.addToBegin		= "Aggiungi URL Announce all'inizio della lista dei tracker";

 theUILang.retrackersSuppress = "Non inviare annunci ai tracker corrispondenti";
 theUILang.retrackersSuppressPatterns = "Schemi degli URL dei tracker da disabilitare";
 theUILang.retrackersSuppressFailed = "Impossibile applicare la disattivazione dei tracker.";
 theUILang.retrackersSuppressBusy = "Retrackers sta aggiornando i torrent; le impostazioni non sono state salvate. Riprova tra un momento.";
 theUILang.retrackersSuppressInvalid = "Impossibile salvare le impostazioni di Retrackers. Inserisci fino a 64 schemi di disattivazione non vuoti, ciascuno di massimo 256 byte e senza caratteri di controllo.";
 theUILang.retrackersSuppressUnsupported = "La disattivazione dei tracker richiede rTorrent 0.16.21 o successivo.";
 theUILang.retrackersSuppressRestart = "Dopo un riavvio di rTorrent, i torrent aggiunti prima della successiva apertura di ruTorrent, o prima dell'esecuzione di php/initplugins.php se lo avvia rTorrent, inviano annunci ai tracker corrispondenti fino ad allora.";

thePlugins.get("retrackers").langLoaded();
