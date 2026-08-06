<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Fiche PC — {{ $dossier->numero_dossier }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 10px; color: #000; line-height: 1.4; }

        /* ── En-tête institutionnel ── */
        .entete { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        .entete td { vertical-align: top; padding: 0 4px; }
        .entete .col-gauche { width: 33%; text-align: center; font-size: 8.5px; font-weight: bold; line-height: 1.6; }
        .entete .col-centre { width: 34%; text-align: center; }
        .entete .col-droite { width: 33%; }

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

        /* ── Visa table (top right) ── */
        .visa-table { border-collapse: collapse; width: 100%; }
        .visa-table th, .visa-table td {
            border: 1px solid #000;
            padding: 3px 8px;
            font-size: 9px;
            text-align: center;
        }
        .visa-table th { font-weight: bold; }
        .visa-table .visa-row td { height: 20px; }
        .visa-table .label-col { text-align: left; padding-left: 4px; }

        /* ── République (droite avec visa) ── */
        .col-droite-inner { font-size: 8.5px; font-weight: bold; text-align: center; line-height: 1.6; margin-bottom: 8px; }

        /* ── Affaire suivie par ── */
        .affaire { font-size: 9px; margin: 6px 0; }
        .affaire .dotted { display: inline-block; border-bottom: 1px solid #000; width: 70%; }

        /* ── Titre ── */
        .titre-bloc {
            border: 1px solid #000;
            text-align: center;
            padding: 6px 4px;
            font-weight: bold;
            font-size: 11px;
            margin: 8px 0;
            text-transform: uppercase;
        }

        /* ── Sections ── */
        .section-title {
            font-size: 10px;
            font-weight: bold;
            text-decoration: underline;
            margin: 10px 0 5px 0;
        }

        /* ── Champs ── */
        .champ { margin-bottom: 7px; font-size: 10px; }
        .pleine-ligne { border-bottom: 1px dotted #000; display: inline-block; min-width: 300px; }
        .champs-grille { width: 100%; border-collapse: collapse; }
        .champs-grille td { vertical-align: bottom; padding: 0 6px 5px 0; font-size: 10px; }
        .field-line { border-bottom: 1px dotted #000; display: block; width: 100%; min-height: 14px; }
        .field-label { font-size: 9.5px; }

        /* ── Tableau catégories ── */
        .cat-header { width: 100%; border-collapse: collapse; margin: 8px 0 4px 0; }
        .cat-header td { border: 1px solid #000; padding: 3px 6px; font-size: 10px; font-weight: bold; text-align: center; }
        .cat-header .label-col { text-align: left; font-size: 10px; }
        .cat-check { font-size: 12px; font-weight: bold; }

        /* ── Lignes catégories ── */
        .cat-line { margin-bottom: 5px; font-size: 10px; }
        .cat-line .cat-code { font-weight: bold; display: inline-block; width: 20px; }
        .cat-dline { border-bottom: 1px dotted #000; display: inline-block; }

        /* ── Shortcode / codification ── */
        .bottom-row { margin-top: 10px; font-size: 10px; }
        .shortcode-box { border: 1px solid #000; display: inline-block; padding: 2px 20px; min-width: 120px; font-family: monospace; }

        /* ── Fait à ── */
        .fait-a { text-align: right; margin-top: 14px; font-size: 10px; }
    </style>
</head>
<body>

    {{-- ── En-tête 3 colonnes ── --}}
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
                <div class="col-droite-inner">
                    REPUBLIQUE DU CONGO<br>
                    Unité * Travail * Progrès<br>
                    <span class="etoiles">* * * * * * * * * * * *</span>
                </div>
                {{-- Visa table en haut à droite --}}
                <table class="visa-table">
                    <thead>
                        <tr>
                            <th class="label-col"></th>
                            <th>Date</th>
                            <th>Visas</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="visa-row">
                            <td class="label-col">BOTR</td><td></td><td></td>
                        </tr>
                        <tr class="visa-row">
                            <td class="label-col">CSTR</td><td></td><td></td>
                        </tr>
                        <tr class="visa-row">
                            <td class="label-col">Secrétariat<br>DTUR</td><td></td><td></td>
                        </tr>
                    </tbody>
                </table>
            </td>
        </tr>
    </table>

    {{-- ── Affaire suivie par ── --}}
    <div class="affaire">
        Affaire suivie par&nbsp;: <span class="dotted"></span>
    </div>

    {{-- ── Titre ── --}}
    <div class="titre-bloc">
        FICHE DE RENOUVELLEMENT<br>DU PERMIS DE CONDUIRE
    </div>

    {{-- ── PARTIE RESERVEE A L'INTERESSE ── --}}
    <div class="section-title">PARTIE RESERVEE A L'INTERESSE</div>

    <div class="champ">
        Noms&nbsp;: <span class="pleine-ligne">{{ strtoupper($dossier->usager->nom) }}</span>
    </div>
    <div class="champ">
        Prénoms&nbsp;: <span class="pleine-ligne">{{ $dossier->usager->prenom }}</span>
    </div>

    <table class="champs-grille">
        <tr>
            <td style="width:50%;">
                <span class="field-label">Né (e)&nbsp;:</span>
                <span class="field-line"></span>
            </td>
            <td style="width:50%;">
                <span class="field-label">A&nbsp;:</span>
                <span class="field-line"></span>
            </td>
        </tr>
        <tr>
            <td>
                <span class="field-label">Nationalité&nbsp;:</span>
                <span class="field-line">{{ $dossier->usager->nationalite ?? '' }}</span>
            </td>
            <td>
                <span class="field-label">Téléphone&nbsp;:</span>
                <span class="field-line">{{ $dossier->usager->telephone ?? '' }}</span>
            </td>
        </tr>
    </table>

    <div class="champ">
        Adresse&nbsp;: <span class="pleine-ligne" style="min-width:400px;">{{ $dossier->usager->adresse ?? '' }}</span>
    </div>

    {{-- ── PARTIE RESERVEE A L'ADMINISTRATION ── --}}
    <div class="section-title" style="margin-top:12px;">PARTIE RESERVEE A L'ADMINISTRATION</div>

    @php
        $allCats   = ['A1', 'A', 'B', 'C', 'D', 'E', 'F', 'G'];
        $hasCat    = [];
        $catDetail = [];
        if ($dossier->permis) {
            foreach ($dossier->permis->categories as $c) {
                $hasCat[$c->categorie]    = true;
                $catDetail[$c->categorie] = $c;
            }
        }
    @endphp

    {{-- Tableau des catégories --}}
    <table class="cat-header">
        <tr>
            <td class="label-col" style="width:28%; font-size:10px;">CATEGORIE DU PERMIS</td>
            @foreach($allCats as $cat)
                <td style="width:9%;">
                    @if(isset($hasCat[$cat]))
                        <span class="cat-check">&#10003;</span>{{ $cat }}
                    @else
                        {{ $cat }}
                    @endif
                </td>
            @endforeach
        </tr>
    </table>

    {{-- Lignes par catégorie --}}
    @foreach($allCats as $cat)
    <div class="cat-line">
        <span class="cat-code">{{ $cat }}-N°&nbsp;:</span>
        <span class="cat-dline" style="width:160px;">
            @if(isset($catDetail[$cat])){{ $catDetail[$cat]->numero_permis }}@endif
        </span>
        &nbsp; Obtenu le&nbsp;:
        <span class="cat-dline" style="width:90px;">
            @if(isset($catDetail[$cat])){{ \Carbon\Carbon::parse($catDetail[$cat]->date_obtention)->format('d/m/Y') }}@endif
        </span>
        &nbsp; A&nbsp;
        <span class="cat-dline" style="width:130px;">
            @if(isset($catDetail[$cat])){{ $catDetail[$cat]->departement }}@endif
        </span>
    </div>
    @endforeach

    {{-- Codification + Shortcode --}}
    <div class="bottom-row">
        Codification&nbsp;:
        <span class="cat-dline" style="width:220px;">{{ $dossier->permis?->codification ?? '' }}</span>
        &nbsp;&nbsp; Shortcode&nbsp;: <span class="shortcode-box">{{ $dossier->numero_dossier }}</span>
    </div>

    {{-- Fait à Brazzaville --}}
    <div class="fait-a">
        Fait à Brazzaville, le&nbsp;{{ now()->format('d/m/Y') }}
    </div>

</body>
</html>
