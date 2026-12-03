/*
 * PLUGIN RETRACKERS
 *
 * Finnish language file.
 *
 * Author:
 */

 theUILang.retrackers		= "Retrackers";
 theUILang.retrackersAdd	= "Add Announce URLs";
 theUILang.retrackersDel	= "Remove Announce URLs";
 theUILang.dontAddToPrivate	= "Don't touch private torrents";
 theUILang.addToBegin		= "Add announce URLs to the beginning of the trackers list";

 theUILang.retrackersSuppress = "Älä ilmoita täsmääville seurantapalvelimille";
 theUILang.retrackersSuppressPatterns = "Estettävien seurantapalvelinten URL-mallit";
 theUILang.retrackersSuppressFailed = "Seurantapalvelinten estoa ei voitu ottaa käyttöön.";
 theUILang.retrackersSuppressBusy = "Retrackers päivittää parhaillaan torrentteja; asetuksia ei tallennettu. Yritä hetken kuluttua uudelleen.";
 theUILang.retrackersSuppressInvalid = "Retrackers-asetuksia ei voitu tallentaa. Anna enintään 64 estomallia, joista kukin on epätyhjä, enintään 256 tavun pituinen eikä sisällä ohjausmerkkejä.";
 theUILang.retrackersSuppressUnsupported = "Seurantapalvelinten esto vaatii rTorrentin 0.16.21 tai uudemman.";
 theUILang.retrackersSuppressRestart = "rTorrentin uudelleenkäynnistyksen jälkeen torrentit, jotka lisätään ennen kuin ruTorrent avataan uudelleen tai ennen kuin php/initplugins.php suoritetaan, jos rTorrent käynnistää sen, ilmoittavat täsmääville seurantapalvelimille siihen asti.";

thePlugins.get("retrackers").langLoaded();
