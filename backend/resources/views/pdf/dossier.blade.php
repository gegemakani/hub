@extends('pdf.layouts.base')

@section('titre', 'Fiche Dossier')
@section('document-type', 'Fiche Dossier')
@section('header-color', '#1e3a5f')
@section('accent-color', '#1e3a5f')
@section('section-bg', '#eef2f8')

@section('content')

    {{-- ── Bandeau statut ──────────────────────────────────────────────── --}}
    <div style="text-align:center; margin-bottom:16px;">
        @if($dossier->statut === 'valide')
            <span class="badge badge-valide" style="font-size:11px; padding:4px 16px;">
                ✓ DOSSIER VALIDÉ
            </span>
        @elseif($dossier->statut === 'rejete')
            <span class="badge badge-rejete" style="font-size:11px; padding:4px 16px;">
                ✗ DOSSIER REJETÉ
            </span>
        @else
            <span class="badge badge-attente" style="font-size:11px; padding:4px 16px;">
                ⏳ EN ATTENTE DE VALIDATION
            </span>
        @endif
    </div>

    {{-- ── Informations Usager ─────────────────────────────────────────── --}}
    <div class="section">
        <div class="section-title">Informations de l'Usager</div>
        <table class="info-table">
            <tr>
                <td class="label">Nom & Prénom</td>
                <td><strong>{{ $dossier->usager->prenom }} {{ $dossier->usager->nom }}</strong></td>
                <td class="label">Sexe</td>
                <td>{{ $dossier->usager->sexe_libelle }}</td>
            </tr>
            <tr>
                <td class="label">Date de naissance</td>
                <td>{{ $dossier->usager->date_naissance->format('d/m/Y') }}</td>
                <td class="label">Lieu de naissance</td>
                <td>{{ $dossier->usager->lieu_naissance }}</td>
            </tr>
            <tr>
                <td class="label">Nationalité</td>
                <td>{{ $dossier->usager->nationalite }}</td>
                <td class="label">N° CNI</td>
                <td>{{ $dossier->usager->numero_cni ?? '—' }}</td>
            </tr>
            <tr>
                <td class="label">Adresse</td>
                <td colspan="3">{{ $dossier->usager->adresse }}</td>
            </tr>
            <tr>
                <td class="label">Téléphone</td>
                <td colspan="3">{{ $dossier->usager->telephone ?? '—' }}</td>
            </tr>
        </table>
    </div>

    {{-- ── Informations du Dossier ─────────────────────────────────────── --}}
    <div class="section">
        <div class="section-title">Informations du Dossier</div>
        <table class="info-table">
            <tr>
                <td class="label">Type de service</td>
                <td>{{ $dossier->type_service_label }}</td>
                <td class="label">Guichet</td>
                <td>{{ $dossier->guichet ? \App\Models\Guichet::libellePublic($dossier->guichet->numero) : '' }}</td>
            </tr>
            <tr>
                <td class="label">Agent saisisseur</td>
                <td>{{ $dossier->agent->nom_complet }}</td>
                <td class="label">Date de soumission</td>
                <td>{{ $dossier->date_soumission->format('d/m/Y H:i') }}</td>
            </tr>
        </table>
    </div>

    {{-- ── Décision Superviseur ────────────────────────────────────────── --}}
    @if($dossier->validation)
    <div class="section">
        <div class="section-title">Décision du Superviseur</div>
        <table class="info-table">
            <tr>
                <td class="label">Superviseur</td>
                <td>{{ $dossier->validation->superviseur->nom_complet }}</td>
                <td class="label">Date de décision</td>
                <td>{{ $dossier->validation->date_validation->format('d/m/Y H:i') }}</td>
            </tr>
            <tr>
                <td class="label">Décision</td>
                <td>
                    @if($dossier->validation->decision === 'valide')
                        <span class="badge badge-valide">Validé</span>
                    @else
                        <span class="badge badge-rejete">Rejeté</span>
                    @endif
                </td>
                <td class="label">Commentaire</td>
                <td>{{ $dossier->validation->commentaire ?? '—' }}</td>
            </tr>
        </table>
    </div>
    @endif

    {{-- ── Remise ──────────────────────────────────────────────────────── --}}
    @if($dossier->remise)
    <div class="section">
        <div class="section-title">Remise du Document</div>
        <table class="info-table">
            <tr>
                <td class="label">Type de remise</td>
                <td>{{ $dossier->remise->type_remise_label }}</td>
                <td class="label">Date de remise</td>
                <td>{{ $dossier->remise->date_remise->format('d/m/Y H:i') }}</td>
            </tr>
            <tr>
                <td class="label">Agent remettant</td>
                <td>{{ $dossier->remise->agent->nom_complet }}</td>
                <td class="label">Référence document</td>
                <td>{{ $dossier->remise->reference_document ?? '—' }}</td>
            </tr>
            @if($dossier->remise->observations)
            <tr>
                <td class="label">Observations</td>
                <td colspan="3">{{ $dossier->remise->observations }}</td>
            </tr>
            @endif
        </table>
    </div>
    @endif

    {{-- ── Signatures ──────────────────────────────────────────────────── --}}
    <table class="signatures">
        <tr>
            <td>
                <div class="sig-line">L'Agent Saisisseur</div>
                <div class="sig-sub">{{ $dossier->agent->nom_complet }}</div>
            </td>
            <td>
                <div class="sig-line">Le Superviseur</div>
                <div class="sig-sub">
                    {{ $dossier->validation?->superviseur->nom_complet ?? 'En attente de validation' }}
                </div>
            </td>
        </tr>
    </table>

@endsection
