<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Fiche CG — {{ $dossier->numero_dossier }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 10px; color: #000; line-height: 1.4; }

        /* ── En-tête institutionnel ── */
        .entete { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        .entete td { vertical-align: top; padding: 0 4px; }
        .entete .col-gauche { width: 33%; text-align: center; font-size: 8.5px; font-weight: bold; line-height: 1.6; }
        .entete .col-centre { width: 34%; text-align: center; }
        .entete .col-droite { width: 33%; text-align: center; font-size: 8.5px; font-weight: bold; line-height: 1.6; }

        .armoiries {
            width: 60px; height: 60px;
            border: 2px solid #000;
            border-radius: 50%;
            margin: 0 auto;
            display: table;
            line-height: 56px;
            text-align: center;
            font-size: 7px;
            font-weight: bold;
        }

        .etoiles { font-size: 8px; letter-spacing: 2px; }

        /* ── Ligne Affaire suivie par ── */
        .affaire { font-size: 9px; margin: 6px 0; }
        .affaire .dotted { display: inline-block; border-bottom: 1px solid #000; width: 70%; }

        /* ── Titre principal ── */
        .titre-bloc {
            border: 1px solid #000;
            text-align: center;
            padding: 6px 4px;
            font-weight: bold;
            font-size: 11px;
            margin: 8px 0;
            text-transform: uppercase;
        }

        /* ── Zone IMMATRICULATION + Visas ── */
        .immat-visa { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .immat-visa td { vertical-align: top; padding: 0; }
        .immat-box {
            border: 2px solid #000;
            width: 200px;
            height: 70px;
            display: block;
            padding: 4px;
        }
        .immat-label { font-size: 10px; font-weight: bold; margin-bottom: 4px; }
        .immat-value { font-size: 14px; font-weight: bold; font-family: monospace; letter-spacing: 2px; }

        /* ── Table visas ── */
        .visa-table { border-collapse: collapse; float: right; }
        .visa-table th, .visa-table td {
            border: 1px solid #000;
            padding: 3px 10px;
            font-size: 9px;
            text-align: center;
        }
        .visa-table th { font-weight: bold; }
        .visa-table .visa-row td { height: 18px; }

        /* ── Champs du formulaire ── */
        .champ { margin-bottom: 7px; font-size: 10px; }
        .champ .ligne { border-bottom: 1px dotted #000; display: inline-block; min-width: 200px; }
        .champ label { font-size: 10px; }

        .champs-grille { width: 100%; border-collapse: collapse; }
        .champs-grille td { vertical-align: bottom; padding: 0 6px 5px 0; font-size: 10px; }
        .champs-grille .field-line { border-bottom: 1px dotted #000; display: block; width: 100%; min-height: 14px; font-weight: normal; }
        .champs-grille .field-label { font-size: 9.5px; }

        /* ── Shortcode ── */
        .shortcode-bloc { margin: 10px 0; }
        .shortcode-box { border: 1px solid #000; display: inline-block; padding: 3px 20px; min-width: 160px; font-family: monospace; font-size: 10px; }

        /* ── Fait à ── */
        .fait-a { text-align: right; margin-top: 14px; font-size: 10px; }

        .pleine-ligne { border-bottom: 1px dotted #000; display: block; width: 100%; }
    </style>
</head>
<body>

    {{-- ── En-tête ── --}}
    <table class="entete">
        <tr>
            <td class="col-gauche">
                MINISTERE DES<br>
                TRANSPORTS, DE L'AVIATION<br>
                CIVILE ET DE LA MARINE<br>
                MARCHANDE<br>
                <span class="etoiles">* * * * * * * * * * * *</span><br>
                DIRECTION GENERALE DES<br>
                TRANSPORTS TERRESTRES<br>
                <span class="etoiles">* * * * * * * * * * * *</span><br>
                DIRECTION DES TRANSPORTS<br>
                URBAINS ET ROUTIERS<br>
                <span class="etoiles">* * * * * * * * * * * *</span>
            </td>
            <td class="col-centre">
                <div class="armoiries">RDC</div>
            </td>
            <td class="col-droite">
                REPUBLIQUE DU CONGO<br>
                Unité * Travail * Progrès<br>
                <span class="etoiles">* * * * * * * * * * * *</span>
            </td>
        </tr>
    </table>

    {{-- ── Affaire suivie par ── --}}
    <div class="affaire">
        Affaire suivie par&nbsp;: <span class="dotted"></span>
    </div>

    {{-- ── Titre ── --}}
    <div class="titre-bloc">
        FICHE DE RENSEIGNEMENT POUR RENOUVELLEMENT<br>DE LA CARTE GRISE
    </div>

    {{-- ── IMMATRICULATION + Visas ── --}}
    <table class="immat-visa">
        <tr>
            <td style="width:55%;">
                <div class="immat-box">
                    <div class="immat-label">IMMATRICULATION</div>
                    @if($dossier->carteGrise?->ancienne_immatriculation)
                        <div class="immat-value">{{ $dossier->carteGrise->ancienne_immatriculation }}</div>
                    @endif
                </div>
            </td>
            <td style="width:45%; text-align:right;">
                <table class="visa-table">
                    <thead>
                        <tr>
                            <th></th>
                            <th>Date</th>
                            <th>Visas</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="visa-row"><td style="text-align:left; padding-left:4px;">BOTR</td><td></td><td></td></tr>
                        <tr class="visa-row"><td style="text-align:left; padding-left:4px;">CSTR</td><td></td><td></td></tr>
                        <tr class="visa-row"><td style="text-align:left; padding-left:4px;">Secrétariat<br>DTUR</td><td></td><td></td></tr>
                    </tbody>
                </table>
            </td>
        </tr>
    </table>

    {{-- ── Noms / Prénoms ── --}}
    <div class="champ">
        Noms&nbsp;: <span class="ligne">{{ strtoupper($dossier->usager->nom) }}</span>
    </div>
    <div class="champ">
        Prénoms&nbsp;: <span class="ligne">{{ $dossier->usager->prenom }}</span>
    </div>

    {{-- ── Profession / Téléphone ── --}}
    <table class="champs-grille">
        <tr>
            <td style="width:50%;">
                <span class="field-label">Profession&nbsp;:</span>
                <span class="field-line">{{ $dossier->usager->profession ?? '' }}</span>
            </td>
            <td style="width:50%;">
                <span class="field-label">Téléphone&nbsp;:</span>
                <span class="field-line">{{ $dossier->usager->telephone ?? '' }}</span>
            </td>
        </tr>
    </table>

    {{-- ── Adresse ── --}}
    <div class="champ">
        Adresse&nbsp;: <span class="ligne" style="min-width:400px;">{{ $dossier->usager->adresse ?? '' }}</span>
    </div>

    <br>

    {{-- ── Véhicule ── --}}
    <table class="champs-grille">
        <tr>
            <td style="width:50%;">
                <span class="field-label">Genre&nbsp;:</span>
                <span class="field-line">{{ $dossier->carteGrise?->genre ?? '' }}</span>
            </td>
            <td style="width:50%;">
                <span class="field-label">Carrosserie&nbsp;:</span>
                <span class="field-line"></span>
            </td>
        </tr>
        <tr>
            <td>
                <span class="field-label">Marque&nbsp;:</span>
                <span class="field-line">{{ $dossier->carteGrise?->marque_vehicule ?? '' }}</span>
            </td>
            <td>
                <span class="field-label">Type&nbsp;:</span>
                <span class="field-line">{{ $dossier->carteGrise?->type_vehicule ?? '' }}</span>
            </td>
        </tr>
    </table>

    <div class="champ">
        N° du châssis&nbsp;: <span class="ligne" style="min-width:350px; font-family:monospace;">{{ $dossier->carteGrise?->numero_chassis ?? '' }}</span>
    </div>

    <table class="champs-grille">
        <tr>
            <td style="width:50%;">
                <span class="field-label">N° moteur&nbsp;:</span>
                <span class="field-line"></span>
            </td>
            <td style="width:50%;">
                <span class="field-label">Source d'énergie&nbsp;:</span>
                <span class="field-line">{{ $dossier->carteGrise?->source_energie ?? '' }}</span>
            </td>
        </tr>
        <tr>
            <td>
                <span class="field-label">Puissance administrative&nbsp;:</span>
                <span class="field-line">{{ $dossier->carteGrise?->puissance_admin ?? '' }}</span>
            </td>
            <td>
                <span class="field-label">Places assises&nbsp;:</span>
                <span class="field-line">{{ $dossier->carteGrise?->places_assises ?? '' }}</span>
            </td>
        </tr>
        <tr>
            <td>
                <span class="field-label">Poids autorisé en charge&nbsp;:</span>
                <span class="field-line"></span>
            </td>
            <td>
                <span class="field-label">Poids à vide&nbsp;:</span>
                <span class="field-line"></span>
                &nbsp; Charge utile&nbsp;: <span class="field-line" style="width:60px;"></span>
            </td>
        </tr>
        <tr>
            <td>
                <span class="field-label">Année de 1<sup>ère</sup> mise en circulation&nbsp;:</span>
                <span class="field-line">{{ $dossier->carteGrise?->annee_mise_circulation ?? '' }}</span>
            </td>
            <td>
                <span class="field-label">Couleur&nbsp;:</span>
                <span class="field-line"></span>
            </td>
        </tr>
    </table>

    {{-- ── Shortcode ── --}}
    <div class="shortcode-bloc">
        Shortcode&nbsp;: <span class="shortcode-box">{{ $dossier->numero_dossier }}</span>
    </div>

    {{-- ── Fait à Brazzaville ── --}}
    <div class="fait-a">
        Fait à Brazzaville, le&nbsp;{{ now()->format('d/m/Y') }}
    </div>

</body>
</html>
