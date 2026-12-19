# Système de gestion des pointages

API GraphQL et interface React qui gèrent les professeurs, les cours, les classes, les affectations (emploi du temps), les pointages des professeurs et la facturation mensuelle.
Projet de groupe ISI Dakar, Master 1.
Règle centrale : un professeur peut pointer de 30 minutes avant à 30 minutes après le début de son cours.

## Sommaire

1. [Stack](#1-stack)
2. [Prérequis](#2-prérequis)
3. [Installation](#3-installation)
4. [Modèle de données](#4-modèle-de-données)
5. [Règles métier](#5-règles-métier)
6. [Pointage](#6-pointage)
7. [API par module](#7-api-par-module)
8. [Exemples](#8-exemples)
9. [Front React](#9-front-react)
10. [Tests](#10-tests)
11. [Décisions de conception](#11-décisions-de-conception)
12. [Équipe](#12-équipe)
13. [Limites connues / travail restant](#13-limites-connues--travail-restant)

## 1. Stack

| Élément | Choix |
| --- | --- |
| Framework | Laravel 12 |
| PHP | 8.2 ou plus (le `composer.lock` est résolu pour 8.2 grâce à `config.platform.php` dans `composer.json`) |
| Base de données | PostgreSQL |
| API | GraphQL avec Lighthouse, interface GraphiQL sur `/graphiql` |
| Front | React 19 avec Vite, dans `frontend/` (voir [section 9](#9-front-react)) |
| Tests | PHPUnit 11 |

Pas de contrôleur REST : toute l'API est le schéma GraphQL (`graphql/*.graphql`, un fichier par module).

## 2. Prérequis

- PHP 8.2 ou plus, avec les extensions `pdo_pgsql`, `mbstring`, `xml`, `curl`, `zip`
- Composer 2
- PostgreSQL 14 ou plus
- Node.js 20.19 ou plus, pour le front (section 9)

## 3. Installation

**1. Créer l'utilisateur et les deux bases** (`pointage` pour l'application, `pointage_test` pour les tests), en tant que super-utilisateur PostgreSQL :

```bash
sudo -u postgres psql -c "CREATE USER pointage WITH PASSWORD 'pointage';"
sudo -u postgres psql -c "CREATE DATABASE pointage OWNER pointage;"
sudo -u postgres psql -c "CREATE DATABASE pointage_test OWNER pointage;"
```

**2. Récupérer le projet et installer les dépendances :**

```bash
git clone https://github.com/gat0sy/astralx-pointage-M1.git
cd astralx-pointage-M1
composer install
cp .env.example .env
php artisan key:generate
```

**3. Configurer la base dans `.env` :** renseigner `DB_PASSWORD` (ici `pointage`) et, si PostgreSQL n'écoute pas sur le port 5432, `DB_PORT`.

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=pointage
DB_USERNAME=pointage
DB_PASSWORD=pointage
```

**4. Créer les tables, insérer les paramètres par défaut, lancer le serveur :**

```bash
php artisan migrate --seed
php artisan serve
```

**5. Vérifier :** ouvrir http://localhost:8000/graphiql et exécuter :

```graphql
{ ping }
```

Réponse attendue :

```json
{"data":{"ping":"pong"}}
```

**Après chaque `git pull`**, appliquer les nouvelles migrations :

```bash
php artisan migrate
```

Les deux dernières ajoutent chacune une colonne à `affectations`, sans toucher aux données existantes : `supprimee_avec_professeur` (affectation supprimée en même temps que son professeur) et `seance_modifiee_at` (dernière modification d'un champ autre que la date de fin). Sans elles, supprimer un professeur ou modifier une affectation échoue.

## 4. Modèle de données

![MCD](docs/MCD_pointage.svg)

| Table | Rôle |
| --- | --- |
| `professeurs` | Professeurs, avec un taux horaire facultatif (`taux_horaire`) |
| `parametres` | Paramètres clé / valeur : `tolerance_minutes`, `taux_horaire_defaut` |
| `cours` | Cours (code, intitulé) |
| `classes` | Classes (code, libellé, niveau) |
| `affectations` | Emploi du temps : un professeur, un cours, une classe, un jour de la semaine (1 = lundi … 7 = dimanche), une heure de début et de fin, une période de validité |
| `pointages` | Pointages d'un professeur pour une affectation et une date : `ACCEPTE` ou `REFUSE` (avec un motif) |
| `factures` | Factures mensuelles figées : professeur, mois `AAAA-MM`, total d'heures, taux utilisé, montant |
| `lignes_facture` | Une ligne par pointage facturé : date, durée, montant |

**Suppression logique :** les 8 tables métier ci-dessus ont une colonne `deleted_at`. Aucune de leurs lignes n'est supprimée physiquement. (Les tables techniques de Laravel, `users`, `cache`, `jobs`, n'en ont pas.)

**Index uniques partiels** (`WHERE deleted_at IS NULL`), pour qu'une valeur d'une ligne supprimée puisse être réutilisée :

- `professeurs(email)`, `parametres(cle)`, `cours(code)`, `classes(code)`
- `factures(professeur_id, mois)` : une seule facture active par professeur et par mois
- `pointages(affectation_id, date_cours) WHERE statut = 'ACCEPTE'` : un seul pointage accepté par affectation et par jour

**Contraintes CHECK :**

| Table | Contrainte |
| --- | --- |
| `affectations` | `jour_semaine` entre 1 et 7 |
| `affectations` | `heure_fin > heure_debut` |
| `affectations` | `date_fin >= date_debut` |
| `pointages` | `statut` vaut `ACCEPTE` ou `REFUSE` |
| `factures` | `mois` au format `AAAA-MM` |

Aucune clé étrangère n'est en suppression en cascade : la suppression des affectations avec leur professeur (section 5) est une suppression logique, faite par l'application.

## 5. Règles métier

**Suppression logique partout**
- Supprimer = renseigner `deleted_at`. Chaque module qui peut supprimer a une mutation `restore…`.
- Les listes acceptent l'argument `trashed: WITH | ONLY | WITHOUT` (sans argument : seulement les lignes actives).
- **Professeur :** le supprimer supprime aussi ses affectations actives. Le restaurer ramène ces affectations-là, pas celles supprimées avant lui. Celles qui ne peuvent pas revenir (créneau repris, cours ou classe supprimé) restent supprimées et sont listées avec leur raison. Pour les récupérer : corriger la cause, puis supprimer et restaurer à nouveau le professeur.
- **Cours et classe :** la suppression est refusée tant qu'il reste des affectations actives ; le message donne leur nombre et celui des professeurs concernés.
- **Affectation :** la restauration est refusée si son professeur, son cours ou sa classe est supprimé, ou si le créneau a été repris.
- **Pointage accepté :** la restauration est refusée s'il ne correspond plus à son affectation (jour, heure, période, ou affectation modifiée depuis sa suppression), ou si le professeur a un autre pointage accepté sur un créneau qui chevauche celui-ci. Un pointage refusé se restaure toujours.

**Affectations**
- Deux affectations du même professeur ou de la même classe ne peuvent pas se chevaucher : même jour, périodes de validité qui se croisent, et horaires qui se recouvrent.
- Les créneaux qui se touchent sont acceptés (08:00–10:00 puis 10:00–12:00).
- Une heure de fin avant l'heure de début, ou une date de fin avant la date de début, est refusée avec un message en français.
- Dès qu'une affectation a un pointage accepté, seule sa date de fin peut changer, et jamais avant le dernier pointage accepté : la facturation lit le professeur et les heures de l'affectation. Pour changer le reste, terminer l'affectation et en créer une nouvelle à partir du lendemain.

**Paramétrage**
- Deux paramètres : `tolerance_minutes` (30) et `taux_horaire_defaut` (5000 FCFA).
- Leur valeur doit être un nombre entier positif ou nul.
- Les paramètres ne se suppriment pas, ils se modifient.
- Le seeder crée les paramètres absents sans jamais écraser une valeur modifiée.

**Facturation**
- Seuls les pointages `ACCEPTE` et non supprimés du mois comptent. Une affectation supprimée depuis reste facturée (le cours a eu lieu).
- Durée d'une séance = `heure_fin − heure_debut` de l'affectation.
- Taux = `taux_horaire` du professeur, sinon `taux_horaire_defaut`.
- Montants en FCFA entiers : chaque ligne vaut `arrondi(minutes × taux / 60)` ; le total de la facture est la somme des lignes.
- La facture est figée à la génération : changer un taux ensuite ne la modifie pas.
- Pour regénérer un mois : supprimer la facture, puis la générer à nouveau.

## 6. Pointage

Le professeur envoie seulement l'identifiant de son affectation (`pointer(affectation_id)`). Le serveur prend l'heure lui-même, vérifie les règles dans cet ordre, et enregistre toujours le pointage : `ACCEPTE`, ou `REFUSE` avec un motif.

1. L'affectation existe et n'est pas supprimée (sinon erreur, rien n'est enregistré).
2. Aujourd'hui est le bon jour de la semaine (`jour_semaine`, 1 = lundi … 7 = dimanche).
3. Aujourd'hui est entre `date_debut` et `date_fin` de l'affectation.
4. L'heure actuelle est entre « début du cours − tolérance » et « début du cours + tolérance », bornes incluses : −30 et +30 minutes acceptés, −31 et +31 refusés. La tolérance vient du Paramétrage (`tolerance_minutes`).
5. Il n'y a pas déjà un pointage accepté pour cette affectation aujourd'hui.
6. Le professeur n'a pas déjà un pointage accepté aujourd'hui sur un créneau qui chevauche celui-ci, même pour une affectation supprimée depuis. Sinon, supprimer puis recréer une affectation ferait facturer deux fois la même séance. Deux créneaux qui se touchent sont acceptés.

- Heure de référence : l'heure du serveur (fuseau `Africa/Dakar`), jamais envoyée par le client.
- Pour un pointage accepté, `motif_refus` vaut `null` : il n'y a pas de motif.
- Deux pointages envoyés au même instant ne peuvent pas être acceptés tous les deux : l'index unique partiel de la base bloque le second, qui est enregistré comme refusé.

## 7. API par module

Tous les champs suivent les noms des colonnes. Les requêtes marquées `trashed` acceptent `trashed: WITH | ONLY | WITHOUT`.

**Santé**

| Opération | Rôle |
| --- | --- |
| `ping` (query et mutation) | Renvoie `pong` |

**Professeurs** (`graphql/professeur.graphql`)

| Opération | Rôle |
| --- | --- |
| `professeurs` (trashed) | Liste des professeurs ; `nb_affectations` donne le nombre d'affectations actives |
| `professeur(id)` (trashed) | Un professeur |
| `createProfesseur(input)` | Créer (email unique parmi les professeurs actifs) |
| `updateProfesseur(id, input)` | Modifier |
| `deleteProfesseur(id)` | Supprimer, avec ses affectations actives |
| `restoreProfesseur(id)` | Restaurer, avec les affectations supprimées en même temps ; `affectations_non_restaurees` liste celles qui n'ont pas pu revenir |

**Paramétrage** (`graphql/parametre.graphql`)

| Opération | Rôle |
| --- | --- |
| `parametres` | Liste des paramètres |
| `parametre(cle)` | Un paramètre par sa clé |
| `updateParametre(id, valeur)` | Modifier une valeur |

**Cours** (`graphql/cours.graphql`)

| Opération | Rôle |
| --- | --- |
| `cours` (trashed) | Liste des cours |
| `coursById(id)` (trashed) | Un cours |
| `createCours(input)` | Créer (code unique parmi les cours actifs, 20 caractères max.) |
| `updateCours(id, input)` | Modifier |
| `deleteCours(id)` | Supprimer (refusé s'il a des affectations actives, avec leur nombre) |
| `restoreCours(id)` | Restaurer |

**Classes** (`graphql/classe.graphql`)

| Opération | Rôle |
| --- | --- |
| `classes` (trashed) | Liste des classes |
| `classe(id)` (trashed) | Une classe |
| `createClasse(input)` | Créer (code unique parmi les classes actives, 20 caractères max.) |
| `updateClasse(id, input)` | Modifier |
| `deleteClasse(id)` | Supprimer (refusé s'il reste des affectations actives, avec leur nombre) |
| `restoreClasse(id)` | Restaurer |

**Affectations** (`graphql/affectation.graphql`)

| Opération | Rôle |
| --- | --- |
| `affectations(professeur_id, classe_id, jour_semaine)` (trashed) | Liste, filtres facultatifs |
| `affectation(id)` (trashed) | Une affectation, avec `professeur`, `cours`, `classe` et `dernier_pointage_accepte` (`null` si elle n'a jamais été pointée) |
| `createAffectation(input)` | Créer (heures au format `HH:MM`, chevauchements refusés) |
| `updateAffectation(id, input)` | Modifier (mêmes contrôles ; seulement `date_fin` si elle est déjà pointée) |
| `deleteAffectation(id)` | Supprimer |
| `restoreAffectation(id)` | Restaurer (refusé si le créneau est pris entre-temps, ou si le professeur, le cours ou la classe est supprimé) |

**Facturation** (`graphql/facture.graphql`)

| Opération | Rôle |
| --- | --- |
| `factures(professeur_id, mois)` (trashed) | Liste, filtres facultatifs |
| `facture(id)` (trashed) | Une facture, avec ses `lignes` et son `professeur` |
| `genererFacture(professeur_id, mois)` | Générer et figer la facture d'un mois (`AAAA-MM`) |
| `deleteFacture(id)` | Supprimer (pour pouvoir regénérer) |
| `restoreFacture(id)` | Restaurer (refusé si une autre facture existe pour ce mois) |

**Pointage** (`graphql/pointage.graphql`)

| Opération | Rôle |
| --- | --- |
| `pointages(affectation_id, statut, date_cours)` (trashed) | Liste, filtres facultatifs |
| `pointer(affectation_id)` | Pointer maintenant (heure du serveur) : renvoie le pointage, `ACCEPTE` ou `REFUSE` avec son motif |
| `deletePointage(id)` | Supprimer (un pointage supprimé est annulé : il n'est plus facturé) |
| `restorePointage(id)` | Restaurer (refusé si un pointage accepté ne correspond plus à son affectation) |

## 8. Exemples

Exécutés sur une base neuve (`php artisan migrate --seed`), dans GraphiQL. Réponses réelles, raccourcies.
Ces exemples supposent une base vide : `--seed` crée maintenant des données de démonstration, donc les identifiants (`id`) seront différents.

**Créer un professeur**

```graphql
mutation {
  createProfesseur(input: { nom: "Diop", prenom: "Awa", email: "awa.diop@isi.sn", taux_horaire: 7500 }) {
    id nom prenom taux_horaire
  }
}
```

```json
{"data":{"createProfesseur":{"id":"1","nom":"Diop","prenom":"Awa","taux_horaire":7500}}}
```

**Créer une affectation, puis une affectation qui la chevauche**

Après avoir créé un cours (`createCours`, id 1) et une classe (`createClasse`, id 1) :

```graphql
mutation {
  createAffectation(input: {
    professeur_id: 1, cours_id: 1, classe_id: 1, jour_semaine: 2,
    heure_debut: "08:00", heure_fin: "10:00", date_debut: "2026-10-01", date_fin: "2027-06-30"
  }) {
    id jour_semaine heure_debut heure_fin professeur { nom } cours { code } classe { code }
  }
}
```

```json
{"data":{"createAffectation":{"id":"1","jour_semaine":2,"heure_debut":"08:00:00","heure_fin":"10:00:00","professeur":{"nom":"Diop"},"cours":{"code":"ALGO1"},"classe":{"code":"M1GL"}}}}
```

Le même professeur, le même mardi, de 09:00 à 11:00 :

```json
{"errors":[{"message":"Ce professeur a déjà un cours sur ce créneau (affectation n°1).","path":["createAffectation"]}]}
```

**Supprimer, lister avec `trashed: WITH`, restaurer**

Supprimer une classe (ou un cours) qui a une affectation active est refusé :

```json
{"errors":[{"message":"Impossible de supprimer cette classe : elle a encore 1 affectation active, pour 1 professeur. Supprimez-la d'abord.","path":["deleteClasse"]}],"data":{"deleteClasse":null}}
```

Supprimer un professeur (`deleteProfesseur`) supprime aussi ses affectations. Le restaurer les ramène :

```graphql
mutation { restoreProfesseur(id: 1) { nom nb_affectations affectations_non_restaurees } }
```

```json
{"data":{"restoreProfesseur":{"nom":"Diop","nb_affectations":1,"affectations_non_restaurees":[]}}}
```

Une classe sans affectation (id 2, code `L3RS`) :

```graphql
mutation { deleteClasse(id: 2) { id deleted_at } }
```

```json
{"data":{"deleteClasse":{"id":"2","deleted_at":"2026-12-14 16:50:42"}}}
```

```graphql
{ classes(trashed: WITH) { code deleted_at } }
```

```json
{"data":{"classes":[{"code":"M1GL","deleted_at":null},{"code":"L3RS","deleted_at":"2026-12-14 16:50:42"}]}}
```

Sans `trashed`, `{ classes { code } }` ne renvoie que `M1GL`. Puis :

```graphql
mutation { restoreClasse(id: 2) { code deleted_at } }
```

```json
{"data":{"restoreClasse":{"code":"L3RS","deleted_at":null}}}
```

**Pointer**

Le pointage dépend de l'heure réelle : pour essayer, créez d'abord une affectation sur le jour de la semaine actuel, qui commence dans quelques minutes (ici un mardi de 15:45 à 17:45, pointé vers 15:35).

```graphql
mutation { pointer(affectation_id: 1) { statut motif_refus } }
```

```json
{"data":{"pointer":{"statut":"ACCEPTE","motif_refus":null}}}
```

Le même pointage une seconde fois :

```json
{"data":{"pointer":{"statut":"REFUSE","motif_refus":"Déjà pointé pour cette séance."}}}
```

**Générer une facture**

```graphql
mutation {
  genererFacture(professeur_id: 1, mois: "2026-12") {
    mois total_heures taux_horaire montant lignes { date_cours duree_heures montant }
  }
}
```

```json
{"data":{"genererFacture":{"mois":"2026-12","total_heures":2,"taux_horaire":7500,"montant":15000,"lignes":[{"date_cours":"2026-12-15","duree_heures":2,"montant":15000}]}}}
```

Une séance de 2 h acceptée, au taux du professeur (7500 FCFA/h) : 15000 FCFA. Le pointage refusé ne compte pas. Générer le même mois une seconde fois :

```json
{"errors":[{"message":"La facture de 2026-12 existe déjà pour ce professeur. Supprimez-la pour la régénérer.","path":["genererFacture"]}]}
```

Avec `APP_DEBUG=true` (valeur de `.env.example`), les erreurs contiennent aussi une trace technique dans `extensions` ; elle est retirée ci-dessus.

## 9. Front React

L'interface est dans `frontend/` : React 19 avec Vite, en JavaScript, sans bibliothèque de composants ni client GraphQL (`src/api.js` est un simple `fetch`).

**Prérequis :** Node.js 20.19 ou plus (ou 22.12 ou plus), et l'API installée (section 3).

**Lancer les deux serveurs**, chacun dans son terminal :

```bash
# Terminal 1, à la racine du projet : l'API, sur http://localhost:8000
php artisan serve
```

```bash
# Terminal 2 : le front, sur http://localhost:5173
cd frontend
npm install
npm run dev
```

Ouvrir ensuite http://localhost:5173. Vite redirige `/graphql` vers `http://localhost:8000` (`vite.config.js`) : aucune configuration CORS n'est nécessaire, mais l'API doit tourner sur le port 8000. Sinon, les écrans affichent « Impossible de joindre l'API ».

| Écran | Adresse | Contenu |
| --- | --- | --- |
| Accueil | `/` | Présentation du projet, accès aux trois modules, contributeurs |
| Affectations | `/affectations` | Emploi du temps filtré par professeur, classe ou jour ; pointage du jour ; ajout, modification (date de fin seulement si déjà pointée) et suppression |
| Facturation | `/facturation` | Facture mensuelle d'un professeur : recherche, génération, lignes et total, suppression ; les professeurs supprimés restent dans la liste |
| Gestion | `/gestion` | Professeurs, cours et classes : ajout, modification, suppression, affichage des supprimés et restauration ; Paramétrage (tolérance et taux horaire par défaut) |

Les messages d'erreur de l'API (chevauchement, pointage refusé, facture existante…) sont affichés tels quels.

| Commande (dans `frontend/`) | Rôle |
| --- | --- |
| `npm run dev` | Serveur de développement |
| `npm run build` | Version de production, dans `frontend/dist/` |
| `npm run lint` | Vérification du code avec oxlint |

## 10. Tests

```bash
php artisan test
```

Les tests utilisent la base `pointage_test` (voir `phpunit.xml`) : elle est migrée au début, puis chaque test s'exécute dans une transaction annulée à la fin (`RefreshDatabase`). 93 tests :

| Fichier | Ce qu'il couvre |
| --- | --- |
| `tests/Feature/ProfesseurTest.php` | Création, modification, unicité de l'email (actif / supprimé), suppression logique et restauration |
| `tests/Feature/ParametreTest.php` | `Parametre::valeur()`, seeder relancé sans écraser une valeur modifiée, refus des valeurs non entières ou négatives |
| `tests/Feature/CoursTest.php` | CRUD, unicité et longueur du code, suppression logique, refus de supprimer un cours affecté |
| `tests/Feature/ClasseTest.php` | Création, suppression logique et restauration, réutilisation d'un code supprimé |
| `tests/Feature/AffectationTest.php` | Création via GraphQL, messages d'erreur clairs, suppression / restauration, professeur supprimé et restauré avec ses affectations, refus de supprimer une classe affectée |
| `tests/Feature/AffectationPointeeTest.php` | Champs verrouillés d'une affectation pointée, règle de la date de fin, restauration d'un pointage |
| `tests/Feature/ChevauchementTest.php` | Refus des créneaux qui se chevauchent (même professeur, même classe), créneaux contigus, autres jours, autres périodes, restauration en conflit |
| `tests/Feature/PointageTest.php` | La fenêtre de pointage minute par minute (−31, −30, à l'heure, +30, +31), mauvais jour, hors période, un seul pointage accepté par séance et par créneau, tolérance lue dans le Paramétrage, refus enregistrés |
| `tests/Feature/FacturationTest.php` | Pointages pris en compte, taux par défaut, affectation ou professeur supprimés, mois déjà facturé, régénération, facture figée, montants en FCFA entiers |
| `tests/Feature/ExampleTest.php`, `tests/Unit/ExampleTest.php` | Tests par défaut de Laravel |

Vérifier aussi le schéma GraphQL :

```bash
php artisan lighthouse:validate-schema
```

## 11. Décisions de conception

Décidées en réunion n°2 :

1. Un pointage est identifié par (affectation, date du cours). Début du cours = date du cours + `heure_debut` de l'affectation.
2. Taux horaire : `taux_horaire` du professeur (facultatif), sinon `taux_horaire_defaut` du Paramétrage.
3. Tolérance : `tolerance_minutes = 30` dans le Paramétrage, bornes incluses.
4. Heure de référence : l'heure du serveur, jamais envoyée par le client (fuseau `Africa/Dakar`, réglé par `APP_TIMEZONE`).
5. Un seul pointage accepté par affectation et par jour ; les tentatives refusées sont enregistrées avec un motif.
6. Suppression logique : index uniques partiels, refus de supprimer un cours ou une classe qui a des affectations actives ; supprimer un professeur supprime aussi ses affectations, et le restaurer les ramène (règle modifiée après la réunion) ; la facturation compte les affectations et les professeurs supprimés depuis (un pointage supprimé, lui, est annulé).
7. Facturation : durée = `heure_fin − heure_debut`, montant = durée × taux (en FCFA entiers, calculé sur les minutes), facture figée ; pour regénérer, supprimer puis générer.
8. Lighthouse, un fichier `.graphql` par module importé depuis `schema.graphql`.

Les conventions de code détaillées sont dans [CONVENTIONS.md](CONVENTIONS.md).

## 12. Équipe

| Rôle | Travail fusionné sur `main` |
| --- | --- |
| Développeur A — gat0sy | Coordination et intégration des PR, modules Professeurs, Paramétrage, Affectations, Facturation, compléments du module Cours (refus de suppression, tests) |
| Développeur B — amedsow | Module Cours : modèle et API GraphQL (fusionné sur main)  |
| Développeur C — Youngshiesty | Module Classes, modèle Pointage, service et mutation `pointer` avec ses tests |

## 13. Limites connues / travail restant

**Pas encore sur `main`**
- Document d'exemples GraphQL.

**Imperfections connues**
- Messages de validation de Laravel en anglais (`APP_LOCALE=en`, pas de traductions françaises) ; les messages métier sont en français.
- Les heures des affectations sont renvoyées au format `08:00:00` alors que le client les envoie au format `08:00`.
- Le refus des chevauchements est vérifié par l'application seulement : deux créations simultanées du même créneau pourraient passer toutes les deux (pas de contrainte d'exclusion en base).
- Les durées des lignes de facture sont arrondies au centième (1 h 20 = 1,33 h) alors que les montants sont calculés sur les minutes exactes : la somme des durées affichées peut différer du total d'heures de quelques centièmes.
- `LigneFacture` expose `pointage_id` mais pas encore la relation vers le pointage : l'écran Facturation n'affiche donc pas le cours ni la classe de chaque ligne.
- Aucun écran ne liste les affectations supprimées : en restaurer une seule se fait dans GraphiQL (`restoreAffectation`).
- Restaurer un cours ou une classe dont le code a été repris entre-temps renvoie « Internal server error » au lieu d'un message clair (la restauration est bien refusée).
