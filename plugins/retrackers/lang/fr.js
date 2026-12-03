/*
 * PLUGIN RETRACKERS
 *
 * French language file.
 *
 * Author: Nicobubulle (nicobubulle@gmail.com)
 */

 theUILang.retrackers		= "Retrackers";
 theUILang.retrackersAdd	= "Ajouter des URL d'annonces";
 theUILang.retrackersDel	= "Retirer des URL d'annonces";
 theUILang.dontAddToPrivate	= "Ne pas toucher aux torrents privés";
 theUILang.addToBegin		= "Ajouter les URL d'annonces au début de la liste";

 theUILang.retrackersSuppress = "Ne pas envoyer d’annonces aux trackers correspondants";
 theUILang.retrackersSuppressPatterns = "Motifs d’URL des trackers à désactiver";
 theUILang.retrackersSuppressFailed = "Impossible d’appliquer la désactivation des trackers.";
 theUILang.retrackersSuppressBusy = "Retrackers est en train de mettre à jour des torrents ; les paramètres n’ont pas été enregistrés. Réessayez dans un instant.";
 theUILang.retrackersSuppressInvalid = "Impossible d’enregistrer les paramètres de Retrackers. Saisissez au plus 64 motifs de désactivation non vides, de 256 octets au maximum chacun et sans caractères de contrôle.";
 theUILang.retrackersSuppressUnsupported = "La désactivation des trackers nécessite rTorrent 0.16.21 ou plus récent.";
 theUILang.retrackersSuppressRestart = "Après un redémarrage de rTorrent, les torrents ajoutés avant la prochaine ouverture de ruTorrent, ou avant l'exécution de php/initplugins.php si rTorrent le lance, envoient des annonces aux trackers correspondants jusque-là.";

thePlugins.get("retrackers").langLoaded();
