# Mini-système de paiement

Application web permettant à un utilisateur disposant d'un solde en FCFA d'effectuer des paiements, de les retrouver par leur référence et de consulter son historique et son solde.

Technologies : Laravel 13, Inertia, React 19, PrimeReact 10, PostgreSQL 18, Docker.

La note de conception se trouve dans [docs/CONCEPTION.md](docs/CONCEPTION.md).

## Installer et lancer

Il faut Docker avec Docker Compose. Rien d'autre n'est à installer sur la machine.

```bash
git clone https://github.com/kiri1101/dw-pay.git
cd dw-pay
docker compose up --build
```

Le premier lancement télécharge les images et les dépendances, ce qui peut prendre plusieurs minutes. La base est ensuite créée et les comptes de démonstration sont chargés automatiquement.

Ouvrez ensuite http://127.0.0.1:8000. Le port 8000 doit être libre.

## Comptes de démonstration

Le mot de passe est `demo-password-only` pour les trois comptes.

| Utilisateur | Adresse e-mail | Solde initial |
|---|---|---|
| Awa Ngono | awa@example.test | 100 000 FCFA |
| Brice Talla | brice@example.test | 20 000 FCFA |
| Carine Mbarga | carine@example.test | 1 000,5 FCFA |

Pour revenir à ces soldes, supprimez les données de démonstration avec `docker compose down -v`, puis relancez l'application.

## Essayer les fonctionnalités

1. **Paiement normal (A).** Connectez-vous avec le compte d'Awa, saisissez le numéro (8 à 15 chiffres) et le nom d'un bénéficiaire, puis payez 30 000. Le reçu affiche 100 000, moins 30 000, soit 70 000 FCFA.
2. **Solde insuffisant (B).** Connectez-vous avec le compte de Brice et payez 35 000. Un message d'erreur s'affiche, aucun paiement n'est créé et le solde reste à 20 000 FCFA. Si deux paiements simultanés dépassent ensemble le solde, celui qui arrive en second est déjà enregistré et passe à échoué, sans débit.
3. **Demande répétée (C).** Double-cliquez sur "Payer" : un seul paiement est créé et débité. Les tests automatisés rejouent aussi la même demande au serveur, et la même référence est renvoyée sans second débit.
4. **Décimales.** Avec le compte de Carine, payez 7,8. Le solde passe à 992,7 FCFA.
5. **Recherche.** Copiez une référence dans le champ de recherche. La référence d'un autre utilisateur est introuvable.

Les demandes simultanées (D) et les erreurs pendant le traitement (E) sont difficiles à provoquer à la main. Les tests automatisés les reproduisent.

## Lancer les tests

```bash
docker compose --profile test run --build --rm test
```

Les tests utilisent une base séparée, `digitwace_test`.

| Scénario | Fichier |
|---|---|
| A, B, C et E | `tests/Feature/ProcessPaymentTest.php` |
| D, avec deux vrais processus bloqués sur la même ligne puis libérés ensemble | `tests/Feature/ConcurrencyTest.php` |
| Connexion, accès aux paiements, validation des saisies | `tests/Feature/AuthTest.php`, `tests/Feature/PaymentHttpTest.php` |
| Ouverture de compte et montants | `tests/Feature/AccountTest.php`, `tests/Unit/MoneyTest.php` |

## Où trouver chaque demande du sujet

| Demande | Emplacement |
|---|---|
| Initialiser un utilisateur avec un solde | `database/seeders/DatabaseSeeder.php`, `app/Actions/OpenAccount.php` |
| Effectuer un paiement | tableau de bord, `app/Actions/ProcessPayment.php` |
| Consulter un paiement par sa référence | recherche, ou `/payments/{reference}` |
| Consulter l'historique et le solde | tableau de bord |

## Limites connues

- Les comptes sont créés par le seeder. Il n'y a ni inscription ni réinitialisation du mot de passe.
- Le bénéficiaire est enregistré avec le paiement, mais aucun compte n'est crédité. Le sujet ne demande que le débit.
- L'application est servie par le serveur intégré de PHP, qui convient à une démonstration mais pas à une mise en production.
- Les mots de passe de base de données du fichier `compose.yml` sont des valeurs de démonstration. La base n'est pas exposée hors de Docker.
- Un paiement resté en attente après un arrêt brutal n'est pas repris automatiquement. Il faut cliquer sur "Rejouer la demande".
- Si la page est rechargée avant la réponse du serveur, le formulaire crée une nouvelle clé. Consultez l'historique avant de payer à nouveau.
- Les tests de mutation automatiques ne couvrent que `ProcessPayment` : 64 mutations, 55 détectées (mesure faite avant l'ajout du bénéficiaire). Les 9 autres touchent surtout les horodatages, le contenu des journaux techniques et une sortie anticipée que la transaction revérifie.
- Onze modifications volontaires ont aussi été essayées à la main (verrous, transactions, contrôle des montants). Les tests en détectent dix. Le verrou posé sur le paiement au moment de le marquer en erreur n'est pas prouvé par un test.
- L'interface n'a pas de test automatisé. Elle a été vérifiée dans Chrome, sur grand écran et en 360 pixels de large.

## Outils d'intelligence artificielle

Le projet a été réalisé avec Claude Code (modèles Claude Opus 5.5 et Claude Sonnet 5.5). Les agents ont rédigé le code, les tests et la documentation, sur la base d'un cahier des charges et de décisions validés par le candidat. Chaque commit nomme le modèle qui l'a écrit.
