# LogiTour

Jeu de révision en duo pour les logisticien·ne·s CFC (LogiProf). Un plateau A3 par table, une appli sur smartphone ouverte par QR code, et les questions Sensei de LogiProf tirées par couleur et par charge (1 à 4).

## Installation

1. Téléchargez `logitour.zip` (le dossier `logitour/` zippé), ou l’archive de la dernière étiquette.
2. WordPress › Extensions › Ajouter › Téléverser une extension, puis activez **LogiTour – jeu de révision**.

## Mises à jour automatiques

L’extension lit ce dépôt. Dès qu’une nouvelle étiquette `vX.Y.Z` (ou une version GitHub) est publiée ici, WordPress la propose dans **Extensions** et dans **Tableau de bord › Mises à jour**, comme pour une extension du répertoire officiel. Le lien « Rechercher une mise à jour », sous l’extension, force la vérification.

## Publier une nouvelle version

1. Augmentez le numéro dans l’en-tête de `logitour.php` (`Version:` et `CM_VERSION`) et dans `readme.txt` (`Stable tag`), puis ajoutez une ligne au journal des modifications.
2. Poussez sur `main`.
3. Poussez l’étiquette : `git tag v1.5.1 && git push origin v1.5.1`. C’est suffisant : les sites proposent la mise à jour dans les 6 heures.
4. Facultatif : créez une version GitHub sur cette étiquette pour y écrire les notes ; le workflow y joint `logitour.zip`.

## Espace enseignant

Créez une page contenant le code court `[logitour_enseignant]`. Seuls les comptes « enseignant logistique » et les administrateurs y accèdent, et chaque enseignant ne voit que ses propres parties.
