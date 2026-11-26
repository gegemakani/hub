# DGTT Hub V1.2 — Rapport de tests et de recette (sécurité)

**Date** : 26/11/2026. **Branche** : `security-kiosk-v1.2`.

**Environnement** :

- poste de développement Windows 11, Docker Desktop ;
- base de **copie** (conteneur de test `dgtt_v11_testdb`, bases `dgtt_hub`, `dgtt_hub_testing`, `dgtt_hub_sauv_test`) ;
- pile complète Docker Compose isolée (projet `dgtt_v12_recette`, secrets jetables) ;
- émulateur Android TV x86_64.

**Aucun test n'a été exécuté sur la production.**

## 1. Synthèse

| Domaine | Résultat |
|---|---|
| Tests automatisés backend (PHPUnit) | ✅ **44/44** (225 assertions), dont 21 nouveaux tests de sécurité |
| Tests automatisés application TV (Flutter) | ✅ **41/41**, dont 8 nouveaux |
| Tests automatisés sauvegarde et restauration | ✅ **17/17** |
| Frontend | ✅ `tsc` sans erreur, `next build` réussi, `npm audit` : 0 |
| Pile complète déployée par `deploy.sh` (installation, puis mise à jour) | ✅ |
| HTTPS, TLS, en-têtes, WSS | ✅ |
| Authentification par cookie, CSRF, session unique | ✅ |
| Navigateur sous la CSP de production | ✅ 0 violation |
| Application TV en HTTPS/WSS avec l'autorité interne | ✅ (refus correct sans nom couvert) |
| Images Docker (Trivy) | ✅ 0 élevée ou critique, sauf `gosu` (résiduel documenté) |

## 2. Tests automatisés backend — `backend/tests/Feature/SecuriteTest.php`

| Test | Vérifie |
|---|---|
| connexion_echec_et_succes_sont_journalises_sans_mot_de_passe | `auth.echec_connexion` avec IP, `auth.connexion` ; mot de passe absent du journal |
| blocage_apres_cinq_echecs_depuis_le_meme_poste | 429 au 6ᵉ essai, même avec le bon mot de passe ; `auth.blocage` |
| blocage_du_compte_meme_en_changeant_d_adresse_ip | 429 après 10 échecs répartis sur 10 IP |
| session_unique_la_nouvelle_connexion_revoque_l_ancienne | le 1ᵉʳ jeton est révoqué, il ne reste qu'un jeton |
| le_jeton_expire_selon_la_duree_de_session | `expires_at` ≤ durée de session |
| mode_spa_cookie_ne_renvoie_aucun_jeton | mode cookie : aucun jeton créé ni renvoyé |
| compte_desactive_rejete_meme_avec_un_jeton_valide | 401, jetons révoqués, journal |
| desactivation / changement_de_role_par_l_administrateur_revoque_les_sessions | révocation immédiate |
| deconnexion_revoque_le_jeton | jeton supprimé, `auth.deconnexion` |
| l_appelant_n_accede_ni_aux_usagers_ni_aux_dossiers | 403 sur usagers, dossiers et PDF ; file d'appel accessible ; refus journalisés |
| les_cinq_roles_existent_toujours | les 5 rôles s'authentifient |
| consultation_d_une_fiche_usager_est_journalisee_pour_tous_les_roles | agent, cible, code HTTP |
| la_preuve_n_est_pas_publique_et_exige_une_authentification | absente du disque public, 401 sans session |
| la_consultation_d_une_preuve_est_autorisee_et_journalisee | 200, `no-store`, `nosniff`, journal |
| la_preuve_est_refusee_aux_roles_non_autorises | appelant 403 ; guichetier d'un autre dossier 403 |
| la_preuve_d_un_autre_dossier_est_introuvable | 404 (liaison stricte dossier ↔ réouverture) |
| le_journal_d_audit_refuse_modification_et_suppression | `UPDATE`, `DELETE` et `TRUNCATE` refusés par PostgreSQL |
| la_synthese_vocale_n_envoie_rien_a_un_service_externe_par_defaut | aucune requête HTTP sortante |
| la_synthese_vocale_valide_le_texte | texte vide ou de plus de 300 caractères refusé |
| la_recherche_resiste_a_l_injection_sql | charges d'injection sans effet, table intacte |

Les 23 tests V1.1 (doublons de permis, file d'attente, administrateur, statistiques) passent toujours : **pas de régression**.

> Laravel désactive la vérification CSRF pendant les tests unitaires. Elle a été vérifiée de bout en bout (§ 5).

**Anomalie trouvée et corrigée pendant les tests** : `config/cache.php` lisait l'ancienne variable `CACHE_DRIVER`. Le `CACHE_STORE=array` des tests était donc ignoré, et les compteurs de limitation s'écrivaient dans le cache fichier partagé. Correction : lecture de `CACHE_STORE`, avec `CACHE_DRIVER` en repli.

## 3. Application TV — `flutter test`

41/41 tests réussis, dont :

- `certificats_service_test.dart` :
  - installation de l'autorité interne ;
  - absence d'autorité ;
  - fichier invalide ;
  - certificat PEM corrompu ;
  - **absence de tout contournement de certificat dans le code source** ;
- `websocket_origine_test.dart` : en-tête `Origin` dérivé de l'adresse WSS.

## 4. Sauvegarde et restauration — `scripts/sauvegarde/tester.sh` (17/17)

| # | Scénario | Résultat |
|---|---|---|
| 1 | sauvegarde quotidienne, copie distante, aucun contenu lisible dans l'archive | ✅ |
| 2 | vérification de restauration complète | ✅ |
| 3 | archive altérée (1 octet) | ✅ refusée |
| 4 | archive substituée avec empreintes recalculées | ✅ refusée (lien clé ↔ archive) |
| 5 | mauvaise clé privée | ✅ refusée |
| 6 | pièce justificative manquante | ✅ détectée et signalée dans le rapport |
| 7 | sauvegarde complète, puis restauration | ✅ |
| 8 | rotation locale, copies distantes conservées | ✅ |
| 9 | échec de sauvegarde : code d'erreur, alerte, historique `ECHEC`, aucun fichier partiel | ✅ |

Également vérifiés :

- `generer-cles.sh` refuse un dossier situé dans le dépôt ;
- `dechiffrer.sh` refuse un dossier non vide et une mauvaise clé ;
- `restaurer.sh` refuse une base non vide (15 tables), restaure dans une installation vide (projet `dgtt_v12_secours`), puis refuse un second passage.

## 5. Recette sur la pile complète (Docker Compose, projet `dgtt_v12_recette`)

### 5.1 Déploiement

| Étape | Résultat |
|---|---|
| `deploy.sh` (1ʳᵉ installation) | ✅ secrets contrôlés, images construites, migrations, services démarrés, passerelle *healthy* |
| `deploy.sh` (mise à jour) | ✅ sauvegarde **complète chiffrée**, copie distante, **vérification de restauration 10/10**, aucune migration en attente, redémarrage |
| Ports publiés | ✅ **uniquement 80 et 443** (gateway) ; db, backend, reverb et frontend internes |

**Anomalies trouvées et corrigées** :

1. `docker compose wait db` attend l'**arrêt** du conteneur, pas sa disponibilité. Le déploiement restait bloqué (le défaut était présent depuis la V1.1). La commande est remplacée par une boucle `pg_isready`.
2. Une base démarrée mais vide était prise pour une installation existante, et la sauvegarde s'arrêtait. La détection repose désormais sur la présence de la table `migrations`.
3. Le point d'entrée du backend lance un *seed* avant toute commande. Les migrations de `deploy.sh` et la restauration contournent donc le point d'entrée (`--entrypoint ""`).

### 5.2 Contrôles HTTPS / WSS (OpenSSL depuis un conteneur Linux sur la pile complète ; versions TLS, chemins bloqués et en-têtes également vérifiés sur la passerelle de test, de configuration identique)

| Contrôle | Attendu | Obtenu |
|---|---|---|
| `http://…/login` | 301 vers HTTPS | ✅ 301 `https://localhost/login` |
| TLS 1.0 / 1.1 | refusé | ✅ refusé |
| TLS 1.2 / 1.3 | accepté | ✅ ECDHE-ECDSA-AES256-GCM / TLS_AES_256_GCM_SHA384 |
| Certificat sans l'autorité | refus | ✅ code 60 |
| Nom non couvert par le certificat | refus | ✅ code 60 |
| En-têtes (interface et API) | HSTS, CSP, XFO, nosniff, Referrer, Permissions, COOP | ✅ tous présents ; `X-Powered-By` supprimé |
| `/storage/…`, `/_next/image`, `/.env`, `/.git/config`, `/apps/…` | 404 | ✅ |
| En-tête `Host` falsifié | refus | ✅ 400 |
| `GET /sanctum/csrf-cookie` | 204 | ✅ |
| Connexion **sans** `X-XSRF-TOKEN` | 419 | ✅ 419 |
| Connexion avec CSRF | 200, sans jeton | ✅ 200, 0 jeton dans la réponse |
| Cookie `dgtt_hub_session` | HttpOnly, Secure | ✅ HttpOnly=1, Secure=TRUE |
| `/api/auth/me` puis déconnexion puis `/me` | 200 / 200 / 401 | ✅ |
| WSS, origine autorisée | connexion | ✅ 101 + `connection_established` |
| WSS, origine étrangère ou absente | refus | ✅ `Origin not allowed` (4009) |
| `/api/tts` (moteur local) | audio, aucune sortie réseau | ✅ 200 `audio/wav`, 104 610 octets |

### 5.3 Session unique et journal (passage par le proxy Next.js, base de copie)

| Étape | Obtenu |
|---|---|
| connexion du poste A, puis `/me` | 200 |
| connexion du même compte sur le poste B | 200 |
| `/me` sur le poste A | ✅ **401** (session révoquée) |
| déconnexion du poste B, puis `/me` | 200, puis ✅ 401 |
| journal | ✅ `auth.echec_connexion`, `auth.connexion` ×2, `auth.deconnexion`, avec IP |

### 5.4 Navigateur (Chrome sans interface, CSP de production injectée)

| Contrôle | Obtenu |
|---|---|
| Connexion par le formulaire | ✅ redirection vers l'espace administrateur |
| `localStorage` | ✅ uniquement `dgtt-auth.user` ; **aucun jeton** |
| Cookie de session lisible par JavaScript | ✅ non (HttpOnly) |
| Pages Dossiers et Appel | ✅ affichées (10 dossiers) |
| Violations CSP | ✅ **0** |
| Déconnexion | ✅ 200, puis `/me` 401 |

### 5.5 Application TV (émulateur Android TV, APK V1.2 avec l'autorité interne)

| Scénario | Obtenu |
|---|---|
| Certificat valide mais IP `10.0.2.2` non couverte | ✅ **refus** REST et WSS : `CERTIFICATE_VERIFY_FAILED: IP address mismatch` |
| Certificat réémis pour `10.0.2.2`, passerelle rechargée sans redémarrer l'application | ✅ reconnexion automatique, synchronisation HTTPS (200), abonnement WSS `queue-display` |
| Appel d'un usager depuis l'API, avec origines Reverb restreintes | ✅ affiché en temps réel (« APPEL EN COURS », historique), état « EN LIGNE » |

### 5.6 Certificat (renouvellement)

| Scénario | Obtenu |
|---|---|
| Certificat absent, autorité absente | ✅ alerte, code 1 |
| Autorité présente | ✅ réémission ; alerte si le rechargement de la passerelle échoue |
| Certificat valide (plus de 30 jours) | ✅ aucun renouvellement, code 0 |

### 5.7 Dépendances et images

Voir `02_VULNERABILITES.md` :

- `npm audit` : 0 ;
- `composer audit` : 0 ;
- Trivy : backend, frontend et nginx à 0 ; postgres : `gosu` en résiduel.

## 6. Limites de la recette

- **Spécificités du poste de développement**, sans incidence sur le serveur Linux :
  - l'antivirus Kaspersky du poste intercepte TLS et bloque les certificats inconnus, et Schannel (Windows) exige une vérification de révocation. Les contrôles HTTPS ont donc été faits avec OpenSSL depuis un conteneur Linux, et le parcours navigateur sur `localhost:3000` avec les en-têtes de production injectés. **La protection antivirus n'a pas été contournée** ;
  - Git Bash convertit les chemins `/var/…` passés aux commandes Windows. Les scripts ont été exécutés avec `MSYS2_ARG_CONV_EXCL`, ce qui n'est pas nécessaire sous Linux.
- Le moteur `espeak-ng` est présent dans l'image du backend (200 `audio/wav`). Il est absent du poste Windows, où le test automatisé accepte la réponse 503 « moteur indisponible ».
- **Non testé** : bascule réelle vers un serveur de secours, avec changement d'adresse (procédure § 5.4 du document 06, exercice à planifier) ; obtention d'un certificat Let's Encrypt (pas de domaine public).
