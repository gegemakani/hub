<?php

return [
    /*
    | V1.2 — Borne d'accueil, présence et disponibilité des agents.
    */

    // Présence technique : un agent sans heartbeat depuis ce délai est DÉCONNECTÉ
    'presence_expiration' => (int) env('PRESENCE_EXPIRATION_SECONDES', 90),

    // Intervalle d'envoi du heartbeat par l'espace agent (secondes)
    'heartbeat' => (int) env('PRESENCE_HEARTBEAT_SECONDES', 30),

    // Guichet réservé aux demandes d'information (hors rotation d'enrôlement)
    'guichet_information' => env('BORNE_GUICHET_INFORMATION', 'G07'),

    // Inactivité avant retour automatique à l'accueil de la borne (secondes)
    'delai_inactivite' => (int) env('BORNE_DELAI_INACTIVITE_SECONDES', 60),

    // Durée d'affichage de l'écran de confirmation (secondes)
    'delai_confirmation' => (int) env('BORNE_DELAI_CONFIRMATION_SECONDES', 20),

    // Demandes acceptées par borne et par minute
    'limite_par_minute' => (int) env('BORNE_LIMITE_PAR_MINUTE', 20),
];
