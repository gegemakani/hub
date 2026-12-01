<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>DGTT Hub — Statistiques</title>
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
    .kpis td { border: 1px solid #e5e7eb; width: 20%; vertical-align: top; padding: 6px; }
    .kpi-v { font-size: 15px; font-weight: bold; color: #111827; }
    .kpi-l { font-size: 8px; color: #6b7280; }
    .cols { width: 100%; }
    .cols td { vertical-align: top; border: none; padding: 0 6px 0 0; width: 50%; }
    footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7px; color: #9ca3af; text-align: center; }
</style>
</head>
<body>
@php
    $i = $stats['indicateurs'];
    $h = fn ($v) => $v === null ? '—' : number_format($v, 1, ',', ' ') . ' h';
    $n = fn ($v) => number_format((int) $v, 0, ',', ' ');
@endphp

<footer>DGTT Hub — Rapport statistique généré le {{ $genereLe->format('d/m/Y à H:i') }} par {{ $auteur }}</footer>

<h1>Statistiques d'activité — DGTT Hub</h1>
<div class="meta">
    Généré le {{ $genereLe->format('d/m/Y à H:i') }} par {{ $auteur }} —
    Filtres :
    @forelse ($filtres as $k => $v)
        {{ $k }} : <strong>{{ $v }}</strong>@if (! $loop->last) · @endif
    @empty
        aucun (tout l'historique)
    @endforelse
</div>

<h2>Indicateurs clés</h2>
<table class="kpis">
    <tr>
        <td><div class="kpi-v">{{ $n($i['total_dossiers']) }}</div><div class="kpi-l">Dossiers au total</div></td>
        <td><div class="kpi-v">{{ $n($i['valides']) }}</div><div class="kpi-l">Validés</div></td>
        <td><div class="kpi-v">{{ $n($i['en_attente']) }}</div><div class="kpi-l">En attente</div></td>
        <td><div class="kpi-v">{{ $n($i['rejetes']) }}</div><div class="kpi-l">Rejetés</div></td>
        <td><div class="kpi-v">{{ $n($i['doublons_detectes']) }}</div><div class="kpi-l">Doublons de permis détectés</div></td>
    </tr>
    <tr>
        <td><div class="kpi-v">{{ $n($i['provisoires_non_retires']) }}</div><div class="kpi-l">Titres provisoires non retirés</div></td>
        <td><div class="kpi-v">{{ $n($i['definitifs_non_retires']) }}</div><div class="kpi-l">Titres définitifs non retirés</div></td>
        <td><div class="kpi-v">{{ $h($i['delai_moyen_validation_h']) }}</div><div class="kpi-l">Délai moyen soumission → décision</div></td>
        <td><div class="kpi-v">{{ $h($i['delai_moyen_remise_h']) }}</div><div class="kpi-l">Délai moyen décision → remise définitive</div></td>
        <td><div class="kpi-v">{{ $h($i['delai_moyen_global_h']) }}</div><div class="kpi-l">Délai moyen total</div></td>
    </tr>
</table>

<table class="cols"><tr>
<td>
    <h2>Répartition par service</h2>
    <table>
        <tr><th>Service</th><th class="n">Total</th><th class="n">Validés</th><th class="n">En attente</th><th class="n">Rejetés</th><th class="n">Délai décision</th></tr>
        @forelse ($stats['par_service'] as $r)
            <tr><td>{{ $r['libelle'] }}</td><td class="n">{{ $n($r['total']) }}</td><td class="n">{{ $n($r['valides']) }}</td><td class="n">{{ $n($r['en_attente']) }}</td><td class="n">{{ $n($r['rejetes']) }}</td><td class="n">{{ $h($r['delai_validation_h']) }}</td></tr>
        @empty <tr><td colspan="6">Aucune donnée</td></tr> @endforelse
    </table>

    <h2>Répartition par catégorie de permis</h2>
    <table>
        <tr><th>Catégorie</th><th>Description</th><th class="n">Dossiers</th></tr>
        @forelse ($stats['par_categorie'] as $r)
            <tr><td>{{ $r['categorie'] }}</td><td>{{ $r['description'] }}</td><td class="n">{{ $n($r['total']) }}</td></tr>
        @empty <tr><td colspan="3">Aucune donnée</td></tr> @endforelse
    </table>
</td>
<td>
    <h2>Répartition par département</h2>
    <table>
        <tr><th>Département</th><th class="n">Dossiers</th></tr>
        @forelse (array_slice($stats['par_departement'], 0, 20) as $r)
            <tr><td>{{ $r['departement'] }}</td><td class="n">{{ $n($r['total']) }}</td></tr>
        @empty <tr><td colspan="2">Aucune donnée</td></tr> @endforelse
    </table>

    <h2>Évolution annuelle</h2>
    <table>
        <tr><th>Année</th><th class="n">Total</th><th class="n">Validés</th><th class="n">En attente</th><th class="n">Rejetés</th></tr>
        @forelse ($stats['evolution_annuelle'] as $r)
            <tr><td>{{ $r['periode'] }}</td><td class="n">{{ $n($r['total']) }}</td><td class="n">{{ $n($r['valides']) }}</td><td class="n">{{ $n($r['en_attente']) }}</td><td class="n">{{ $n($r['rejetes']) }}</td></tr>
        @empty <tr><td colspan="5">Aucune donnée</td></tr> @endforelse
    </table>
</td>
</tr></table>

<h2>Évolution mensuelle</h2>
<table>
    <tr><th>Mois</th><th class="n">Total</th><th class="n">Validés</th><th class="n">En attente</th><th class="n">Rejetés</th></tr>
    @forelse ($stats['evolution_mensuelle'] as $r)
        <tr><td>{{ $r['periode'] }}</td><td class="n">{{ $n($r['total']) }}</td><td class="n">{{ $n($r['valides']) }}</td><td class="n">{{ $n($r['en_attente']) }}</td><td class="n">{{ $n($r['rejetes']) }}</td></tr>
    @empty <tr><td colspan="5">Aucune donnée</td></tr> @endforelse
</table>

<h2>Performances par guichet</h2>
<table>
    <tr><th>Guichet</th><th>Libellé</th><th class="n">Total</th><th class="n">Validés</th><th class="n">En attente</th><th class="n">Rejetés</th><th class="n">Remis (déf.)</th><th class="n">Délai décision</th></tr>
    @forelse ($stats['par_guichet'] as $r)
        <tr><td>{{ $r['numero'] }}</td><td>{{ $r['libelle'] }}</td><td class="n">{{ $n($r['total']) }}</td><td class="n">{{ $n($r['valides']) }}</td><td class="n">{{ $n($r['en_attente']) }}</td><td class="n">{{ $n($r['rejetes']) }}</td><td class="n">{{ $n($r['remis_definitif']) }}</td><td class="n">{{ $h($r['delai_validation_h']) }}</td></tr>
    @empty <tr><td colspan="8">Aucune donnée</td></tr> @endforelse
</table>

<h2>Performances par agent</h2>
<table>
    <tr><th>Agent</th><th>Rôle</th><th>Guichet</th><th class="n">Créés</th><th class="n">Décisions</th><th class="n">Validations</th><th class="n">Rejets</th><th class="n">Délai décision</th><th class="n">Remises prov.</th><th class="n">Remises déf.</th></tr>
    @forelse ($stats['par_agent'] as $r)
        <tr><td>{{ $r['nom'] }}</td><td>{{ $r['role'] }}</td><td>{{ $r['guichet'] ?? '—' }}</td><td class="n">{{ $n($r['dossiers_crees']) }}</td><td class="n">{{ $n($r['decisions']) }}</td><td class="n">{{ $n($r['validations']) }}</td><td class="n">{{ $n($r['rejets']) }}</td><td class="n">{{ $h($r['delai_moyen_h']) }}</td><td class="n">{{ $n($r['remises_provisoires']) }}</td><td class="n">{{ $n($r['remises_definitives']) }}</td></tr>
    @empty <tr><td colspan="10">Aucune donnée</td></tr> @endforelse
</table>
</body>
</html>
