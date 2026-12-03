/*
 * PLUGIN RETRACKERS
 *
 * Portuguese (Brazil) language file.
 *
 * Author:
 */

 theUILang.retrackers		= "Retrackers";
 theUILang.retrackersAdd	= "Adicionar URLs de Anúncio";
 theUILang.retrackersDel	= "Remover URLs de Anúncio";
 theUILang.dontAddToPrivate	= "Não tocar em torrents privados";
 theUILang.addToBegin		= "Adicionar URLs de anúncio ao início da lista de rastreadores";

 theUILang.retrackersSuppress = "Não enviar anúncios aos rastreadores correspondentes";
 theUILang.retrackersSuppressPatterns = "Padrões de URL dos rastreadores a desativar";
 theUILang.retrackersSuppressFailed = "Não foi possível aplicar a desativação dos rastreadores.";
 theUILang.retrackersSuppressBusy = "O Retrackers está atualizando torrents; as configurações não foram salvas. Tente novamente em instantes.";
 theUILang.retrackersSuppressInvalid = "Não foi possível salvar as configurações do Retrackers. Insira até 64 padrões de desativação não vazios, cada um com até 256 bytes e sem caracteres de controle.";
 theUILang.retrackersSuppressUnsupported = "A desativação dos rastreadores requer o rTorrent 0.16.21 ou mais recente.";
 theUILang.retrackersSuppressRestart = "Após reiniciar o rTorrent, os torrents adicionados antes de o ruTorrent ser aberto novamente, ou antes de o php/initplugins.php ser executado se o rTorrent o iniciar, enviam anúncios aos rastreadores correspondentes até lá.";

thePlugins.get("retrackers").langLoaded();
