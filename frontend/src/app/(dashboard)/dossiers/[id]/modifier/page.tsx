'use client'

import { useState, useEffect } from 'react'
import { useParams, useRouter } from 'next/navigation'
import toast from 'react-hot-toast'
import api from '@/lib/api'
import { useAuth } from '@/hooks/useAuth'
import { ArrowLeft, Car, User, IdCard, Save } from 'lucide-react'
import type { Dossier } from '@/types'

const ALL_CATEGORIES = ['A', 'A1', 'B', 'C', 'D', 'E', 'F', 'G'] as const
type Categorie = typeof ALL_CATEGORIES[number]
interface CatDetail { numero_permis: string; date_obtention: string; departement: string }

export default function ModifierDossierPage() {
  const { id } = useParams()
  const router = useRouter()
  const { peutValider } = useAuth()

  const [dossier, setDossier] = useState<Dossier | null>(null)
  const [loading, setLoading] = useState(true)
  const [submitting, setSubmitting] = useState(false)

  // ── Usager ──
  const [usager, setUsager] = useState({
    nom: '', prenom: '', date_naissance: '', lieu_naissance: '',
    nationalite: '', adresse: '', telephone: '', numero_cni: '', profession: '',
  })

  // ── Carte grise ──
  const [cg, setCg] = useState({
    genre: '', marque_vehicule: '', type_vehicule: '', numero_chassis: '',
    source_energie: '', puissance_admin: '', places_assises: '',
    annee_mise_circulation: '', ancienne_immatriculation: '', motif_duplicata: '',
  })

  // ── Permis ──
  const [codification, setCodification] = useState('')
  const [ancienNumeroPermis, setAncienNumeroPermis] = useState('')
  const [motifDuplicataP, setMotifDuplicataP] = useState('')
  const [selectedCats, setSelectedCats] = useState<Categorie[]>([])
  const [catData, setCatData] = useState<Record<string, CatDetail>>(
    Object.fromEntries(ALL_CATEGORIES.map(c => [c, { numero_permis: '', date_obtention: '', departement: '' }]))
  )

  useEffect(() => {
    api.get(`/api/dossiers/${id}`)
      .then(({ data }) => {
        const d: Dossier = data.data ?? data
        setDossier(d)

        // Pré-remplir usager
        if (d.usager) {
          setUsager({
            nom: d.usager.nom ?? '',
            prenom: d.usager.prenom ?? '',
            date_naissance: d.usager.date_naissance ?? '',
            lieu_naissance: d.usager.lieu_naissance ?? '',
            nationalite: d.usager.nationalite ?? '',
            adresse: d.usager.adresse ?? '',
            telephone: d.usager.telephone ?? '',
            numero_cni: d.usager.numero_cni ?? '',
            profession: d.usager.profession ?? '',
          })
        }

        // Pré-remplir carte grise
        if (d.carteGrise) {
          setCg({
            genre: d.carteGrise.genre ?? '',
            marque_vehicule: d.carteGrise.marque_vehicule ?? '',
            type_vehicule: d.carteGrise.type_vehicule ?? '',
            numero_chassis: d.carteGrise.numero_chassis ?? '',
            source_energie: d.carteGrise.source_energie ?? '',
            puissance_admin: d.carteGrise.puissance_admin ?? '',
            places_assises: d.carteGrise.places_assises?.toString() ?? '',
            annee_mise_circulation: d.carteGrise.annee_mise_circulation?.toString() ?? '',
            ancienne_immatriculation: d.carteGrise.ancienne_immatriculation ?? '',
            motif_duplicata: d.carteGrise.motif_duplicata ?? '',
          })
        }

        // Pré-remplir permis
        if (d.permis) {
          setCodification(d.permis.codification ?? '')
          setAncienNumeroPermis(d.permis.ancien_numero_permis ?? '')
          setMotifDuplicataP(d.permis.motif_duplicata ?? '')

          const catsList: Categorie[] = []
          const catMap: Record<string, CatDetail> = Object.fromEntries(
            ALL_CATEGORIES.map(c => [c, { numero_permis: '', date_obtention: '', departement: '' }])
          )
          // Gérer les deux formats possibles : tableau direct ou objet { data: [...] }
          const rawSource = (d.permis as any).categories
          const rawCats: any[] = Array.isArray(rawSource)
            ? rawSource
            : Array.isArray(rawSource?.data)
              ? rawSource.data
              : []
          rawCats.forEach(c => {
            const cat = (c.categorie as string).trim() as Categorie
            catsList.push(cat)
            catMap[cat] = {
              numero_permis: c.numero_permis ?? '',
              date_obtention: c.date_obtention ? String(c.date_obtention).substring(0, 10) : '',
              departement: c.departement ?? '',
            }
          })
          setCatData({ ...catMap })
          setSelectedCats([...catsList])
        }
      })
      .catch(() => toast.error('Dossier introuvable.'))
      .finally(() => setLoading(false))
  }, [id])

  function setUsagerField(field: string, value: string) {
    setUsager(prev => ({ ...prev, [field]: value }))
  }

  function setCgField(field: string, value: string) {
    setCg(prev => ({ ...prev, [field]: value }))
  }

  function toggleCat(cat: Categorie) {
    setSelectedCats(prev =>
      prev.includes(cat) ? prev.filter(c => c !== cat) : [...prev, cat]
    )
  }

  function setCatField(cat: Categorie, field: keyof CatDetail, value: string) {
    setCatData(prev => ({ ...prev, [cat]: { ...prev[cat], [field]: value } }))
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault()
    if (!dossier) return
    setSubmitting(true)

    try {
      const payload: Record<string, unknown> = {
        usager: {
          nom: usager.nom,
          prenom: usager.prenom,
          date_naissance: usager.date_naissance || null,
          lieu_naissance: usager.lieu_naissance || null,
          nationalite: usager.nationalite || null,
          adresse: usager.adresse || null,
          telephone: usager.telephone || null,
          numero_cni: usager.numero_cni || null,
          profession: usager.profession || null,
        },
      }

      if (dossier.carteGrise) {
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

      if (dossier.permis) {
        payload.permis = {
          codification: codification || null,
          ancien_numero_permis: ancienNumeroPermis || null,
          motif_duplicata: motifDuplicataP || null,
          categories: ALL_CATEGORIES.filter(c => selectedCats.includes(c)).map(cat => ({
            categorie: cat,
            numero_permis: catData[cat]?.numero_permis ?? '',
            date_obtention: catData[cat]?.date_obtention ?? '',
            departement: catData[cat]?.departement ?? '',
          })),
        }
      }

      await api.put(`/api/dossiers/${id}`, payload)
      toast.success('Dossier mis à jour avec succès.')
      router.push(`/dossiers/${id}`)
    } catch (err: any) {
      const errors = err?.response?.data?.errors
      if (errors) {
        const first = Object.values(errors)[0]
        toast.error(Array.isArray(first) ? first[0] as string : String(first))
      } else {
        toast.error(err?.response?.data?.message || 'Erreur lors de la mise à jour.')
      }
    } finally {
      setSubmitting(false)
    }
  }

  if (loading) return (
    <div className="flex items-center justify-center h-64">
      <div className="w-6 h-6 border-2 border-[#055f2d] border-t-transparent rounded-full animate-spin" />
    </div>
  )

  if (!dossier) return <div className="text-center py-16 text-gray-500">Dossier introuvable.</div>

  if (!peutValider) {
    router.replace(`/dossiers/${id}`)
    return null
  }

  if (dossier.statut !== 'en_attente' && dossier.statut !== 'valide') {
    return (
      <div className="max-w-xl mx-auto text-center py-16">
        <p className="text-gray-500 mb-4">Ce dossier ne peut plus être modifié (statut : <strong>{dossier.statut}</strong>).</p>
        <button onClick={() => router.back()} className="btn-secondary">Retour</button>
      </div>
    )
  }

  const isPermis = dossier.est_permis
  const isCg = dossier.est_carte_grise
  const isDuplicata = dossier.type_service === 'permis_duplicata' || dossier.type_service === 'carte_grise_duplicata'

  return (
    <div className="w-full max-w-5xl mx-auto px-2 sm:px-4">
      <div className="flex items-center gap-3 mb-6">
        <button onClick={() => router.back()} className="btn-secondary py-2 px-2 shrink-0">
          <ArrowLeft className="w-4 h-4" />
        </button>
        <div>
          <h1 className="text-xl sm:text-2xl font-bold text-gray-900">
            Modifier — <span className="font-mono text-[#055f2d]">{dossier.numero_dossier}</span>
          </h1>
          <p className="text-sm text-gray-500">{dossier.type_service_label}</p>
        </div>
      </div>

      <form onSubmit={handleSubmit} className="space-y-6">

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
                <input value={usager.nom} onChange={e => setUsagerField('nom', e.target.value)} className="input" required />
              </div>
              <div>
                <label className="label">Prénoms</label>
                <input value={usager.prenom ?? ''} onChange={e => setUsagerField('prenom', e.target.value)} className="input" />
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
                <label className="label">Adresse</label>
                <input value={usager.adresse} onChange={e => setUsagerField('adresse', e.target.value)} className="input" placeholder="Adresse complète" />
              </div>
            </div>
          ) : (
            /* ── Formulaire Carte Grise ── */
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
              <div>
                <label className="label">Nom <span className="text-red-500">*</span></label>
                <input value={usager.nom} onChange={e => setUsagerField('nom', e.target.value)} className="input" required />
              </div>
              <div>
                <label className="label">Prénoms</label>
                <input value={usager.prenom ?? ''} onChange={e => setUsagerField('prenom', e.target.value)} className="input" />
              </div>
              <div>
                <label className="label">Nationalité</label>
                <input value={usager.nationalite} onChange={e => setUsagerField('nationalite', e.target.value)} className="input" placeholder="Congolaise" />
              </div>
              <div>
                <label className="label">N° CNI</label>
                <input value={usager.numero_cni} onChange={e => setUsagerField('numero_cni', e.target.value)} className="input" />
              </div>
              <div>
                <label className="label">Profession</label>
                <input value={usager.profession} onChange={e => setUsagerField('profession', e.target.value)} className="input" placeholder="Commerçant..." />
              </div>
              <div>
                <label className="label">Téléphone</label>
                <input value={usager.telephone} onChange={e => setUsagerField('telephone', e.target.value)} className="input" placeholder="+242 06 XXX XXXX" />
              </div>
              <div className="sm:col-span-2">
                <label className="label">Adresse</label>
                <input value={usager.adresse} onChange={e => setUsagerField('adresse', e.target.value)} className="input" placeholder="Adresse complète" />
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
                <input value={cg.marque_vehicule} onChange={e => setCgField('marque_vehicule', e.target.value)} className="input" />
              </div>
              <div>
                <label className="label">Type</label>
                <input value={cg.type_vehicule} onChange={e => setCgField('type_vehicule', e.target.value)} className="input" />
              </div>
              <div className="sm:col-span-2">
                <label className="label">N° du châssis</label>
                <input value={cg.numero_chassis} onChange={e => setCgField('numero_chassis', e.target.value)} className="input font-mono" />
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
                <input type="number" min="1" max="200" value={cg.places_assises} onChange={e => setCgField('places_assises', e.target.value)} className="input" />
              </div>
              <div>
                <label className="label">Année 1ère mise en circulation</label>
                <input type="number" min="1900" max={new Date().getFullYear() + 1} value={cg.annee_mise_circulation} onChange={e => setCgField('annee_mise_circulation', e.target.value)} className="input" />
              </div>
              {isDuplicata && (
                <div className="sm:col-span-2 lg:col-span-3">
                  <label className="label">Motif du duplicata</label>
                  <input value={cg.motif_duplicata} onChange={e => setCgField('motif_duplicata', e.target.value)} className="input" />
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
                  <label className="label">Ancien numéro de permis</label>
                  <input value={ancienNumeroPermis} onChange={e => setAncienNumeroPermis(e.target.value)} className="input" />
                </div>
                <div>
                  <label className="label">Motif du duplicata</label>
                  <input value={motifDuplicataP} onChange={e => setMotifDuplicataP(e.target.value)} className="input" />
                </div>
              </div>
            )}

            <div className="mb-5">
              <p className="text-sm font-medium text-gray-700 mb-3">Catégories <span className="text-red-500">*</span></p>
              <div className="flex flex-wrap gap-3">
                {ALL_CATEGORIES.map(cat => {
                  const active = selectedCats.includes(cat)
                  return (
                    <button
                      key={cat}
                      type="button"
                      onClick={() => toggleCat(cat)}
                      className={`w-14 h-14 rounded-xl font-bold text-base border-2 transition-all shadow-sm ${active
                          ? 'bg-[#055f2d] text-white border-[#055f2d] shadow-md scale-105'
                          : 'bg-white text-gray-500 border-gray-300 hover:border-[#055f2d] hover:text-[#055f2d]'
                        }`}
                    >
                      {cat}
                    </button>
                  )
                })}
              </div>
            </div>

            {selectedCats.length > 0 && (
              <div className="space-y-4">
                {ALL_CATEGORIES.filter(c => selectedCats.includes(c)).map(cat => (
                  <div key={cat} className="border border-gray-200 rounded-xl p-4 sm:p-5 bg-gray-50">
                    <div className="flex items-center gap-2 mb-4">
                      <span className="w-10 h-10 flex items-center justify-center rounded-lg font-bold text-sm text-white bg-[#055f2d]">{cat}</span>
                      <span className="font-semibold text-gray-700">Catégorie {cat}</span>
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                      <div>
                        <label className="label text-xs">N° <span className="text-red-500">*</span></label>
                        <input value={catData[cat]?.numero_permis ?? ''} onChange={e => setCatField(cat, 'numero_permis', e.target.value)} className="input" required />
                      </div>
                      <div>
                        <label className="label text-xs">Obtenu le <span className="text-red-500">*</span></label>
                        <input type="date" value={catData[cat]?.date_obtention ?? ''} onChange={e => setCatField(cat, 'date_obtention', e.target.value)} className="input" required />
                      </div>
                      <div>
                        <label className="label text-xs">À <span className="text-red-500">*</span></label>
                        <input value={catData[cat]?.departement ?? ''} onChange={e => setCatField(cat, 'departement', e.target.value)} className="input" placeholder="Brazzaville" required />
                      </div>
                    </div>
                  </div>
                ))}
              </div>
            )}

            <div className="mt-5 pt-5 border-t border-gray-100">
              <label className="label">Codification</label>
              <input value={codification} onChange={e => setCodification(e.target.value)} className="input max-w-sm" />
            </div>
          </div>
        )}

        {/* ── Actions ── */}
        <div className="flex flex-col sm:flex-row justify-end gap-3 pb-8">
          <button type="button" onClick={() => router.back()} className="btn-secondary w-full sm:w-auto justify-center">
            Annuler
          </button>
          <button type="submit" disabled={submitting} className="btn-primary w-full sm:w-auto justify-center">
            <Save className="w-4 h-4" />
            {submitting ? 'Enregistrement...' : 'Enregistrer les modifications'}
          </button>
        </div>
      </form>
    </div>
  )
}
