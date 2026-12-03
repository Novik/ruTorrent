/*
 * PLUGIN RETRACKERS
 *
 * Swedish language file.
 *
 * Author: Magnus Holm (holmen@brasse.se)
 */

 theUILang.retrackers		= "Retrackers";
 theUILang.retrackersAdd	= "Lägg till meddelanden";
 theUILang.retrackersDel	= "Ta bort meddelanden";
 theUILang.dontAddToPrivate	= "Påverka ej privata torrents";
 theUILang.addToBegin		= "Lägg till meddelanden i början av listan med trackers";

 theUILang.retrackersSuppress = "Skicka inga annonseringar till matchande spårare";
 theUILang.retrackersSuppressPatterns = "URL-mönster för spårare som ska inaktiveras";
 theUILang.retrackersSuppressFailed = "Det gick inte att tillämpa inaktivering av spårare.";
 theUILang.retrackersSuppressBusy = "Retrackers uppdaterar torrenter just nu; inställningarna sparades inte. Försök igen om en stund.";
 theUILang.retrackersSuppressInvalid = "Det gick inte att spara Retrackers-inställningarna. Ange högst 64 icke-tomma mönster för inaktivering, vart och ett högst 256 byte långt och utan styrtecken.";
 theUILang.retrackersSuppressUnsupported = "Inaktivering av spårare kräver rTorrent 0.16.21 eller senare.";
 theUILang.retrackersSuppressRestart = "Efter en omstart av rTorrent skickar torrenter som läggs till innan ruTorrent öppnas igen, eller innan php/initplugins.php körs om rTorrent startar det, annonseringar till matchande spårare fram till dess.";

thePlugins.get("retrackers").langLoaded();
