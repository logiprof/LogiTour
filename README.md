# LogiTour

Jeu de révision en duo pour les logisticien·ne·s CFC (LogiProf). Un plateau A3 par table, une appli sur smartphone ouverte par QR code, et les questions Sensei de LogiProf tirées par couleur et par charge (1 à 4).

## Installation

1. Téléchargez `logitour.zip` depuis la [dernière version](https://github.com/logiprof/LogiTour/releases/latest).
2. WordPress › Extensions › Ajouter › Téléverser une extension, puis activez **LogiTour – jeu de révision**.

## Mises à jour automatiques

L’extension lit les versions publiées sur ce dépôt. Dès qu’une nouvelle version est publiée ici, WordPress la propose dans **Extensions** et dans **Tableau de bord › Mises à jour**, comme pour une extension du répertoire officiel. Le lien « Rechercher une mise à jour », sous l’extension, force la vérification.

## Publier une nouvelle version

1. Augmentez le numéro dans l’en-tête de `logitour.php` (`Version:` et `CM_VERSION`) et dans `readme.txt` (`Stable tag`), puis ajoutez une ligne au journal des modifications.
2. Poussez sur `main`.
3. Créez une version GitHub avec l’étiquette `vX.Y.Z`. Le workflow joint automatiquement `logitour.zip` à la version.

## Espace enseignant

Créez une page contenant le code court `[logitour_enseignant]`. Seuls les comptes « enseignant logistique » et les administrateurs y accèdent, et chaque enseignant ne voit que ses propres parties.
