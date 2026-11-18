'use client'

import { useState, useEffect } from 'react'
import { useRouter } from 'next/navigation'
import toast from 'react-hot-toast'
import api from '@/lib/api'
import { useAuth } from '@/hooks/useAuth'
import { ArrowLeft, Car, FileText, User, IdCard } from 'lucide-react'

// ── Types ──────────────────────────────────────────────────────────────────────
const ALL_CATEGORIES = ['A', 'A1', 'B', 'C', 'D', 'E', 'F', 'G'] as const
type Categorie = typeof ALL_CATEGORIES[number]

interface CatDetail { numero_permis: string; date_obtention: string; departement: string }

const emptyCat = (): CatDetail => ({ numero_permis: '', date_obtention: '', departement: '' })

const initCatData = (): Record<Categorie, CatDetail> =>
  Object.fromEntries(ALL_CATEGORIES.map(c => [c, emptyCat()])) as Record<Categorie, CatDetail>

interface Guichet { id: number; libelle: string; numero: string }

// ── Composant ──────────────────────────────────────────────────────────────────
export default function NouveauDossierPage() {
  const { user } = useAuth()
  const router = useRouter()
  const [submitting, setSubmitting] = useState(false)
  const [guichets, setGuichets] = useState<Guichet[]>([])
  const [selectedGuichetId, setSelectedGuichetId] = useState<string>('')

  // Superviseur et administrateur choisissent le guichet de traitement (V1.1)
  const isSuperviseur = user?.role === 'superviseur' || user?.role === 'administrateur'

  const [typeService, setTypeService] = useState('permis_nouveau')

  const [usager, setUsager] = useState({
    nom: '', prenom: '', date_naissance: '', lieu_naissance: '',
    nationalite: 'Congolaise', adresse: '', telephone: '', numero_cni: '', profession: '',
  })

  const [selectedCats, setSelectedCats] = useState<Set<Categorie>>(new Set<Categorie>(['B']))
  const [catData, setCatData] = useState<Record<Categorie, CatDetail>>(initCatData())
  const [codification, setCodification] = useState('')
  const [ancienNumeroPermis, setAncienNumeroPermis] = useState('')
  const [motifDuplicataP, setMotifDuplicataP] = useState('')

  const [cg, setCg] = useState({
    genre: '', marque_vehicule: '', type_vehicule: '', numero_chassis: '',
    source_energie: '', puissance_admin: '', places_assises: '',
    annee_mise_circulation: '', ancienne_immatriculation: '', motif_duplicata: '',
  })

  const isPermis    = typeService === 'permis_nouveau'       || typeService === 'permis_duplicata'
  const isCg        = typeService === 'carte_grise_nouvelle' || typeService === 'carte_grise_duplicata'
  const isDuplicata = typeService === 'permis_duplicata'     || typeService === 'carte_grise_duplicata'

  useEffect(() => {
    if (user && !['guichetier', 'superviseur', 'administrateur'].includes(user.role)) { router.push('/dashboard'); return }
  }, [user, router])

  useEffect(() => {
    if (isSuperviseur) {
      api.get<{ data: Guichet[] }>('/api/guichets').then(({ data }) => {
        setGuichets(data.data)
        if (data.data.length > 0) setSelectedGuichetId(String(data.data[0].id))
      }).catch(() => {
        toast.error('Impossible de charger les guichets. Veuillez réessayer.')
      })
    }
  }, [isSuperviseur])

  function toggleCat(cat: Categorie) {
    setSelectedCats(prev => {
      const next = new Set(prev)
      next.has(cat) ? next.delete(cat) : next.add(cat)
      return next
    })
  }

  function setCatField(cat: Categorie, field: keyof CatDetail, value: string) {
    setCatData(prev => ({ ...prev, [cat]: { ...prev[cat], [field]: value } }))
  }

  function setUsagerField(field: string, value: string) {
    setUsager(prev => ({ ...prev, [field]: value }))
  }

  function setCgField(field: string, value: string) {
    setCg(prev => ({ ...prev, [field]: value }))
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault()
    if (!usager.nom.trim()) { toast.error('Le nom est obligatoire.'); return }
    if (!usager.adresse.trim()) { toast.error("L'adresse est obligatoire."); return }
    if (isSuperviseur && !selectedGuichetId) { toast.error('Veuillez sélectionner un guichet.'); return }
    if (isPermis && selectedCats.size === 0) { toast.error('Sélectionnez au moins une catégorie de permis.'); return }
    if (isCg && isDuplicata && !cg.ancienne_immatriculation.trim()) { toast.error("Le numéro d'immatriculation est obligatoire."); return }
    if (isCg && isDuplicata && !cg.motif_duplicata.trim()) { toast.error('Le motif du duplicata est obligatoire.'); return }
    if (isPermis && isDuplicata && !ancienNumeroPermis.trim()) { toast.error("L'ancien numéro de permis est obligatoire."); return }

    setSubmitting(true)
    try {
      const usagerRes = await api.post('/api/usagers', {
        nom:             usager.nom,
        prenom:          usager.prenom,
        date_naissance:  usager.date_naissance || null,
        lieu_naissance:  usager.lieu_naissance || null,
        nationalite:     usager.nationalite || null,
        adresse:         usager.adresse || null,
        telephone:       usager.telephone || null,
        numero_cni:      usager.numero_cni || null,
        profession:      usager.profession || null,
      })
      const usagerId = usagerRes.data.data.id

      const payload: Record<string, unknown> = { usager_id: usagerId, type_service: typeService }

      if (isSuperviseur && selectedGuichetId) {
        payload.guichet_id = Number(selectedGuichetId)
      }

      if (isPermis) {
        payload.permis = {
          codification: codification || null,
          ancien_numero_permis: ancienNumeroPermis || null,
          motif_duplicata: motifDuplicataP || null,
          categories: Array.from(selectedCats).map(cat => ({
            categorie: cat,
            numero_permis: catData[cat].numero_permis,
            date_obtention: catData[cat].date_obtention,
            departement: catData[cat].departement,
          })),
        }
      }

      if (isCg) {
        payload.carte_grise = {
          genre: cg.genre || null,
          marque_vehicule: cg.marque_vehicule || null,
          type_vehicule: cg.type_vehicule || null,
          numero_chassis: cg.numero_chassis || null,
          source_energie: cg.source_energie || null,
          puissance_admin: cg.puissance_admin || null,
          places_assises: cg.places_assises ? Number(cg.places_assises) : null,
          annee_mise_circulation: cg.annee_mise_circulation ? Number(cg.annee_mise_circulation) : null,
          ancienne_immatriculation: cg.ancienne_immatriculation || null,
          motif_duplicata: cg.motif_duplicata || null,
        }
      }

      const res = await api.post('/api/dossiers', payload)
      toast.success(`Dossier ${res.data.data?.numero_dossier ?? ''} créé avec succès`)
      router.push(`/dossiers/${res.data.data?.id}`)
    } catch (err: any) {
      const errors = err?.response?.data?.errors
      if (errors) {
        const first = Object.values(errors)[0]
        toast.error(Array.isArray(first) ? first[0] as string : String(first))
      } else {
        toast.error(err?.response?.data?.message || 'Erreur lors de la création du dossier.')
      }
    } finally {
      setSubmitting(false)
    }
  }

  // ── Rendu ──────────────────────────────────────────────────────────────────
  return (
    <div className="w-full max-w-5xl mx-auto px-2 sm:px-4">

      {/* En-tête */}
      <div className="flex items-center gap-3 mb-6">
        <button onClick={() => router.back()} className="btn-secondary py-2 px-2 shrink-0">
          <ArrowLeft className="w-4 h-4" />
        </button>
        <div>
          <h1 className="text-xl sm:text-2xl font-bold text-gray-900">Nouveau Dossier</h1>
          <p className="text-sm text-gray-500">Saisie d'un dossier usager</p>
        </div>
      </div>

      <form onSubmit={handleSubmit} className="space-y-6">

        {/* ── Guichet (superviseur seulement) ── */}
        {isSuperviseur && (
          <div className="card">
            <h2 className="font-semibold text-gray-900 mb-4 flex items-center gap-2 text-base">
              <FileText className="w-5 h-5 text-[#055f2d]" /> Guichet de traitement
            </h2>
            <select
              value={selectedGuichetId}
              onChange={e => setSelectedGuichetId(e.target.value)}
              className="select w-full sm:w-auto"
              required
            >
              <option value="">-- Sélectionner un guichet --</option>
              {guichets.map(g => (
                <option key={g.id} value={g.id}>{g.libelle || `Guichet ${g.numero}`}</option>
              ))}
            </select>
          </div>
        )}

        {/* ── Type de service ── */}
        <div className="card">
          <h2 className="font-semibold text-gray-900 mb-4 flex items-center gap-2 text-base">
            <FileText className="w-5 h-5 text-[#055f2d]" /> Type de service
          </h2>
          <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
            {([
              ['carte_grise_duplicata', 'Carte Grise Duplicata', '📋'],
              ['permis_nouveau',        'Permis Nouveau',        '🪪'],
              ['permis_duplicata',      'Permis Duplicata',      '📄'],
            ] as const).map(([val, label, icon]) => (
              <label
                key={val}
                className={`flex flex-col items-center gap-2 p-4 rounded-xl border-2 cursor-pointer transition-all text-center ${
                  typeService === val
                    ? 'border-[#055f2d] bg-green-50 shadow-sm'
                    : 'border-gray-200 hover:border-gray-300 hover:bg-gray-50'
                }`}
              >
                <input type="radio" name="type_service" value={val} checked={typeService === val} onChange={() => setTypeService(val)} className="sr-only" />
                <span className="text-3xl">{icon}</span>
                <span className={`text-xs font-semibold leading-tight ${typeService === val ? 'text-[#055f2d]' : 'text-gray-600'}`}>{label}</span>
              </label>
            ))}
          </div>
        </div>

        {/* ── Identité ── */}
        <div className="card">
          <h2 className="font-semibold text-gray-900 mb-5 flex items-center gap-2 text-base">
            <User className="w-5 h-5 text-[#055f2d]" />
            {isPermis ? 'Identité du Conducteur' : 'Identité du Propriétaire'}
          </h2>

          {isPermis ? (
            /* ── Formulaire Permis de Conduire ── */
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label className="label">Noms <span className="text-red-500">*</span></label>
                <input value={usager.nom} onChange={e => setUsagerField('nom', e.target.value)} className="input" placeholder="NOM" required />
              </div>
              <div>
                <label className="label">Prénoms</label>
                <input value={usager.prenom ?? ''} onChange={e => setUsagerField('prenom', e.target.value)} className="input" placeholder="Prénoms" />
              </div>
              <div>
                <label className="label">Né(e) le</label>
                <input type="date" value={usager.date_naissance} onChange={e => setUsagerField('date_naissance', e.target.value)} className="input" />
              </div>
              <div>
                <label className="label">À (lieu de naissance)</label>
                <input value={usager.lieu_naissance} onChange={e => setUsagerField('lieu_naissance', e.target.value)} className="input" placeholder="Brazzaville..." />
              </div>
              <div>
                <label className="label">Nationalité</label>
                <input value={usager.nationalite} onChange={e => setUsagerField('nationalite', e.target.value)} className="input" placeholder="Congolaise" />
              </div>
              <div>
                <label className="label">Téléphone</label>
                <input value={usager.telephone} onChange={e => setUsagerField('telephone', e.target.value)} className="input" placeholder="+242 06 XXX XXXX" />
              </div>
              <div className="sm:col-span-2">
                <label className="label">Adresse <span className="text-red-500">*</span></label>
                <input value={usager.adresse} onChange={e => setUsagerField('adresse', e.target.value)} className="input" placeholder="Adresse complète" required />
              </div>
            </div>
          ) : (
            /* ── Formulaire Carte Grise ── */
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
              <div>
                <label className="label">Nom <span className="text-red-500">*</span></label>
                <input value={usager.nom} onChange={e => setUsagerField('nom', e.target.value)} className="input" placeholder="NOM" required />
              </div>
              <div>
                <label className="label">Prénoms</label>
                <input value={usager.prenom ?? ''} onChange={e => setUsagerField('prenom', e.target.value)} className="input" placeholder="Prénoms" />
              </div>
              <div>
                <label className="label">Nationalité</label>
                <input value={usager.nationalite} onChange={e => setUsagerField('nationalite', e.target.value)} className="input" placeholder="Congolaise" />
              </div>
              <div>
                <label className="label">N° CNI</label>
                <input value={usager.numero_cni} onChange={e => setUsagerField('numero_cni', e.target.value)} className="input" placeholder="Numéro CNI" />
              </div>
              <div>
                <label className="label">Profession</label>
                <input value={usager.profession} onChange={e => setUsagerField('profession', e.target.value)} className="input" placeholder="Commerçant, Fonctionnaire..." />
              </div>
              <div>
                <label className="label">Téléphone <span className="text-red-500">*</span></label>
                <input value={usager.telephone} onChange={e => setUsagerField('telephone', e.target.value)} className="input" placeholder="+242 06 XXX XXXX" required />
              </div>
              <div className="sm:col-span-2">
                <label className="label">Adresse <span className="text-red-500">*</span></label>
                <input value={usager.adresse} onChange={e => setUsagerField('adresse', e.target.value)} className="input" placeholder="Adresse complète" required />
              </div>
            </div>
          )}
        </div>

        {/* ── Carte grise ── */}
        {isCg && (
          <div className="card">
            <h2 className="font-semibold text-gray-900 mb-5 flex items-center gap-2 text-base">
              <Car className="w-5 h-5 text-[#055f2d]" /> Informations du Véhicule
            </h2>
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
              {/* Immatriculation — en premier pour CG duplicata */}
              {isDuplicata && (
                <div className="sm:col-span-2 lg:col-span-3">
                  <label className="label">
                    Immatriculation <span className="text-red-500">*</span>
                  </label>
                  <input
                    value={cg.ancienne_immatriculation}
                    onChange={e => setCgField('ancienne_immatriculation', e.target.value)}
                    className="input font-mono max-w-xs"
                    placeholder="Ex: 631 RA 4"
                    required
                  />
                </div>
              )}
              <div>
                <label className="label">Genre</label>
                <input value={cg.genre} onChange={e => setCgField('genre', e.target.value)} className="input" placeholder="VP, VU, MOTO..." />
              </div>
              <div>
                <label className="label">Marque</label>
                <input value={cg.marque_vehicule} onChange={e => setCgField('marque_vehicule', e.target.value)} className="input" placeholder="Toyota, Peugeot..." />
              </div>
              <div>
                <label className="label">Type</label>
                <input value={cg.type_vehicule} onChange={e => setCgField('type_vehicule', e.target.value)} className="input" placeholder="Land Cruiser, 308..." />
              </div>
              <div className="sm:col-span-2">
                <label className="label">N° du châssis</label>
                <input value={cg.numero_chassis} onChange={e => setCgField('numero_chassis', e.target.value)} className="input font-mono" placeholder="VIN / Numéro de châssis" />
              </div>
              <div>
                <label className="label">Source d'énergie</label>
                <input value={cg.source_energie} onChange={e => setCgField('source_energie', e.target.value)} className="input" placeholder="Essence, Diesel..." />
              </div>
              <div>
                <label className="label">Puissance administrative</label>
                <input value={cg.puissance_admin} onChange={e => setCgField('puissance_admin', e.target.value)} className="input" placeholder="Ex: 7 CV" />
              </div>
              <div>
                <label className="label">Places assises</label>
                <input type="number" min="1" max="200" value={cg.places_assises} onChange={e => setCgField('places_assises', e.target.value)} className="input" placeholder="5" />
              </div>
              <div>
                <label className="label">Année 1ère mise en circulation</label>
                <input type="number" min="1900" max={new Date().getFullYear() + 1} value={cg.annee_mise_circulation} onChange={e => setCgField('annee_mise_circulation', e.target.value)} className="input" placeholder="2020" />
              </div>
              {isDuplicata && (
                <div className="sm:col-span-2 lg:col-span-3">
                  <label className="label">Motif du duplicata <span className="text-red-500">*</span></label>
                  <input value={cg.motif_duplicata} onChange={e => setCgField('motif_duplicata', e.target.value)} className="input" placeholder="Perte, vol, détérioration..." required />
                </div>
              )}
            </div>
          </div>
        )}

        {/* ── Permis ── */}
        {isPermis && (
          <div className="card">
            <h2 className="font-semibold text-gray-900 mb-5 flex items-center gap-2 text-base">
              <IdCard className="w-5 h-5 text-[#055f2d]" /> Catégorie du Permis
            </h2>

            {isDuplicata && (
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6 pb-6 border-b border-gray-100">
                <div>
                  <label className="label">Ancien numéro de permis <span className="text-red-500">*</span></label>
                  <input value={ancienNumeroPermis} onChange={e => setAncienNumeroPermis(e.target.value)} className="input" placeholder="Ancien numéro" required />
                </div>
                <div>
                  <label className="label">Motif du duplicata <span className="text-red-500">*</span></label>
                  <input value={motifDuplicataP} onChange={e => setMotifDuplicataP(e.target.value)} className="input" placeholder="Perte, vol..." required />
                </div>
              </div>
            )}

            {/* Badges catégories */}
            <div className="mb-5">
              <p className="text-sm font-medium text-gray-700 mb-3">
                Sélectionner les catégories <span className="text-red-500">*</span>
              </p>
              <div className="flex flex-wrap gap-3">
                {ALL_CATEGORIES.map(cat => {
                  const active = selectedCats.has(cat)
                  return (
                    <button
                      key={cat}
                      type="button"
                      onClick={() => toggleCat(cat)}
                      className={`w-14 h-14 rounded-xl font-bold text-base border-2 transition-all shadow-sm ${
                        active
                          ? 'bg-[#055f2d] text-white border-[#055f2d] shadow-md scale-105'
                          : 'bg-white text-gray-500 border-gray-300 hover:border-[#055f2d] hover:text-[#055f2d]'
                      }`}
                    >
                      {cat}
                    </button>
                  )
                })}
              </div>
              {selectedCats.size === 0 && (
                <p className="text-xs text-red-500 mt-2">Au moins une catégorie est requise.</p>
              )}
            </div>

            {/* Détails par catégorie */}
            {selectedCats.size > 0 && (
              <div className="space-y-4">
                {ALL_CATEGORIES.filter(c => selectedCats.has(c)).map(cat => (
                  <div key={cat} className="border border-gray-200 rounded-xl p-4 sm:p-5 bg-gray-50">
                    <div className="flex items-center gap-2 mb-4">
                      <span className="w-10 h-10 flex items-center justify-center rounded-lg font-bold text-sm text-white bg-[#055f2d]">
                        {cat}
                      </span>
                      <span className="font-semibold text-gray-700">Catégorie {cat}</span>
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                      <div>
                        <label className="label text-xs">N° <span className="text-red-500">*</span></label>
                        <input value={catData[cat].numero_permis} onChange={e => setCatField(cat, 'numero_permis', e.target.value)} className="input" placeholder={`${cat}-N°`} required />
                      </div>
                      <div>
                        <label className="label text-xs">Obtenu le <span className="text-red-500">*</span></label>
                        <input type="date" value={catData[cat].date_obtention} onChange={e => setCatField(cat, 'date_obtention', e.target.value)} className="input" required />
                      </div>
                      <div>
                        <label className="label text-xs">À <span className="text-red-500">*</span></label>
                        <input value={catData[cat].departement} onChange={e => setCatField(cat, 'departement', e.target.value)} className="input" placeholder="Brazzaville" required />
                      </div>
                    </div>
                  </div>
                ))}
              </div>
            )}

            {/* Codification */}
            <div className="mt-5 pt-5 border-t border-gray-100">
              <label className="label">Codification</label>
              <input value={codification} onChange={e => setCodification(e.target.value)} className="input max-w-sm" placeholder="Codification éventuelle" />
            </div>
          </div>
        )}

        {/* ── Actions ── */}
        <div className="flex flex-col sm:flex-row justify-end gap-3 pb-8">
          <button type="button" onClick={() => router.back()} className="btn-secondary w-full sm:w-auto justify-center">
            Annuler
          </button>
          <button type="submit" disabled={submitting} className="btn-primary w-full sm:w-auto justify-center">
            {submitting ? 'Enregistrement...' : 'Créer le dossier'}
          </button>
        </div>

      </form>
    </div>
  )
}
