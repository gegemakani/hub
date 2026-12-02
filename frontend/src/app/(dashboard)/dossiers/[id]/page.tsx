'use client'

import { useEffect, useRef, useState } from 'react'
import { useParams, useRouter } from 'next/navigation'
import api, { dossiersApi } from '@/lib/api'
import { useAuth } from '@/hooks/useAuth'
import toast from 'react-hot-toast'
import {
  ArrowLeft, CheckCircle, XCircle, Printer, Package,
  User, Car, Clock, AlertCircle, RotateCcw, Upload, FileText, Pencil,
} from 'lucide-react'
import { cn, formatDate, formatDateTime, TYPE_SERVICE_LABELS, STATUT_LABELS, STATUT_COLORS, libelleGuichet } from '@/lib/utils'
import type { Dossier, DoublonPermis } from '@/types'
import DoublonsAlerte from '@/components/DoublonsAlerte'

export default function DossierDetailPage() {
  const { id } = useParams()
  const router = useRouter()
  const { peutValider, peutImprimerPdf, peutReouvrir, peutGererRemises } = useAuth()
  const [dossier, setDossier] = useState<Dossier | null>(null)
  const [loading, setLoading] = useState(true)
  const [valModal, setValModal] = useState(false)
  const [remModal, setRemModal] = useState(false)
  const [reoModal, setReoModal] = useState(false)

  // Validation state
  const [decision, setDecision] = useState<'valide' | 'rejete'>('valide')
  const [commentaire, setCommentaire] = useState('')

  // Remise state
  const [typeRemise, setTypeRemise] = useState<'provisoire' | 'definitif'>('provisoire')
  const [refDoc, setRefDoc] = useState('')
  const [nomRecepteur, setNomRecepteur] = useState('')
  const [telRecepteur, setTelRecepteur] = useState('')

  // Réouverture state
  const [raison, setRaison] = useState('')
  const [preuveFile, setPreuveFile] = useState<File | null>(null)
  const fileInputRef = useRef<HTMLInputElement>(null)

  const [submitting, setSubmitting] = useState(false)

  // Doublons de permis (V1.1) — détectés côté serveur
  const [doublons, setDoublons] = useState<DoublonPermis[]>([])
  const [confirmerDoublons, setConfirmerDoublons] = useState(false)

  async function fetchDossier() {
    try {
      const { data } = await api.get(`/api/dossiers/${id}`)
      setDossier(data.data ?? data)
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => { fetchDossier() }, [id])

  useEffect(() => {
    if (!dossier?.est_permis || !peutValider) { setDoublons([]); return }
    dossiersApi.doublons(dossier.id)
      .then(({ data }) => setDoublons(data.data))
      .catch(() => setDoublons([]))
  }, [dossier?.id, dossier?.est_permis, dossier?.statut, peutValider])

  async function handleValidation() {
    setSubmitting(true)
    try {
      await dossiersApi.valider(Number(id), {
        decision,
        commentaire,
        ...(decision === 'valide' && doublons.length > 0 ? { confirmer_doublons: confirmerDoublons } : {}),
      })
      toast.success(decision === 'valide' ? 'Dossier validé !' : 'Dossier rejeté.')
      setValModal(false)
      setCommentaire('')
      setConfirmerDoublons(false)
      fetchDossier()
    } catch (err: any) {
      const errors = err?.response?.data?.errors ?? {}
      if (errors.doublons?.[0]) {
        toast.error(errors.doublons[0])
      } else if (errors.dossier?.[0]) {
        toast.error(errors.dossier[0])
      } else if (errors.commentaire?.[0]) {
        toast.error(errors.commentaire[0])
      } else if (errors.decision?.[0]) {
        toast.error(errors.decision[0])
      } else {
        toast.error(err?.response?.data?.message || 'Erreur')
      }
    } finally {
      setSubmitting(false)
    }
  }

  async function handleRemise() {
    if (typeRemise === 'definitif' && (!nomRecepteur.trim() || !telRecepteur.trim())) {
      toast.error('Le nom et le téléphone du récepteur sont obligatoires pour une remise définitive.')
      return
    }
    setSubmitting(true)
    try {
      const payload: Record<string, string> = { type_remise: typeRemise, reference_document: refDoc }
      if (typeRemise === 'definitif') {
        payload.nom_recepteur = nomRecepteur.trim()
        payload.telephone_recepteur = telRecepteur.trim()
      }
      await api.post(`/api/dossiers/${id}/remise`, payload)
      toast.success('Remise enregistrée !')
      setRemModal(false)
      setNomRecepteur('')
      setTelRecepteur('')
      fetchDossier()
    } catch (err: unknown) {
      const errors = (err as { response?: { data?: { errors?: Record<string, string[]>; message?: string } } })?.response?.data?.errors ?? {}
      const msg = errors.dossier?.[0] ?? errors.nom_recepteur?.[0] ?? errors.telephone_recepteur?.[0]
        ?? (err as { response?: { data?: { message?: string } } })?.response?.data?.message ?? 'Erreur'
      toast.error(msg)
    } finally {
      setSubmitting(false)
    }
  }

  async function handleReouverture() {
    if (!preuveFile) { toast.error('Veuillez sélectionner une image de preuve.'); return }
    setSubmitting(true)
    try {
      const formData = new FormData()
      formData.append('raison', raison)
      formData.append('preuve_image', preuveFile)
      await dossiersApi.reouverture(Number(id), formData)
      toast.success('Dossier réouvert avec succès.')
      setReoModal(false)
      setRaison('')
      setPreuveFile(null)
      fetchDossier()
    } catch (err: any) {
      toast.error(err?.response?.data?.message || 'Erreur lors de la réouverture.')
    } finally {
      setSubmitting(false)
    }
  }

  function handleImprimer() {
    window.open(`/dossiers/${id}/imprimer`, '_blank')
  }

  if (loading) return (
    <div className="flex items-center justify-center h-64">
      <div className="w-6 h-6 border-2 border-[#055f2d] border-t-transparent rounded-full animate-spin" />
    </div>
  )

  if (!dossier) return (
    <div className="text-center py-16">
      <AlertCircle className="w-10 h-10 text-gray-300 mx-auto mb-3" />
      <p className="text-gray-500">Dossier introuvable</p>
    </div>
  )

  const canValidate = peutValider && dossier.statut === 'en_attente'
  const canModifier = peutValider && (dossier.statut === 'en_attente' || dossier.statut === 'valide')
  const canRemise = peutGererRemises && dossier.statut === 'valide' && !dossier.remise_definitive
  const doublonBloquant = decision === 'valide' && doublons.length > 0 && !confirmerDoublons
  const canReouvrir = peutReouvrir && dossier.statut === 'rejete'

  return (
    <div className="max-w-4xl">
      {/* Header */}
      <div className="flex items-start justify-between mb-6">
        <div className="flex items-center gap-3">
          <button onClick={() => router.back()} className="btn-secondary py-2 px-2">
            <ArrowLeft className="w-4 h-4" />
          </button>
          <div>
            <div className="flex items-center gap-3">
              <h1 className="text-xl font-bold text-gray-900 font-mono">{dossier.numero_dossier}</h1>
              <span className={cn('inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold', STATUT_COLORS[dossier.statut])}>
                {STATUT_LABELS[dossier.statut]}
              </span>
            </div>
            <p className="text-sm text-gray-500 mt-0.5">{TYPE_SERVICE_LABELS[dossier.type_service]}</p>
          </div>
        </div>

        <div className="flex gap-2">
          {canModifier && (
            <button onClick={() => router.push(`/dossiers/${id}/modifier`)} className="btn-secondary">
              <Pencil className="w-4 h-4" /> Modifier
            </button>
          )}
          {peutImprimerPdf && (
            <button onClick={handleImprimer} className="btn-secondary">
              <Printer className="w-4 h-4" /> Imprimer
            </button>
          )}
          {canReouvrir && (
            <button onClick={() => setReoModal(true)} className="btn-secondary text-amber-700 border-amber-300 hover:bg-amber-50">
              <RotateCcw className="w-4 h-4" /> Réouvrir
            </button>
          )}
          {canValidate && (
            <button onClick={() => setValModal(true)} className="btn-primary">
              <CheckCircle className="w-4 h-4" /> Traiter
            </button>
          )}
          {canRemise && (
            <button onClick={() => { setTypeRemise('provisoire'); setRefDoc(''); setNomRecepteur(''); setTelRecepteur(''); setRemModal(true) }} className="btn-success">
              <Package className="w-4 h-4" /> Remise
            </button>
          )}
        </div>
      </div>

      {doublons.length > 0 && (
        <div className="mb-5">
          <DoublonsAlerte doublons={doublons} />
        </div>
      )}

      <div className="grid grid-cols-3 gap-5">
        <div className="col-span-2 space-y-5">

          {/* Usager */}
          <div className="card">
            <h2 className="font-semibold text-gray-900 mb-4 flex items-center gap-2">
              <User className="w-4 h-4 text-[#055f2d]" /> Usager
            </h2>
            <dl className="grid grid-cols-2 gap-x-6 gap-y-3 text-sm">
              {[
                ['Nom complet', dossier.usager?.nom_complet ?? '—'],
                ['Nationalité', dossier.usager?.nationalite || '—'],
                ['Profession', dossier.usager?.profession || null],
                ['Adresse', dossier.usager?.adresse || '—'],
                ['Téléphone', dossier.usager?.telephone || '—'],
                ['CNI', dossier.usager?.numero_cni || null],
              ].filter(([, v]) => v !== null).map(([label, value]) => (
                <div key={label}>
                  <dt className="text-gray-500 text-xs">{label}</dt>
                  <dd className="font-medium text-gray-900 mt-0.5">{value}</dd>
                </div>
              ))}
            </dl>
          </div>

          {/* Carte Grise */}
          {dossier.carteGrise && (
            <div className="card">
              <h2 className="font-semibold text-gray-900 mb-4 flex items-center gap-2">
                <Car className="w-4 h-4 text-[#055f2d]" /> Véhicule
              </h2>
              <dl className="grid grid-cols-2 gap-x-6 gap-y-3 text-sm">
                {[
                  ['Genre', dossier.carteGrise.genre],
                  ['Marque', dossier.carteGrise.marque_vehicule],
                  ['Type', dossier.carteGrise.type_vehicule],
                  ['N° châssis', dossier.carteGrise.numero_chassis],
                  ["Source d'énergie", dossier.carteGrise.source_energie],
                  ['Puissance administrative', dossier.carteGrise.puissance_admin],
                  ['Places assises', dossier.carteGrise.places_assises?.toString()],
                  ['Année 1ère mise en circulation', dossier.carteGrise.annee_mise_circulation?.toString()],
                  ['Ancienne immatriculation', dossier.carteGrise.ancienne_immatriculation],
                  ['Motif duplicata', dossier.carteGrise.motif_duplicata],
                ].filter(([, v]) => v).map(([label, value]) => (
                  <div key={label as string}>
                    <dt className="text-gray-500 text-xs">{label as string}</dt>
                    <dd className="font-medium text-gray-900 mt-0.5">{value as string}</dd>
                  </div>
                ))}
              </dl>
            </div>
          )}

          {/* Permis */}
          {dossier.permis && (
            <div className="card">
              <h2 className="font-semibold text-gray-900 mb-4 flex items-center gap-2">
                <FileText className="w-4 h-4 text-[#055f2d]" /> Permis de conduire
              </h2>
              {(dossier.permis.ancien_numero_permis || dossier.permis.codification) && (
                <div className="mb-4 p-3 bg-gray-50 rounded-lg text-sm space-y-1">
                  {dossier.permis.ancien_numero_permis && <p><span className="text-gray-500">Ancien N°:</span> <span className="font-medium">{dossier.permis.ancien_numero_permis}</span></p>}
                  {dossier.permis.motif_duplicata && <p><span className="text-gray-500">Motif:</span> <span className="font-medium">{dossier.permis.motif_duplicata}</span></p>}
                  {dossier.permis.codification && <p><span className="text-gray-500">Codification:</span> <span className="font-medium">{dossier.permis.codification}</span></p>}
                </div>
              )}
              <div className="overflow-x-auto">
                <table className="w-full text-sm">
                  <thead className="bg-gray-50">
                    <tr>
                      {['Catégorie', 'N° Permis', "Date d'obtention", 'Département'].map(h => (
                        <th key={h} className="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">{h}</th>
                      ))}
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-gray-50">
                    {dossier.permis.categories.map(cat => (
                      <tr key={cat.id}>
                        <td className="px-3 py-2">
                          <span className="inline-flex w-8 h-8 items-center justify-center bg-[#055f2d] text-white rounded-full text-xs font-bold">
                            {cat.categorie}
                          </span>
                        </td>
                        <td className="px-3 py-2 font-mono text-xs">{cat.numero_permis}</td>
                        <td className="px-3 py-2 text-xs">{formatDate(cat.date_obtention)}</td>
                        <td className="px-3 py-2 text-xs">{cat.departement}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>
          )}
        </div>

        {/* Sidebar */}
        <div className="space-y-4">
          {/* Traitement */}
          <div className="card">
            <h3 className="font-semibold text-gray-900 mb-3 text-sm flex items-center gap-2">
              <Clock className="w-4 h-4 text-[#055f2d]" /> Traitement
            </h3>
            <div className="space-y-2 text-xs">
              <div className="flex justify-between">
                <span className="text-gray-500">Guichet</span>
                <span className="font-medium">{libelleGuichet(dossier.guichet?.numero)}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-gray-500">Agent</span>
                <span className="font-medium">{dossier.agent?.prenom} {dossier.agent?.nom}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-gray-500">Soumis le</span>
                <span className="font-medium">{formatDateTime(dossier.date_soumission)}</span>
              </div>
            </div>
          </div>

          {/* Validation */}
          {dossier.validation && (
            <div className={cn('card border-l-4', dossier.validation.decision === 'valide' ? 'border-l-green-500' : 'border-l-red-500')}>
              <h3 className="font-semibold text-gray-900 mb-3 text-sm flex items-center gap-2">
                {dossier.validation.decision === 'valide' ? <CheckCircle className="w-4 h-4 text-green-500" /> : <XCircle className="w-4 h-4 text-red-500" />}
                Validation
              </h3>
              <div className="space-y-2 text-xs">
                <div>
                  <span className="text-gray-500">Par</span>
                  <p className="font-medium">{dossier.validation.superviseur?.prenom} {dossier.validation.superviseur?.nom}</p>
                </div>
                <div>
                  <span className="text-gray-500">Le</span>
                  <p className="font-medium">{formatDateTime(dossier.validation.date_validation)}</p>
                </div>
                {dossier.validation.commentaire && (
                  <div>
                    <span className="text-gray-500">Commentaire</span>
                    <p className="mt-0.5 text-gray-700 italic">"{dossier.validation.commentaire}"</p>
                  </div>
                )}
              </div>
            </div>
          )}

          {/* Dernière réouverture */}
          {dossier.derniereReouverture && (
            <div className="card border-l-4 border-l-amber-400">
              <h3 className="font-semibold text-gray-900 mb-3 text-sm flex items-center gap-2">
                <RotateCcw className="w-4 h-4 text-amber-500" /> Réouverture
              </h3>
              <div className="space-y-2 text-xs">
                <div>
                  <span className="text-gray-500">Par</span>
                  <p className="font-medium">{dossier.derniereReouverture.superviseur?.prenom} {dossier.derniereReouverture.superviseur?.nom}</p>
                </div>
                <div>
                  <span className="text-gray-500">Le</span>
                  <p className="font-medium">{formatDateTime(dossier.derniereReouverture.date_reouverture)}</p>
                </div>
                <div>
                  <span className="text-gray-500">Raison</span>
                  <p className="mt-0.5 text-gray-700 italic">"{dossier.derniereReouverture.raison}"</p>
                </div>
                {dossier.derniereReouverture.preuve_image_url && (
                  <a
                    href={dossier.derniereReouverture.preuve_image_url}
                    target="_blank"
                    /* V1.2 : pas de « noreferrer » — le Referer identifie la SPA auprès de Sanctum */
                    rel="noopener"
                    className="inline-flex items-center gap-1 text-[#055f2d] hover:underline"
                  >
                    <Upload className="w-3 h-3" /> Voir la preuve
                  </a>
                )}
              </div>
            </div>
          )}

          {/* Remise provisoire */}
          {dossier.remise_provisoire && (
            <div className="card border-l-4 border-l-amber-400">
              <h3 className="font-semibold text-gray-900 mb-3 text-sm flex items-center gap-2">
                <Package className="w-4 h-4 text-amber-500" /> Remise provisoire
              </h3>
              <div className="space-y-2 text-xs">
                <div>
                  <span className="text-gray-500">Date</span>
                  <p className="font-medium">{formatDateTime(dossier.remise_provisoire.date_remise)}</p>
                </div>
                {dossier.remise_provisoire.reference_document && (
                  <div>
                    <span className="text-gray-500">Référence</span>
                    <p className="font-medium">{dossier.remise_provisoire.reference_document}</p>
                  </div>
                )}
              </div>
            </div>
          )}

          {/* Remise définitive */}
          {dossier.remise_definitive && (
            <div className="card border-l-4 border-l-green-500">
              <h3 className="font-semibold text-gray-900 mb-3 text-sm flex items-center gap-2">
                <Package className="w-4 h-4 text-green-600" /> Remise définitive
              </h3>
              <div className="space-y-2 text-xs">
                <div>
                  <span className="text-gray-500">Date</span>
                  <p className="font-medium">{formatDateTime(dossier.remise_definitive.date_remise)}</p>
                </div>
                {dossier.remise_definitive.reference_document && (
                  <div>
                    <span className="text-gray-500">Référence</span>
                    <p className="font-medium">{dossier.remise_definitive.reference_document}</p>
                  </div>
                )}
                {dossier.remise_definitive.nom_recepteur && (
                  <div>
                    <span className="text-gray-500">Reçu par</span>
                    <p className="font-medium">{dossier.remise_definitive.nom_recepteur}</p>
                  </div>
                )}
                {dossier.remise_definitive.telephone_recepteur && (
                  <div>
                    <span className="text-gray-500">Tél. récepteur</span>
                    <p className="font-medium">{dossier.remise_definitive.telephone_recepteur}</p>
                  </div>
                )}
              </div>
            </div>
          )}

          {/* Motif rejet */}
          {dossier.statut === 'rejete' && dossier.motif_rejet && (
            <div className="card bg-red-50 border border-red-200">
              <h3 className="font-semibold text-red-800 mb-2 text-sm flex items-center gap-2">
                <AlertCircle className="w-4 h-4" /> Motif de rejet
              </h3>
              <p className="text-xs text-red-700">{dossier.motif_rejet}</p>
            </div>
          )}
        </div>
      </div>

      {/* Modal Validation */}
      {valModal && (
        <div className="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
          <div className="bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <h3 className="text-lg font-semibold text-gray-900 mb-5">Traitement du dossier</h3>
            <div className="flex gap-3 mb-4">
              {(['valide', 'rejete'] as const).map(d => (
                <label key={d} className={cn('flex-1 flex items-center justify-center gap-2 p-3 rounded-lg border-2 cursor-pointer text-sm font-medium transition-all',
                  decision === d
                    ? d === 'valide' ? 'border-green-500 bg-green-50 text-green-800' : 'border-red-500 bg-red-50 text-red-800'
                    : 'border-gray-200 text-gray-600 hover:border-gray-300'
                )}>
                  <input type="radio" name="decision" value={d} checked={decision === d} onChange={() => setDecision(d)} className="sr-only" />
                  {d === 'valide' ? <CheckCircle className="w-4 h-4" /> : <XCircle className="w-4 h-4" />}
                  {d === 'valide' ? 'Valider' : 'Rejeter'}
                </label>
              ))}
            </div>
            <div className="mb-5">
              <label className="label">Commentaire {decision === 'rejete' && <span className="text-red-500">*</span>}</label>
              <textarea
                value={commentaire}
                onChange={e => setCommentaire(e.target.value)}
                rows={3}
                className="input resize-none"
                placeholder={decision === 'rejete' ? 'Motif du rejet (min. 10 caractères)...' : 'Commentaire optionnel...'}
              />
              {decision === 'rejete' && (
                <p className={`text-xs mt-1 ${commentaire.trim().length >= 10 ? 'text-gray-400' : 'text-red-500'}`}>
                  {commentaire.trim().length}/10 caractères minimum
                </p>
              )}
            </div>
            {decision === 'valide' && doublons.length > 0 && (
              <div className="mb-5 space-y-3">
                <DoublonsAlerte doublons={doublons} compact />
                <label className="flex items-start gap-2 text-sm text-gray-800 cursor-pointer">
                  <input
                    type="checkbox"
                    checked={confirmerDoublons}
                    onChange={e => setConfirmerDoublons(e.target.checked)}
                    className="mt-0.5 accent-[#055f2d]"
                  />
                  <span>J&apos;ai vérifié les dossiers existants et je confirme la validation malgré le doublon. Cette décision sera tracée.</span>
                </label>
              </div>
            )}
            <div className="flex gap-3 justify-end">
              <button onClick={() => { setValModal(false); setConfirmerDoublons(false) }} className="btn-secondary">Annuler</button>
              <button
                onClick={handleValidation}
                disabled={submitting || doublonBloquant || (decision === 'rejete' && commentaire.trim().length < 10)}
                className={decision === 'valide' ? 'btn-success' : 'btn-danger'}
              >
                {submitting ? 'Traitement...' : decision === 'valide' ? 'Valider le dossier' : 'Rejeter le dossier'}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Modal Remise */}
      {remModal && (
        <div className="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
          <div className="bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <h3 className="text-lg font-semibold text-gray-900 mb-5">Enregistrer la remise</h3>
            <div className="space-y-4">
              <div>
                <label className="label">Type de remise <span className="text-red-500">*</span></label>
                <div className="flex gap-3">
                  {(['provisoire', 'definitif'] as const).map(t => (
                    <label key={t} className={cn('flex-1 flex items-center justify-center p-3 rounded-lg border-2 cursor-pointer text-sm font-medium capitalize',
                      typeRemise === t ? 'border-[#055f2d] bg-blue-50 text-[#055f2d]' : 'border-gray-200 text-gray-600'
                    )}>
                      <input type="radio" value={t} checked={typeRemise === t} onChange={() => setTypeRemise(t)} className="sr-only" />
                      {t}
                    </label>
                  ))}
                </div>
              </div>
              <div>
                <label className="label">Référence document</label>
                <input value={refDoc} onChange={e => setRefDoc(e.target.value)} className="input" placeholder="REF-2024-..." />
              </div>
              {typeRemise === 'definitif' && (
                <>
                  <div className="border-t border-gray-100 pt-3">
                    <p className="text-xs font-medium text-gray-500 uppercase tracking-wide mb-3">Informations du récepteur</p>
                    <div className="space-y-3">
                      <div>
                        <label className="label">Nom du récepteur <span className="text-red-500">*</span></label>
                        <input
                          value={nomRecepteur}
                          onChange={e => setNomRecepteur(e.target.value)}
                          className="input"
                          placeholder="Nom complet de la personne qui reçoit le document"
                          required
                        />
                      </div>
                      <div>
                        <label className="label">Téléphone du récepteur <span className="text-red-500">*</span></label>
                        <input
                          value={telRecepteur}
                          onChange={e => setTelRecepteur(e.target.value)}
                          className="input"
                          placeholder="06 XXX XXX"
                          required
                        />
                      </div>
                    </div>
                  </div>
                </>
              )}
            </div>
            <div className="flex gap-3 justify-end mt-5">
              <button onClick={() => setRemModal(false)} className="btn-secondary">Annuler</button>
              <button
                onClick={handleRemise}
                disabled={submitting || (typeRemise === 'definitif' && (!nomRecepteur.trim() || !telRecepteur.trim()))}
                className="btn-primary"
              >
                {submitting ? 'Enregistrement...' : 'Confirmer la remise'}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Modal Réouverture */}
      {reoModal && (
        <div className="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
          <div className="bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <h3 className="text-lg font-semibold text-gray-900 mb-1 flex items-center gap-2">
              <RotateCcw className="w-5 h-5 text-amber-500" /> Réouverture du dossier
            </h3>
            <p className="text-sm text-gray-500 mb-5">
              Ce dossier sera remis en attente. Fournissez une raison et une preuve justificative.
            </p>
            <div className="space-y-4">
              <div>
                <label className="label">Raison de la réouverture <span className="text-red-500">*</span></label>
                <textarea
                  value={raison}
                  onChange={e => setRaison(e.target.value)}
                  rows={3}
                  className="input resize-none"
                  placeholder="Expliquez pourquoi ce dossier doit être réouvert..."
                  minLength={10}
                />
                <p className="text-xs text-gray-400 mt-1">{raison.length}/2000 — minimum 10 caractères</p>
              </div>
              <div>
                <label className="label">Preuve justificative (image) <span className="text-red-500">*</span></label>
                <div
                  onClick={() => fileInputRef.current?.click()}
                  className={cn(
                    'border-2 border-dashed rounded-lg p-4 text-center cursor-pointer transition-colors',
                    preuveFile ? 'border-green-400 bg-green-50' : 'border-gray-300 hover:border-[#055f2d]'
                  )}
                >
                  <Upload className="w-6 h-6 mx-auto mb-1 text-gray-400" />
                  {preuveFile ? (
                    <p className="text-sm font-medium text-green-700">{preuveFile.name}</p>
                  ) : (
                    <p className="text-sm text-gray-500">Cliquer pour choisir une image (JPEG, PNG, WebP — max 5 Mo)</p>
                  )}
                </div>
                <input
                  ref={fileInputRef}
                  type="file"
                  accept="image/jpeg,image/png,image/jpg,image/webp"
                  className="hidden"
                  onChange={e => setPreuveFile(e.target.files?.[0] ?? null)}
                />
              </div>
            </div>
            <div className="flex gap-3 justify-end mt-5">
              <button onClick={() => { setReoModal(false); setRaison(''); setPreuveFile(null) }} className="btn-secondary">
                Annuler
              </button>
              <button
                onClick={handleReouverture}
                disabled={submitting || raison.trim().length < 10 || !preuveFile}
                className="btn-primary bg-amber-600 hover:bg-amber-700"
              >
                {submitting ? 'Réouverture...' : 'Confirmer la réouverture'}
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  )
}
