# Espace membres : EPC & Manuels, Academy, Noélys

Demande d'accès, validation par l'administrateur, connexion et lecture des fichiers réservés. PHP 8.1 ou plus avec `pdo_sqlite`, sans dépendance. À héberger sur `espace.katapulse.com` : GitHub Pages n'exécute pas de PHP.

**Essayé en local seulement. Pas encore installé chez un hébergeur.**

## Installer (hébergement avec cPanel, comme Bluehost)

1. Créer le sous-domaine `espace.katapulse.com`, avec pour racine le dossier `espace-katapulse/public`.
2. Avec le gestionnaire de fichiers, envoyer et extraire l'archive pour obtenir `espace-katapulse/public` et `espace-katapulse/prive`, si possible hors de `public_html`.
3. Choisir PHP 8.1 ou plus pour ce sous-domaine et activer son certificat HTTPS.
4. Créer l'adresse `espace@katapulse.com`, qui envoie les messages (réglable dans `prive/config.php`).
5. Ouvrir `https://espace.katapulse.com`. La page demande un code : il est dans `prive/donnees/CODE-INSTALLATION.txt`. Créer le compte administrateur, avec l'identifiant de son choix ; son e-mail reçoit les demandes et les liens de connexion.
6. Si `espace-katapulse` a dû être placé sous `public_html`, vérifier que l’adresse directe de `prive/config.php` répond « 403 ».

## Fichiers réservés

Les déposer dans `prive/contenu/epc` et `prive/contenu/academy` avec le gestionnaire de fichiers. **Jamais dans ce dépôt, qui est public.** Pour choisir titres, textes et ordre, ajouter un `liste.json` dans le dossier :

```json
[{"fichier": "manuel.pdf", "titre": "Manuel technique", "texte": "Description courte"}]
```

Sans `liste.json`, tous les fichiers du dossier s'affichent. N'y mettre que des pages HTML de confiance : elles s'ouvrent à la même adresse que l'administration.

## À savoir

- L'administrateur n'a pas de mot de passe : il tape son identifiant, puis ouvre le lien reçu par e-mail, valable 15 minutes et une seule fois. L'identifiant seul n'ouvre rien. Si l'e-mail se perd, le même lien est dans `prive/donnees/LIEN-ADMINISTRATEUR.txt`.
- Noélys : l'espace affiche un bouton vers l'adresse `noelys` de `prive/config.php`. Il ne protège pas le portail lui-même, qui garde sa propre connexion.
- Un accès retiré ou suspendu cesse tout de suite. Une personne autorisée peut toutefois garder une copie de ce qu'elle a ouvert.
- Si un e-mail ne part pas, l'administrateur peut copier le lien de mot de passe et l'envoyer lui-même.
- `prive/donnees` contient des données personnelles : à sauvegarder, à ne pas partager. Aucune suppression automatique : la durée de conservation reste à fixer.

## Essais

`python3 tests/test_espace.py`
