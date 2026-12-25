# Installer l'application sur votre serveur

Ce guide s'adresse à la personne qui administre le serveur de l'entreprise. L'application tourne chez vous, avec Docker : vos données ne quittent pas votre serveur. Une installation sert **une seule entreprise**, à une seule adresse.

Ce qui n'existe pas dans cette version : l'abonnement et ses factures, l'inscription en ligne, la démo publique et l'accès du support à distance. Tout le reste est identique.

## 1. Ce qu'il faut

| | |
|---|---|
| Serveur | Linux 64 bits (Ubuntu 24.04 ou Debian 12, par exemple), 2 processeurs, 4 Go de mémoire, 20 Go de disque libres |
| Logiciels | Docker Engine avec Compose v2, `git`, `openssl` |
| Réseau | Accès à Internet pendant l'installation et les mises à jour (images Docker, paquets) ; ports 80 et 443 libres |
| Adresse | Un nom comme `rh.votre-entreprise.ma` qui mène au serveur (DNS interne ou public) |
| HTTPS | Un certificat pour ce nom, ou un proxy qui s'en occupe déjà |
| E-mail | Un compte SMTP pour envoyer invitations, mots de passe oubliés et rappels |

Le compte qui lance les scripts doit pouvoir utiliser Docker. Cela équivaut à être administrateur du serveur : réservez-le à votre équipe informatique.

## 2. Installer

```bash
sudo mkdir -p /opt/tadbir-rh && sudo chown "$USER" /opt/tadbir-rh
git clone ADRESSE_DU_DEPOT /opt/tadbir-rh
cd /opt/tadbir-rh/deploy/on-premise
./install.sh
```

Ce premier lancement crée le fichier `.env` avec de nouvelles clés. Ouvrez-le et remplissez au moins :

- `APP_URL` : l'adresse que les employés ouvriront, `https://` compris ;
- `WEB_MODE` : `https` ou `http` (partie 3) ;
- les réglages `MAIL_*` (partie 4).

Mettez entre apostrophes une valeur qui contient `$`, `#` ou une espace : `MAIL_PASSWORD='mot$de#passe'`.

Relancez ensuite :

```bash
./install.sh
```

Le script construit l'application, crée la base, démarre tout, puis demande le nom de l'entreprise et le premier compte Administrateur. Le mot de passe est tapé au clavier et n'est écrit dans aucun fichier. Ouvrez l'adresse, connectez-vous, et suivez la page **Aide**.

Si une étape échoue, corrigez la cause et relancez `./install.sh` : il reprend sans rien effacer.

> **Gardez une copie de `APP_KEY`** (dans `.env`) hors du serveur, par exemple dans le coffre de mots de passe de l'entreprise. Sans elle, les CIN, RIB et salaires enregistrés sont définitivement illisibles.

## 3. HTTPS

**Avec votre certificat** (`WEB_MODE=https`) : déposez dans `deploy/on-premise/certs/`

- `fullchain.pem` : le certificat suivi des certificats intermédiaires ;
- `privkey.pem` : la clé privée, sans phrase secrète.

Après un renouvellement, remplacez les deux fichiers puis :

```bash
docker compose restart web
```

**Derrière votre proxy** (`WEB_MODE=http`) : le proxy reçoit le HTTPS et transmet en HTTP au port `HTTP_BIND`. Il doit garder le nom demandé (`Host`) et envoyer `X-Forwarded-For` et `X-Forwarded-Proto`. Indiquez son adresse dans `TRUSTED_PROXIES` : sans cela, le journal des accès montre l'adresse du proxy à la place de celle des personnes, et les liens commencent par `http://`.

- Proxy sur une autre machine : son adresse IP, et un pare-feu qui réserve le port au proxy.
- Proxy sur le même serveur : `HTTP_BIND=127.0.0.1:8080` et `TRUSTED_PROXIES=*`. L'étoile n'est sûre que parce que le port n'est ouvert que sur le serveur lui-même.

N'utilisez pas l'application en HTTP simple : le cookie de connexion ne circule qu'en HTTPS et la connexion échouerait.

Après tout changement de `.env` :

```bash
docker compose up -d
```

Si vous changez `APP_URL`, relancez plutôt `./install.sh`, qui met aussi à jour le nom du serveur web.

## 4. E-mail

Port 587 avec STARTTLS dans la plupart des cas. Pour le port 465, ajoutez `MAIL_SCHEME=smtps`. Pour essayer, demandez un mot de passe oublié depuis la page de connexion. En cas d'erreur :

```bash
docker compose logs --tail 50 app
```

## 5. Sauvegarder

```bash
./backup.sh
```

L'application reste ouverte. Le script crée une archive datée dans `BACKUP_DIR` : base de données, documents déposés et `.env` (donc `APP_KEY`), avec des empreintes qui prouvent qu'elle est intacte. Les archives de plus de `BACKUP_KEEP_DAYS` jours (30) sont effacées, seulement après une sauvegarde réussie.

Chaque nuit à 2 h, avec `crontab -e` :

```cron
0 2 * * * /opt/tadbir-rh/deploy/on-premise/backup.sh >> /opt/tadbir-rh/deploy/on-premise/backups/journal.txt 2>&1
```

Créez d'abord le dossier : `mkdir -p backups`. Regardez ce journal de temps en temps : une sauvegarde ratée ne prévient personne.

**Chiffrez-les.** Une archive contient toutes les données personnelles et la clé qui les lit. Écrivez une longue phrase secrète sur la première ligne d'un fichier, et donnez son chemin complet :

```bash
openssl rand -base64 33 > /opt/tadbir-rh/phrase-sauvegarde.txt
chmod 600 /opt/tadbir-rh/phrase-sauvegarde.txt
# dans .env : BACKUP_PASSPHRASE_FILE=/opt/tadbir-rh/phrase-sauvegarde.txt
```

Gardez cette phrase ailleurs aussi. Si elle est perdue, les archives sont inutilisables.

**Copiez les archives sur une autre machine.** Une sauvegarde qui reste sur le même disque disparaît avec lui.

**Données supprimées ou anonymisées (loi 09-08).** Elles restent dans les archives plus anciennes jusqu'à leur effacement (`BACKUP_KEEP_DAYS`) : appliquez la même durée à vos copies sur d'autres machines. Après la restauration d'une ancienne archive, ouvrez « Protection des données » et confirmez de nouveau les suppressions listées.

## 6. Restaurer

```bash
./restore.sh /chemin/vers/tadbir-rh-AAAAMMJJ-HHMMSS.tar.gz.enc
```

Le script vérifie l'archive **avant** de toucher à quoi que ce soit, demande de taper `RESTAURER`, sauvegarde l'état actuel, remplace la base et les documents, puis contrôle la chaîne du journal des accès. L'application est arrêtée pendant le remplacement.

**Sur un serveur neuf** : installez Docker, récupérez l'application (`git clone`), **ne lancez pas** `install.sh`, copiez l'archive et lancez `restore.sh` avec `--phrase FICHIER` si elle est chiffrée. Les réglages viennent de l'archive. En HTTPS, déposez d'abord le certificat dans `certs/` : il n'est pas dans l'archive.

Options : `--yes` (ne pas demander de confirmation), `--sans-sauvegarde` (ne pas sauvegarder l'état actuel), `--sans-construction` (réutiliser l'application déjà construite : pour restaurer sans Internet sur le même serveur).

**Faites l'essai une fois par trimestre** sur une autre machine : une sauvegarde jamais restaurée n'est pas une sauvegarde sûre.

## 7. Mettre à jour

```bash
./update.sh
```

Il sauvegarde, récupère la nouvelle version, la construit pendant que l'ancienne répond encore, puis arrête l'application quelques instants pour mettre à niveau les tables. En cas d'échec, il affiche les deux commandes pour revenir en arrière.

Si vous recevez les fichiers autrement que par `git`, remplacez-les puis lancez `./update.sh --sans-git`.

## 8. Au quotidien

Dans `deploy/on-premise` :

| Besoin | Commande |
|---|---|
| État des services | `docker compose ps` |
| Journaux | `docker compose logs --tail 100 app` |
| Redémarrer | `docker compose restart` |
| Arrêter / démarrer | `docker compose stop` / `docker compose up -d` |
| Contrôler le journal des accès | `docker compose exec app php artisan audit:verify` |

> `docker compose down -v` **efface la base et les documents**. N'utilisez jamais `-v`.

**Connecter un autre logiciel** (paie, pointeuse, tableau de bord) : l'Administrateur crée une clé sur la page « Connexions API ». Le logiciel lit alors les données, sans pouvoir les modifier, à `https://<votre adresse>/api/v1` ; la documentation pour son prestataire est à `https://<votre adresse>/documentation-api`. S'il ne tourne pas sur votre réseau, il doit pouvoir joindre ce serveur, et votre proxy doit laisser passer l'en-tête `Authorization`.

## 9. Problèmes courants

| Ce que vous voyez | Cause probable |
|---|---|
| Erreur 421 | L'adresse ouverte n'est pas celle d'`APP_URL`. Corrigez `APP_URL` et relancez `./install.sh`. |
| La connexion revient à la page de connexion | Le site est ouvert en HTTP. Passez en HTTPS. |
| Les liens des e-mails commencent par `http://` | `APP_URL` sans `https://`, ou `TRUSTED_PROXIES` vide derrière un proxy. |
| Erreur 502 | L'application démarre encore, ou s'est arrêtée : `docker compose ps`, puis les journaux. |
| « port is already allocated » | Un autre logiciel utilise le port 80 ou 443 : changez `HTTP_BIND` / `HTTPS_BIND`. |
| Fichier refusé (erreur 413) | Plus de 40 Mo en un seul envoi. |
| « APP_KEY est vide » | Reprenez la clé de votre copie ou d'une sauvegarde. N'en créez pas une nouvelle. |
