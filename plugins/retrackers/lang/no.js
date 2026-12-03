/*
 * PLUGIN RETRACKERS
 *
 * Norwegian language file.
 *
 * Author: nirosa (nirosax@gmail.com)
 */

 theUILang.retrackers		= "Retrackere";
 theUILang.retrackersAdd	= "Legg til Announce-lenker";
 theUILang.retrackersDel	= "Fjern Announce-lenker";
 theUILang.dontAddToPrivate	= "Ikke rør private torrenter";
 theUILang.addToBegin		= "Legg til announce-lenker til begynnelsen av listen med trackere";

 theUILang.retrackersSuppress = "Ikke kunngjør til samsvarende sporere";
 theUILang.retrackersSuppressPatterns = "URL-mønstre for sporere som skal deaktiveres";
 theUILang.retrackersSuppressFailed = "Kunne ikke deaktivere sporere.";
 theUILang.retrackersSuppressBusy = "Retrackers oppdaterer torrenter nå; innstillingene ble ikke lagret. Prøv igjen om litt.";
 theUILang.retrackersSuppressInvalid = "Kunne ikke lagre Retrackers-innstillingene. Skriv inn opptil 64 ikke-tomme mønstre for deaktivering, hvert på høyst 256 byte og uten kontrolltegn.";
 theUILang.retrackersSuppressUnsupported = "Deaktivering av sporere krever rTorrent 0.16.21 eller nyere.";
 theUILang.retrackersSuppressRestart = "Etter en omstart av rTorrent kunngjør torrenter som legges til før ruTorrent åpnes igjen eller, hvis rTorrent starter php/initplugins.php, før det kjører, til samsvarende sporere frem til da.";

thePlugins.get("retrackers").langLoaded();
