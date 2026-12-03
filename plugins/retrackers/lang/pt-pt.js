/*
 * PLUGIN RETRACKERS
 *
 * Portuguese (Portugal) language file.
 *
 * Author:
 */

 theUILang.retrackers		= "Retrackers";
 theUILang.retrackersAdd	= "Adicionar URLs de anúncio";
 theUILang.retrackersDel	= "Remover URLs de anúncio";
 theUILang.dontAddToPrivate	= "Não mexer em torrents privados";
 theUILang.addToBegin		= "Adicionar URLs de anúncio ao início da lista de rastreadores";

 theUILang.retrackersSuppress = "Não enviar anúncios aos trackers correspondentes";
 theUILang.retrackersSuppressPatterns = "Padrões de URL dos trackers a desativar";
 theUILang.retrackersSuppressFailed = "Não foi possível aplicar a desativação dos trackers.";
 theUILang.retrackersSuppressBusy = "O Retrackers está a atualizar torrents; as definições não foram guardadas. Tente novamente dentro de momentos.";
 theUILang.retrackersSuppressInvalid = "Não foi possível guardar as definições do Retrackers. Introduza até 64 padrões de desativação não vazios, com até 256 bytes cada e sem caracteres de controlo.";
 theUILang.retrackersSuppressUnsupported = "A desativação dos trackers requer o rTorrent 0.16.21 ou mais recente.";
 theUILang.retrackersSuppressRestart = "Após reiniciar o rTorrent, os torrents adicionados antes de o ruTorrent voltar a ser aberto, ou antes de o php/initplugins.php ser executado se o rTorrent o iniciar, enviam anúncios aos trackers correspondentes até lá.";

thePlugins.get("retrackers").langLoaded();
