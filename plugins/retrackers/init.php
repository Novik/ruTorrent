<?php

require_once(dirname(__FILE__) . "/retrackers.php");

$req = new rXMLRPCRequest([
    $theSettings->getOnInsertCommand(['tadd_trackers1' . User::getUser(), getCmd('d.set_custom4') . '=$' . getCmd('cat') . '=$' . getCmd('d.get_state=')]),
    $theSettings->getOnInsertCommand(['tadd_trackers2' . User::getUser(),
        getCmd('branch') . '=$' . getCmd('not') . '=$' . getCmd('d.get_custom3') . '=,"' . getCmd('cat') . '=$' . getCmd('d.stop') . '=,\"$'
            . getCmd('execute') . '={sh,' . $rootPath . '/plugins/retrackers/run.sh' . ',' . Utility::getPHP() . ',$' . getCmd('d.get_hash') . '=,' . User::getUser() . '}\"" ; ' . getCmd('d.set_custom3=')])]);
if ($req->run() && !$req->fault) {
    $theSettings->registerPlugin($plugin["name"], $pInfo["perms"]);
    $trks = rRetrackers::load();
    $jResult .= $trks->get();
    $jResult .= RetrackersSuppression::notice(RetrackersSuppression::refresh());
} else {
    $jResult .= "plugin.disable(); noty('retrackers: '+theUILang.pluginCantStart,'error');";
}
