<?php

return [
    /*
    | V1.2 — Moteur de synthèse vocale des appels :
    |  - local  : espeak-ng sur le serveur (par défaut, aucune donnée ne sort du réseau)
    |  - google : service externe, à activer explicitement (le texte, qui contient
    |             le nom de l'usager, est alors transmis à Google)
    */
    'fournisseur' => strtolower((string) env('TTS_FOURNISSEUR', 'local')),
];
