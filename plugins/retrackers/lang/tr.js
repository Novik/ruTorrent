/*
 * PLUGIN RETRACKERS
 *
 * Turkish language file.
 *
 * Authors: Müslüm Barış Korkmazer (bkbabinco@gmail.com)
 *		    Selim Şumlu
 */

 theUILang.retrackers		= "Retracker'lar";
 theUILang.retrackersAdd = "Duyuru URL'lerini ekle";
 theUILang.retrackersDel = "Duyuru URL'lerini kaldır";
 theUILang.dontAddToPrivate = "Özel torrent'lara dokunma";
 theUILang.addToBegin = "Duyuru URL'lerini izleyici listesinin başına ekleyin";


 theUILang.retrackersSuppress = "Eşleşen izleyicilere duyuru gönderme";
 theUILang.retrackersSuppressPatterns = "Devre dışı bırakılacak izleyici URL kalıpları";
 theUILang.retrackersSuppressFailed = "İzleyiciler devre dışı bırakılamadı.";
 theUILang.retrackersSuppressBusy = "Retrackers şu anda torrentleri güncelliyor; ayarlar kaydedilmedi. Biraz sonra yeniden deneyin.";
 theUILang.retrackersSuppressInvalid = "Retrackers ayarları kaydedilemedi. Her biri en fazla 256 bayt olan ve kontrol karakteri içermeyen, boş olmayan en fazla 64 devre dışı bırakma deseni girin.";
 theUILang.retrackersSuppressUnsupported = "İzleyicileri devre dışı bırakmak için rTorrent 0.16.21 veya daha yenisi gerekir.";
 theUILang.retrackersSuppressRestart = "rTorrent yeniden başlatıldıktan sonra, ruTorrent tekrar açılmadan önce ya da rTorrent php/initplugins.php dosyasını başlatıyorsa bu dosya çalışmadan önce eklenen torrentler o zamana kadar eşleşen izleyicilere duyuru gönderir.";

thePlugins.get("retrackers").langLoaded();
