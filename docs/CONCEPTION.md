# Note de conception

## Principe

Une seule classe, `app/Actions/ProcessPayment.php`, modifie l'état d'un paiement. Les contrôleurs valident la saisie puis l'appellent. PostgreSQL garde de son côté les règles importantes sous forme de contraintes, afin qu'une erreur dans le code ne suffise pas à corrompre un solde.

## Données

| Table | Rôle | Contraintes |
|---|---|---|
| `users` | compte et solde | `balance NUMERIC(19,4)`, `CHECK (balance >= 0)` |
| `payments` | demande, référence, statut | référence unique, couple (utilisateur, clé d'idempotence) unique, montant strictement positif |
| `ledger_entries` | journal : ouverture du compte et débits | au plus une ligne par paiement ; l'application peut y écrire, mais ne peut ni modifier ni supprimer une ligne |

Le solde d'un utilisateur est égal à son ouverture moins la somme de ses débits.

## Traitement d'un paiement

0. **Vérifier.** Une nouvelle demande supérieure au solde est refusée avec un message, sans créer de paiement. L'étape 2 refait ce contrôle sous verrou, car le solde peut changer entre les deux.
1. **Réserver.** Le paiement est enregistré avec le statut `PENDING` et validé en base. Si la clé existe déjà pour cet utilisateur, le paiement existant est relu. Une même clé avec un autre montant, une autre description ou un autre bénéficiaire est refusée.
2. **Régler.** Dans une seconde transaction, on verrouille le paiement puis l'utilisateur, toujours dans cet ordre. Si le solde suffit, le débit, la ligne de journal et le statut `COMPLETED` sont validés ensemble. Sinon le paiement passe à `FAILED` avec le motif `INSUFFICIENT_FUNDS`, sans débit.
3. **En cas d'erreur** pendant le règlement, tout est annulé, puis le paiement passe à `FAILED` avec le motif `PROCESSING_ERROR`.
4. **Si le processus s'arrête** entre les deux étapes, le paiement reste `PENDING` et rien n'est débité. Rejouer la même demande termine le traitement.

`FAILED` est définitif. Un nouvel essai est une nouvelle demande, avec une nouvelle clé.

## Montants

Les montants restent des chaînes de caractères du navigateur jusqu'à la base, et PHP calcule avec `Brick\Math\BigDecimal`. Aucun calcul n'utilise de nombre flottant.

L'application accepte 4 décimales, car une taxe de 19,25 % sur un montant entier en produit au plus 4 (101 x 0,1925 = 19,4425). Au-delà, la saisie est refusée. L'application n'arrondit donc jamais. Elle ne calcule pas la TVA, que le sujet ne demande pas.

## Choix et compromis

- **PostgreSQL** pour ses verrous de ligne et son type décimal exact.
- **Deux transactions plutôt qu'une.** Une seule aurait suffi à protéger le solde, mais une panne n'aurait laissé aucune trace de la demande.
- **Pas de file d'attente.** Le sujet ne prévoit aucun prestataire externe à appeler. Elle aurait ajouté un processus à surveiller sans protéger davantage le solde.
- **Laravel, Inertia et React** dans une seule application, sans API publique à sécuriser séparément.
- **Connexion obligatoire.** Payer, consulter un paiement, l'historique et le solde concernent l'argent d'une personne. L'identifiant de l'utilisateur vient de la session, jamais de la requête. Le paiement d'un autre utilisateur renvoie la même erreur 404 qu'une référence inconnue.
- **Deux rôles PostgreSQL.** Les migrations utilisent `app_owner`, et l'application `app_user`, qui n'a pas le droit de supprimer des lignes.
