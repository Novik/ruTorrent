/* Textes français du plugin Telegram. */
theUILang.telegram = "Telegram";
theUILang.telegramEnabled = "Activer les notifications Telegram";
theUILang.telegramBotToken = "Token du bot :";
theUILang.telegramChatId = "ID du chat :";
theUILang.telegramTokenConfigured = "Un token est déjà enregistré. Laissez vide pour le conserver.";
theUILang.telegramTokenClear = "Supprimer le token enregistré";
theUILang.telegramTemplates = "Notifications";
theUILang.telegramTemplateHelp = "Variables disponibles : {STATE}, {TORRENT}, {HASH}, {LINK}, {SIZE}, {LABEL}, {RATIO}. Tous les modèles par défaut ont la même structure. Le texte est envoyé tel quel, sans la mise en forme de Telegram (* et _ s'affichent tels quels) ; {LINK} utilise le commentaire du torrent s'il s'agit d'un lien HTTP(S). Les notifications qui arrivent ensemble sont regroupées en messages, dans la limite de taille de Telegram. Un modèle vide utilise celui par défaut.";
theUILang.telegramEventAdded = "Ajouté";
theUILang.telegramEventFinished = "Terminé";
theUILang.telegramEventRemoved = "Supprimé";
theUILang.telegramEventCheckfailed = "Échec de la vérification";
theUILang.telegramTest = "Envoyer un message de test";
theUILang.telegramTestHelp = "Enregistrez les paramètres en cliquant sur OK avant de tester.";
theUILang.telegramSaved = "Paramètres Telegram enregistrés.";
theUILang.telegramSaveFailed = "Les paramètres Telegram n'ont pas pu être enregistrés.";
theUILang.telegramTestSucceeded = "Message de test Telegram envoyé.";
theUILang.telegramTestFailed = "L'envoi du message de test Telegram a échoué";
theUILang.telegramUnknownError = "Erreur inconnue";

thePlugins.get("telegram").langLoaded();
