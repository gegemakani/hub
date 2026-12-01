<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>DGTT Hub — Accueil et préenregistrement</title>
<style>
    @page { margin: 18mm 12mm 16mm 12mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1f2937; }
    h1 { font-size: 16px; color: #055f2d; margin: 0 0 2px 0; }
    h2 { font-size: 11px; color: #055f2d; margin: 14px 0 5px 0; border-bottom: 1px solid #055f2d; padding-bottom: 2px; }
    .meta { color: #6b7280; font-size: 8px; margin-bottom: 8px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
    th { background: #055f2d; color: #fff; text-align: left; padding: 3px 4px; font-size: 8px; }
    td { padding: 3px 4px; border-bottom: 1px solid #e5e7eb; }
    td.n, th.n { text-align: right; }
    tr:nth-child(even) td { background: #f9fafb; }
    .kpis td { border: 1px solid #e5e7eb; width: 25%; vertical-align: top; padding: 6px; }
    .kpi-v { font-size: 15px; font-weight: bold; color: #111827; }
    .kpi-l { font-size: 8px; color: #6b7280; }
    footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7px; color: #9ca3af; text-align: center; }
</style>
</head>
<body>
@php
    $i = $s['indicateurs'];
    $a = $s['agents'];
    $m = fn ($v) => $v === null ? '—' : number_format($v, 1, ',', ' ') . ' min';
    $n = fn ($v) => number_format((int) $v, 0, ',', ' ');
@endphp

<h1>Accueil des usagers — borne et préenregistrement</h1>
<div class="meta">
    Période du {{ \Illuminate\Support\Carbon::parse($f['date_debut'])->format('d/m/Y') }} au {{ \Illuminate\Support\Carbon::parse($f['date_fin'])->format('d/m/Y') }}
    · Généré le {{ $genereLe->format('d/m/Y à H:i') }} par {{ $auteur }}
</div>

<h2>Indicateurs</h2>
<table class="kpis">
    <tr>
        <td><div class="kpi-v">{{ $n($i['total']) }}</div><div class="kpi-l">Demandes préenregistrées</div></td>
        <td><div class="kpi-v">{{ $n($i['traitees']) }}</div><div class="kpi-l">Traitées (dossier créé)</div></td>
        <td><div class="kpi-v">{{ $n($i['demandes_information']) }}</div><div class="kpi-l">Demandes d'information</div></td>
        <td><div class="kpi-v">{{ $n($i['abandonnees']) }}</div><div class="kpi-l">Abandonnées</div></td>
    </tr>
    <tr>
        <td><div class="kpi-v">{{ $m($i['temps_moyen_attente_min']) }}</div><div class="kpi-l">Temps moyen d'attente</div></td>
        <td><div class="kpi-v">{{ $m($i['temps_moyen_prise_en_charge_min']) }}</div><div class="kpi-l">Temps moyen de prise en charge</div></td>
        <td><div class="kpi-v">{{ $m($i['temps_moyen_traitement_min']) }}</div><div class="kpi-l">Temps moyen de traitement</div></td>
        <td><div class="kpi-v">{{ $n($a['guichets_disponibles']) }}</div><div class="kpi-l">Guichets disponibles (instantané)</div></td>
    </tr>
</table>

<h2>Demandes par service</h2>
<table>
    <tr><th>Service</th><th class="n">Demandes</th></tr>
    <tr><td>Nouveaux permis</td><td class="n">{{ $n($i['permis_nouveau']) }}</td></tr>
    <tr><td>Duplicatas de permis</td><td class="n">{{ $n($i['permis_duplicata']) }}</td></tr>
    <tr><td>Nouvelles cartes grises</td><td class="n">{{ $n($i['carte_grise_nouvelle']) }}</td></tr>
    <tr><td>Duplicatas de cartes grises</td><td class="n">{{ $n($i['carte_grise_duplicata']) }}</td></tr>
</table>

<h2>Statuts</h2>
<table>
    <tr><th>En attente d'affectation</th><th>Affectées</th><th>En cours</th><th>Traitées</th><th>Annulées</th><th>Abandonnées</th></tr>
    <tr>
        <td>{{ $n($i['en_attente_affectation']) }}</td><td>{{ $n($i['affectees']) }}</td><td>{{ $n($i['en_cours']) }}</td>
        <td>{{ $n($i['traitees']) }}</td><td>{{ $n($i['annulees']) }}</td><td>{{ $n($i['abandonnees']) }}</td>
    </tr>
</table>

<h2>Agents (état au moment de l'export — connexion distincte de la disponibilité)</h2>
<table>
    <tr><th>Disponibles</th><th>Connectés non disponibles</th><th>Occupés</th><th>En pause</th></tr>
    <tr><td>{{ $a['disponibles'] }}</td><td>{{ $a['non_disponibles'] }}</td><td>{{ $a['occupes'] }}</td><td>{{ $a['en_pause'] }}</td></tr>
</table>

<h2>Par guichet</h2>
<table>
    <tr><th>Guichet</th><th class="n">Demandes</th><th class="n">Traitées</th><th class="n">Prise en charge moyenne</th></tr>
    @forelse ($s['par_guichet'] as $g)
        <tr><td>{{ $g['guichet'] }}</td><td class="n">{{ $n($g['total']) }}</td><td class="n">{{ $n($g['traitees']) }}</td><td class="n">{{ $m($g['temps_prise_en_charge_min']) }}</td></tr>
    @empty
        <tr><td colspan="4">Aucune donnée</td></tr>
    @endforelse
</table>

<h2>Par agent</h2>
<table>
    <tr><th>Agent</th><th class="n">Demandes traitées</th><th class="n">Traitement moyen</th></tr>
    @forelse ($s['par_agent'] as $g)
        <tr><td>{{ $g['agent'] }}</td><td class="n">{{ $n($g['traitees']) }}</td><td class="n">{{ $m($g['temps_traitement_min']) }}</td></tr>
    @empty
        <tr><td colspan="3">Aucune donnée</td></tr>
    @endforelse
</table>

<footer>DGTT Hub — Direction Générale des Transports Terrestres — document interne</footer>
</body>
</html>
