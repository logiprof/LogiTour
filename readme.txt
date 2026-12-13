=== LogiTour – jeu de révision ===
Requires at least: 6.5
Requires PHP: 8.1
Stable tag: 1.8.1

Application du jeu de plateau LogiTour pour les apprentis logisticiens CFC.

== Description ==

* Tirage d'une question Sensei selon la couleur de la case (Réception, Stockage, Expédition, Sécurité, Maths) et la charge annoncée (1 à 4).
* Banque d'une année par partie : 1re, 2e ou 3e année, tronc commun et/ou orientation stockage, maths communes aux 3 années.
* Aucune question répétée pendant 45 minutes dans une partie (réglable). L'historique est sur le serveur, partagé par les téléphones d'une même table.
* Appli plein écran sur smartphone, sans thème ni menu du site : https://votre-site/logitour/
* Classification de 6 233 questions intégrée (modules M101 à M809 et mathématiques), modifiable dans l'administration.
* Cartes Imprévu, minuteur de 30 secondes, bilan des questions ratées par partie avec export CSV.
* Jeu en duo : 2 à 4 duos par plateau, un code et un QR code par plateau. L'appli suit la case, les questions et les réponses justes de chaque duo, et indique à qui c'est le tour.
* Plusieurs téléphones par plateau : chacun voit la question en cours, la réponse ne s'affiche que sur demande.
* Options par partie : durée (45 min par défaut), propositions de réponse (QCM) ou questions ouvertes, partie courte.
* Règles complètes dans l'appli, et bulle d'aide « ? » adaptée à chaque écran.
* Guide de l'enseignant dans l'administration : LogiTour › Guide de l'enseignant.

Les questions restent dans Sensei LMS : le plugin les lit sans jamais les modifier.

== Installation ==

1. Extensions › Ajouter › Téléverser l'extension : choisir logitour.zip, puis Activer.
2. Réglages › Permaliens : cliquer sur Enregistrer une fois, pour activer l'adresse /logitour/.
3. LogiTour › Modules : vérifier l'année et l'orientation de chaque module.
4. LogiTour › Réglages : télécharger le QR code du plateau.
5. LogiTour › Parties : créer une partie et distribuer les codes des plateaux.

Le détail est dans LogiTour › Guide de l'enseignant.

== Changelog ==

= 1.8.1 =
* Fonctionne sans Sensei avec LogiQ : si Sensei est désactivé ou supprimé, les questions sont tirées dans la copie de LogiQ (une question encore à la corbeille de Sensei n'est toujours jamais tirée).
* Plus d'avertissement « Sensei LMS n'est pas actif » quand LogiQ fournit les questions.
= 1.8.0 =
* Langue de la partie : français, allemand ou italien, au choix de l'enseignant à la création (modifiable dans la page de la partie). Appli des élèves, aide, règles, messages, cartes Imprévu, plateaux A3 et fiche des règles A4 dans cette langue ; titre des plateaux proposé dans la langue.
* Questions dans la langue de la partie, lues dans LogiQ (anciennement LogiBanque) ; une question pas encore traduite s'affiche en français.
* Accueil de l'appli : choix Français · Deutsch · Italiano avant de saisir le code ; l'appli passe toute seule dans la langue de la partie.
* Cartes Imprévu : champs allemand et italien dans l'éditeur ; les 20 cartes livrées sont traduites.

= 1.7.1 =
* Une question mise à la corbeille ou en brouillon dans Sensei n'est plus jamais tirée, même avant la synchronisation de LogiBanque.

= 1.7.0 =
* LogiTour lit ses questions dans LogiBanque, la banque commune à tous les jeux de LogiProf : une correction dans LogiBanque s'applique aussitôt. Tirages et verdicts alimentent les statistiques communes. Les questions propres de LogiBanque sont jouables.
* Les pages « Banque de questions » et « Modules » de LogiTour renvoient vers LogiBanque.
* Sans LogiBanque, LogiTour garde sa propre copie de la banque et affiche un avis pour l'installer.
* Les questions marquées comme doublons ne sont plus tirées.
* Le fichier des titres de questions (data/seed.json) n'est plus livré avec l'extension.

= 1.6.3 =
* Plateau A3 : signature « Un jeu conçu par Carlos Fontes · LogiProf » en bas à droite.

= 1.6.2 =
* Plateau A3 : cases plus grandes (102 x 120 au lieu de 92 x 88), rayonnages réduits à une bande étroite.
* Règles : un seul téléphone par plateau (appli, bulles d'aide, fiche A4, guide de l'enseignant).

= 1.6.1 =
* Banque de questions : choix de plusieurs années pour une même partie (par exemple 1re et 2e années).

= 1.6.0 =
* Couleurs des cases par partie : quand l'enseignant choisit des modules, LogiTour les répartit sur les 4 couleurs métier (aucune couleur vide), avec une couleur de remplacement par module et un équilibre du nombre de questions. Répartition modifiable à la création et dans la page de la partie.
* Les modules de chaque couleur sont écrits sous les boutons de l'appli, dans les règles et dans la légende des plateaux A3.
* Règles relues : vocabulaire « enseignant » partout, QR code qui rejoint la partie, tirage au sort du premier duo, échelle de charge corrigée. Fiche A4 et guide de l'enseignant mis à jour.

= 1.5.1 =
* Supprimer une partie : elle part dans une corbeille 30 jours (Restaurer ou Supprimer définitivement), puis elle est effacée automatiquement.

= 1.5.0 =
* Espace enseignant sur une page du site : code court [logitour_enseignant], réservé aux enseignants de logistique et aux administrateurs ; parties privées. Fiche des règles A4. Guide de l'enseignant réécrit.

= 1.4.1 =
* Minuteur animé (arc et curseur qui défilent, alerte des 5 dernières secondes) ; plus de faux bouton quand une question n'a pas de réponse enregistrée.

= 1.4.0 =
* Réinitialiser une partie : mêmes codes et plateaux imprimés, résultats de la classe précédente archivés ; « Relancer » devient « Dupliquer ».

= 1.3.0 =
* Page « Mes parties de jeu » : résultats, réimpression des plateaux, relance pour une autre classe ; une couleur vide pioche dans les modules choisis.

= 1.2.0 =
* Plateaux A3 imprimés depuis la partie, un par table avec son QR code, titre et modules ; choix des modules ; QR code qui rejoint directement le plateau.

= 1.1.0 =
* Duos, tour de jeu et cases suivis par l'appli ; plusieurs téléphones par plateau ; option QCM ; durée de partie ; tirage dès le choix de la charge.

= 1.0.0 =
* Première version.
