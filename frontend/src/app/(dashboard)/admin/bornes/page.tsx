'use client'

import { useCallback, useEffect, useState } from 'react'
import toast from 'react-hot-toast'
import { MonitorSmartphone, Plus, Ban, Copy, KeyRound } from 'lucide-react'
import { bornesAdminApi } from '@/lib/api'
import { Modal } from '@/components/ui/Modal'
import { formatDateTime } from '@/lib/utils'

/**
 * V1.2 — Bornes d'accueil (administrateur).
 * La clé d'appareil n'est affichée qu'une seule fois, à la création ;
 * le serveur n'en conserve que l'empreinte. Une borne révoquée ne peut plus rien créer.
 */
type Borne = Awaited<ReturnType<typeof bornesAdminApi.list>>['data']['data'][number]

export default function BornesPage() {
  const [bornes, setBornes] = useState<Borne[]>([])
  const [nom, setNom] = useState('')
  const [cle, setCle] = useState<{ nom: string; cle: string } | null>(null)
  const [aRevoquer, setARevoquer] = useState<Borne | null>(null)

  const charger = useCallback(() => {
    bornesAdminApi.list().then(({ data }) => setBornes(data.data)).catch(() => toast.error('Chargement impossible.'))
  }, [])
  useEffect(charger, [charger])

  async function creer() {
    try {
      const { data } = await bornesAdminApi.create(nom.trim())
      setCle({ nom: data.data.nom, cle: data.data.cle }); setNom(''); charger()
    } catch (err: any) {
      toast.error(err?.response?.data?.errors?.nom?.[0] || err?.response?.data?.message || 'Création impossible.')
    }
  }

  async function revoquer() {
    if (!aRevoquer) return
    try {
      const { data } = await bornesAdminApi.revoquer(aRevoquer.id)
      toast.success(data.message); setARevoquer(null); charger()
    } catch { toast.error('Révocation impossible.') }
  }

  return (
    <div className="space-y-5 max-w-4xl">
      <div>
        <h1 className="text-xl font-bold text-gray-900 flex items-center gap-2"><MonitorSmartphone className="w-5 h-5 text-[#055f2d]" /> Bornes d&apos;accueil</h1>
        <p className="text-sm text-gray-500">Chaque borne s&apos;authentifie par une clé d&apos;appareil. Ouvrez <code>https://&lt;serveur&gt;/borne</code> sur l&apos;appareil et saisissez la clé.</p>
      </div>

      <div className="card flex flex-wrap gap-3 items-end">
        <div className="flex-1 min-w-[220px]">
          <label className="label">Nom de la nouvelle borne</label>
          <input value={nom} onChange={(e) => setNom(e.target.value)} className="input" placeholder="Borne hall d'entrée" />
        </div>
        <button onClick={creer} disabled={nom.trim().length < 2} className="btn-primary"><Plus className="w-4 h-4" /> Créer la borne</button>
      </div>

      <div className="card p-0 overflow-hidden">
        <table className="w-full text-sm">
          <thead className="bg-gray-50 text-xs text-gray-500 uppercase">
            <tr><th className="text-left px-4 py-2">Borne</th><th className="text-left px-4 py-2">Clé</th><th className="text-left px-4 py-2">État</th><th className="text-left px-4 py-2">Dernière utilisation</th><th /></tr>
          </thead>
          <tbody className="divide-y divide-gray-100">
            {bornes.length === 0 && <tr><td colSpan={5} className="px-4 py-8 text-center text-gray-500">Aucune borne enregistrée.</td></tr>}
            {bornes.map((b) => (
              <tr key={b.id}>
                <td className="px-4 py-2 font-medium">{b.nom}</td>
                <td className="px-4 py-2 font-mono text-xs text-gray-500">{b.cle_apercu}</td>
                <td className="px-4 py-2">{b.active
                  ? <span className="text-xs font-semibold bg-green-100 text-green-800 px-2 py-0.5 rounded-full">Active</span>
                  : <span className="text-xs font-semibold bg-gray-200 text-gray-600 px-2 py-0.5 rounded-full">Révoquée {b.revoquee_at ? `le ${formatDateTime(b.revoquee_at)}` : ''}</span>}</td>
                <td className="px-4 py-2 text-xs text-gray-500">{b.derniere_utilisation_at ? formatDateTime(b.derniere_utilisation_at) : 'Jamais'}</td>
                <td className="px-4 py-2 text-right">{b.active && <button onClick={() => setARevoquer(b)} className="btn-secondary text-red-700 text-xs py-1"><Ban className="w-3.5 h-3.5" /> Révoquer</button>}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      <Modal open={!!cle} onClose={() => setCle(null)} title={`Clé de la borne « ${cle?.nom ?? ''} »`}
        description="Cette clé ne sera plus jamais affichée. Saisissez-la sur la borne, puis fermez cette fenêtre.">
        {cle && (
          <div className="space-y-4">
            <div className="flex items-center gap-2 p-3 rounded-lg bg-gray-50 border font-mono text-sm break-all">
              <KeyRound className="w-4 h-4 shrink-0 text-[#055f2d]" /> {cle.cle}
            </div>
            <div className="flex justify-end gap-2">
              <button onClick={() => navigator.clipboard?.writeText(cle.cle).then(() => toast.success('Clé copiée.'))} className="btn-secondary"><Copy className="w-4 h-4" /> Copier</button>
              <button onClick={() => setCle(null)} className="btn-primary">J&apos;ai noté la clé</button>
            </div>
          </div>
        )}
      </Modal>

      <Modal open={!!aRevoquer} onClose={() => setARevoquer(null)} title="Révoquer la borne" description="La borne ne pourra plus enregistrer de demandes. Son historique est conservé.">
        <div className="flex justify-end gap-2">
          <button onClick={() => setARevoquer(null)} className="btn-secondary">Annuler</button>
          <button onClick={revoquer} className="btn-danger">Révoquer</button>
        </div>
      </Modal>
    </div>
  )
}
