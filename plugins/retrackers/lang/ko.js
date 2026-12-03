/*
 * PLUGIN RETRACKERS
 *
 * Korean language file.
 *
 * Author: Limerainne (limerainne@gmail.com)
 */

 theUILang.retrackers		= "Retrackers";
 theUILang.retrackersAdd	= "Announce 추가";
 theUILang.retrackersDel	= "Announce 제거";
 theUILang.dontAddToPrivate	= "비공개 토렌트에는 사용하지 않음";
 theUILang.addToBegin		= "트래커 목록 앞에 Announce 추가";

 theUILang.retrackersSuppress = "일치하는 트래커에 알리지 않기";
 theUILang.retrackersSuppressPatterns = "비활성화할 트래커 URL 패턴";
 theUILang.retrackersSuppressFailed = "트래커 비활성화를 적용하지 못했습니다.";
 theUILang.retrackersSuppressBusy = "Retrackers가 토렌트를 업데이트하는 중이라 설정을 저장하지 않았습니다. 잠시 후 다시 시도하세요.";
 theUILang.retrackersSuppressInvalid = "Retrackers 설정을 저장하지 못했습니다. 비어 있지 않은 비활성화 패턴을 최대 64개 입력하세요. 각 패턴은 256바이트 이하여야 하며 제어 문자를 포함할 수 없습니다.";
 theUILang.retrackersSuppressUnsupported = "트래커 비활성화에는 rTorrent 0.16.21 이상이 필요합니다.";
 theUILang.retrackersSuppressRestart = "rTorrent를 다시 시작한 뒤 ruTorrent를 다시 열기 전에, 또는 rTorrent가 php/initplugins.php를 실행한다면 그것이 실행되기 전에 추가된 토렌트는 그때까지 일치하는 트래커에 알립니다.";

thePlugins.get("retrackers").langLoaded();
