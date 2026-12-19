# Conventions du projet

Le schéma de la base : docs/MCD_pointage.svg

À lire avant d'écrire du code. En cas de doute, demander au développeur A avant de coder.

## Suppression logique (obligatoire)

Rien n'est jamais supprimé physiquement.

- Chaque modèle utilise le trait `SoftDeletes`.
- Interdit : `forceDelete()`, la directive `@forceDelete`, `DB::table(...)->delete()`, `cascadeOnDelete()`.
- Mutation de suppression = `@delete` (devient logique grâce au trait) + mutation `@restore` associée, avec les arguments en `@whereKey`.
- Les requêtes de liste portent `@softDeletes` (ajoute l'argument `trashed: WITH | ONLY | WITHOUT`).
- Supprimer un cours ou une classe qui a encore des affectations actives est refusé (supprimer un professeur supprime aussi ses affectations) : lever une `GraphQL\Error\Error` dans l'événement `deleting` du modèle.
- Les données passées (facturation) se lisent avec `withTrashed()`.

## Unicité

- Une colonne unique = un index unique **partiel** `WHERE deleted_at IS NULL` (déjà créé dans les migrations).
- Règle de validation correspondante : `unique:table,colonne,NULL,id,deleted_at,NULL`.

## Contraintes en base

Contraintes CHECK posées par les migrations (PostgreSQL) :

- `affectations.jour_semaine` entre 1 et 7 ;
- `affectations.heure_fin > heure_debut` ;
- `affectations.date_fin >= date_debut` ;
- `pointages.statut` ∈ {`ACCEPTE`, `REFUSE`} ;
- `factures.mois` au format `AAAA-MM`.

En violer une renvoie une erreur PostgreSQL (`Internal server error` côté GraphQL), pas un message de validation Lighthouse. Valider ces règles avant l'écriture (`@rules` ou dans le service) pour renvoyer un message clair.

## Migrations

- **Seul le développeur A crée et modifie les migrations.** Les développeurs B et C écrivent modèles, fichiers `.graphql` et logique.
- Besoin d'une colonne ? Le demander au développeur A, ne pas éditer une migration fusionnée.
- Laravel devine mal certains noms français : les modèles déclarent `protected $table = 'cours';` (`Cours`) et `protected $table = 'lignes_facture';` (`LigneFacture`).

## GraphQL (Lighthouse)

- Un fichier par module dans `graphql/`, importé par `#import` depuis `schema.graphql`.
- Types au singulier en PascalCase (`Professeur`, `Affectation`).
- Champs = noms des colonnes (snake_case).
- Valeurs de statut en MAJUSCULES (`ACCEPTE`, `REFUSE`).
- Tout champ racine (`Query` / `Mutation`) doit avoir un résolveur (directive ou classe dans `app/GraphQL/Queries|Mutations`), sinon `lighthouse:validate-schema` échoue.
- Avant chaque push : `php artisan lighthouse:validate-schema` et `php artisan test`.

## Règles métier validées (réunion n°2)

- Un pointage = (`affectation_id`, `date_cours`). Début du cours = `date_cours` + `heure_debut` de l'affectation.
- Tolérance : `tolerance_minutes` (Paramétrage, 30 par défaut), bornes **incluses** : −30 et +30 min acceptés, −31 / +31 refusés.
- Heure de référence : heure du **serveur** (`APP_TIMEZONE=Africa/Dakar`), jamais envoyée par le client.
- Un seul pointage `ACCEPTE` par (affectation, date) (index unique partiel). Les tentatives refusées sont enregistrées avec `statut = REFUSE` et un `motif_refus`.
- `jour_semaine` au format ISO : 1 = lundi … 7 = dimanche.
- Taux horaire : `professeurs.taux_horaire`, sinon `taux_horaire_defaut` du Paramétrage.
- Facture : durée = `heure_fin − heure_debut`, montant = durée × taux ; figée dans `factures` + `lignes_facture`. Pour regénérer : supprimer (logiquement) puis regénérer.

## Git

- `main` est protégée. Une branche par module : `feature/<module>`.
- Chaque PR est relue par une autre personne. Seul le développeur A fusionne.
- `git pull` sur `main` avant de créer sa branche.
