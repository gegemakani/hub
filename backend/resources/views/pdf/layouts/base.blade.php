<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>@yield('titre') — DGTT Hub</title>
    <style>
        /* ── Reset ─────────────────────────────────────────────────── */
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: "DejaVu Sans", Arial, sans-serif;
            font-size: 12px;
            color: #1a1a1a;
            line-height: 1.5;
        }

        /* ── En-tête institutionnel ─────────────────────────────────── */
        .header {
            background-color: @yield('header-color', '#1e3a5f');
            color: #ffffff;
            padding: 16px 24px;
        }
        .header-inner {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .header-left { flex: 1; }
        .header-logo {
            font-size: 7px;
            text-transform: uppercase;
            letter-spacing: 1px;
            opacity: 0.7;
            margin-bottom: 2px;
        }
        .header-title {
            font-size: 14px;
            font-weight: bold;
            letter-spacing: 0.5px;
        }
        .header-subtitle {
            font-size: 9px;
            opacity: 0.85;
            margin-top: 2px;
        }
        .header-badge {
            background-color: rgba(255,255,255,0.15);
            border: 1px solid rgba(255,255,255,0.3);
            border-radius: 4px;
            padding: 6px 12px;
            text-align: center;
            font-size: 9px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .header-badge .numero {
            font-size: 13px;
            letter-spacing: 1px;
            display: block;
            margin-top: 2px;
        }

        /* ── Corps ──────────────────────────────────────────────────── */
        .body { padding: 20px 24px; }

        /* ── Sections ───────────────────────────────────────────────── */
        .section { margin-bottom: 16px; }
        .section-title {
            font-size: 9px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            padding: 5px 10px;
            margin-bottom: 8px;
            border-left-width: 3px;
            border-left-style: solid;
            border-left-color: @yield('accent-color', '#1e3a5f');
            background-color: @yield('section-bg', '#eef2f8');
            color: @yield('header-color', '#1e3a5f');
        }

        /* ── Table informations ─────────────────────────────────────── */
        .info-table { width: 100%; border-collapse: collapse; }
        .info-table td {
            padding: 6px 10px;
            border: 1px solid #dde3ee;
            font-size: 13px;
            vertical-align: top;
        }
        .info-table td.label {
            font-weight: bold;
            background-color: #f8f9fc;
            width: 38%;
            color: #374151;
        }

        /* ── Grille 2 colonnes ──────────────────────────────────────── */
        .grid-2 { width: 100%; border-collapse: collapse; }
        .grid-2 td { width: 50%; vertical-align: top; padding: 0 8px 0 0; }
        .grid-2 td:last-child { padding: 0; }

        /* ── Badges statut ──────────────────────────────────────────── */
        .badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 9px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .badge-valide   { background-color: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .badge-rejete   { background-color: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .badge-attente  { background-color: #fef3c7; color: #92400e; border: 1px solid #fde68a; }

        /* ── Zone signatures ────────────────────────────────────────── */
        .signatures { margin-top: 36px; width: 100%; border-collapse: collapse; }
        .signatures td {
            width: 50%;
            text-align: center;
            padding: 0 24px;
            vertical-align: bottom;
        }
        .sig-line {
            border-top: 1px solid #6b7280;
            margin-top: 48px;
            padding-top: 6px;
            font-size: 10px;
            font-weight: bold;
            color: #374151;
        }
        .sig-sub { font-size: 9px; color: #6b7280; margin-top: 2px; }

        /* ── Pied de page ───────────────────────────────────────────── */
        .footer {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            border-top: 1px solid #dde3ee;
            padding: 8px 24px;
            font-size: 8.5px;
            color: #6b7280;
            text-align: center;
            background: #fff;
        }
        .footer-inner {
            display: flex;
            justify-content: space-between;
        }

        /* ── Watermark rejeté ───────────────────────────────────────── */
        .watermark {
            position: fixed;
            top: 38%;
            left: 10%;
            width: 80%;
            text-align: center;
            font-size: 72px;
            font-weight: bold;
            color: rgba(220, 38, 38, 0.08);
            text-transform: uppercase;
            letter-spacing: 12px;
            transform: rotate(-30deg);
            z-index: -1;
        }

        /* ── Table catégories permis ────────────────────────────────── */
        .cat-table { width: 100%; border-collapse: collapse; }
        .cat-table th {
            background-color: @yield('header-color', '#1e3a5f');
            color: #fff;
            padding: 6px 8px;
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            text-align: left;
        }
        .cat-table td {
            padding: 5px 8px;
            border: 1px solid #dde3ee;
            font-size: 10px;
        }
        .cat-table tr:nth-child(even) td { background-color: #f8fafc; }
        .cat-badge {
            display: inline-block;
            width: 26px;
            height: 26px;
            line-height: 26px;
            text-align: center;
            background-color: @yield('header-color', '#1e3a5f');
            color: #fff;
            border-radius: 50%;
            font-weight: bold;
            font-size: 10px;
        }
    </style>
</head>
<body>

    @if($dossier->statut === 'rejete')
        <div class="watermark">Rejeté</div>
    @endif

    <!-- En-tête -->
    <div class="header">
        <div class="header-inner">
            <div class="header-left">
                <div class="header-logo">République du Congo — Ministère des Transports</div>
                <div class="header-title">Direction Générale des Transports Terrestres</div>
                <div class="header-subtitle">@yield('document-type') — Hub de Gestion des Usagers</div>
            </div>
            <div class="header-badge">
                N° Dossier
                <span class="numero">{{ $dossier->numero_dossier }}</span>
            </div>
        </div>
    </div>

    <!-- Corps -->
    <div class="body">
        @yield('content')
    </div>

    <!-- Pied de page -->
    <div class="footer">
        <div class="footer-inner">
            <span>DGTT Hub — Document généré le {{ now()->format('d/m/Y à H:i') }}</span>
            <span>{{ $dossier->numero_dossier }} — {{ $dossier->type_service_label }}</span>
            <span>Document officiel — à conserver</span>
        </div>
    </div>

</body>
</html>
