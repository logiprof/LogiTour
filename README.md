# LogiTour

Jeu de révision en duo pour les logisticien·ne·s CFC (LogiProf). Un plateau A3 par table, une appli sur smartphone ouverte par QR code, et les questions Sensei de LogiProf tirées par couleur et par charge (1 à 4).

## Installation

1. Téléchargez `logitour.zip` (le dossier `logitour/` zippé), ou l’archive de la dernière étiquette.
2. WordPress › Extensions › Ajouter › Téléverser une extension, puis activez **LogiTour – jeu de révision**.

## Mises à jour automatiques

L’extension surveille ce dépôt. Dès que le numéro `Version:` de `logitour.php` augmente sur la branche `main`, WordPress propose la mise à jour dans **Extensions** et dans **Tableau de bord › Mises à jour**, comme pour une extension du répertoire officiel (vérification toutes les 6 heures ; le lien « Rechercher une mise à jour », sous l’extension, force la vérification). L’archive GitHub est renommée en `logitour/` pendant l’installation, et les réglages et les parties sont conservés.

Les versions GitHub avec `logitour.zip` et les étiquettes `vX.Y.Z` sont aussi reconnues : la plus récente des trois sources l’emporte.

## Publier une nouvelle version

1. Augmentez le numéro dans l’en-tête de `logitour.php` (`Version:` et `CM_VERSION`) et dans `readme.txt` (`Stable tag`), puis ajoutez une ligne au journal des modifications.
2. Poussez sur `main`. C’est tout.
3. Facultatif : créez une version GitHub pour y écrire les notes ; le workflow y joint `logitour.zip`.

## Espace enseignant

Créez une page contenant le code court `[logitour_enseignant]`. Seuls les comptes « enseignant logistique » et les administrateurs y accèdent, et chaque enseignant ne voit que ses propres parties.
