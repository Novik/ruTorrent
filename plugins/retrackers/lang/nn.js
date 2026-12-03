/*
 * PLUGIN RETRACKERS
 *
 * Norwegian (nynorsk) language file.
 *
 * Author: jakobbg (jakob@grimstveit.no)
 */

 theUILang.retrackers		= "Retrackerar";
 theUILang.retrackersAdd	= "Legg til Announce-URL-ar";
 theUILang.retrackersDel	= "Fjern Announce-URL-ar";
 theUILang.dontAddToPrivate	= "Ikkje rør private torrentar";
 theUILang.addToBegin		= "Legg til announce-URL-ar til byrjinga av tracker-lista";

 theUILang.retrackersSuppress = "Ikkje kunngjer til sporarar som samsvarar";
 theUILang.retrackersSuppressPatterns = "Nettadressemønster for sporarar som skal slåast av";
 theUILang.retrackersSuppressFailed = "Klarte ikkje å slå av sporarane.";
 theUILang.retrackersSuppressBusy = "Retrackers oppdaterer torrentar no; innstillingane vart ikkje lagra. Prøv igjen om litt.";
 theUILang.retrackersSuppressInvalid = "Klarte ikkje å lagre Retrackers-innstillingane. Skriv inn opptil 64 ikkje-tomme mønster for å slå av sporarar, kvart på høgst 256 byte og utan kontrollteikn.";
 theUILang.retrackersSuppressUnsupported = "Å slå av sporarar krev rTorrent 0.16.21 eller nyare.";
 theUILang.retrackersSuppressRestart = "Etter at rTorrent har starta på nytt, kunngjer torrentar som vert lagde til før ruTorrent vert opna att eller, om rTorrent startar php/initplugins.php, før det køyrer, til sporarar som samsvarar fram til då.";

thePlugins.get("retrackers").langLoaded();
