/*
 * PLUGIN RETRACKERS
 *
 * Greek language file.
 *
 * Author: Chris Kanatas (ckanatas@gmail.com)
 */

 theUILang.retrackers		= "Retrackers";
 theUILang.retrackersAdd	= "Προσθήκη ανακοινώσεων";
 theUILang.retrackersDel	= "Αφαίρεση ανακοινώσεων";
 theUILang.dontAddToPrivate	= "Να μην πειραχτούν τα ιδιωτικά torrent";
 theUILang.addToBegin		= "Προσθήκη ανακοινώσεων στην αρχή της λίστας των tracker";

 theUILang.retrackersSuppress = "Να μη γίνονται ανακοινώσεις στους αντίστοιχους trackers";
 theUILang.retrackersSuppressPatterns = "Μοτίβα URL των trackers προς απενεργοποίηση";
 theUILang.retrackersSuppressFailed = "Δεν ήταν δυνατή η εφαρμογή της απενεργοποίησης των trackers.";
 theUILang.retrackersSuppressBusy = "Το Retrackers ενημερώνει torrents αυτή τη στιγμή· οι ρυθμίσεις δεν αποθηκεύτηκαν. Δοκιμάστε ξανά σε λίγο.";
 theUILang.retrackersSuppressInvalid = "Δεν ήταν δυνατή η αποθήκευση των ρυθμίσεων Retrackers. Εισαγάγετε έως 64 μη κενά μοτίβα απενεργοποίησης, έως 256 byte το καθένα, χωρίς χαρακτήρες ελέγχου.";
 theUILang.retrackersSuppressUnsupported = "Η απενεργοποίηση των trackers απαιτεί rTorrent 0.16.21 ή νεότερο.";
 theUILang.retrackersSuppressRestart = "Μετά από επανεκκίνηση του rTorrent, τα torrent που προστίθενται πριν ανοίξει ξανά το ruTorrent ή πριν εκτελεστεί το php/initplugins.php, αν το ξεκινά το rTorrent, στέλνουν ανακοινώσεις στους αντίστοιχους trackers μέχρι τότε.";

thePlugins.get("retrackers").langLoaded();
