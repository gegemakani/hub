'use client'

import { useCallback, useEffect, useRef, useState } from 'react'
import axios from 'axios'
import {
  IdCard, Car, Info, ArrowLeft, Home, CheckCircle2, Clock, FilePlus2, Copy, Hammer, SearchX,
  ShieldAlert, HelpCircle, Loader2, User, UserRound, Settings, Maximize,
} from 'lucide-react'
import { cn, libelleGuichet } from '@/lib/utils'

/**
 * V1.2 — BORNE TACTILE D'ACCUEIL DE LA DGTT.
 *
 * Préenregistrement et orientation uniquement : la borne ne crée JAMAIS de
 * dossier officiel, n'imprime rien et n'affiche aucun numéro de passage.
 * L'usager sera appelé par son nom. Les informations saisies sont effacées
 * après chaque session (confirmation, retour à l'accueil ou inactivité).
 *
 * Saisie : champs de formulaire standard, avec le clavier de l'appareil
 * (clavier tactile du système de la borne ou clavier physique).
 */

type Service = 'permis' | 'carte_grise'
type Type = 'nouveau' | 'duplicata'
type Motif = 'deterioration' | 'perte' | 'vol' | 'autre'
type Champ = 'nom' | 'prenom' | 'telephone' | 'adresse' | 'motif_precision'
type Etape = 'configuration' | 'accueil' | 'type' | 'motif' | 'precision' | 'civilite' | 'identite' | 'verification' | 'envoi' | 'confirmation' | 'information'

interface Saisie {
  service: Service | null; type: Type | null; motif: Motif | null; motif_precision: string
  civilite: 'monsieur' | 'madame' | null; nom: string; prenom: string; telephone: string; adresse: string
}
const VIDE: Saisie = { service: null, type: null, motif: null, motif_precision: '', civilite: null, nom: '', prenom: '', telephone: '', adresse: '' }

const CLE_STOCKAGE = 'dgtt-borne-cle'
const VERT = '#055f2d'

function lireCle(): string {
  try { return localStorage.getItem(CLE_STOCKAGE) ?? '' } catch { return '' }
}

function client(cle: string) {
  return axios.create({ baseURL: '', timeout: 20_000, withCredentials: false, headers: { Accept: 'application/json', 'X-Borne-Cle': cle } })
}

const LIBELLES_SERVICE: Record<Service, string> = { permis: 'Permis de conduire', carte_grise: 'Carte grise' }
const MOTIFS: { valeur: Motif; libelle: (s: Service) => string; icone: typeof Hammer }[] = [
  { valeur: 'deterioration', libelle: (s) => `Détérioration ${s === 'permis' ? 'du permis de conduire' : 'de la carte grise'}`, icone: Hammer },
  { valeur: 'perte', libelle: (s) => `Perte ${s === 'permis' ? 'du permis de conduire' : 'de la carte grise'}`, icone: SearchX },
  { valeur: 'vol', libelle: (s) => `Vol ${s === 'permis' ? 'du permis de conduire' : 'de la carte grise'}`, icone: ShieldAlert },
  { valeur: 'autre', libelle: (s) => (s === 'permis' ? 'Autres' : 'Autre'), icone: HelpCircle },
]
type Mode = 'texte' | 'adresse' | 'telephone'
const CHAMPS: { cle: Champ; libelle: string; mode: Mode; max: number }[] = [
  { cle: 'nom', libelle: 'Nom', mode: 'texte', max: 100 },
  { cle: 'prenom', libelle: 'Prénom', mode: 'texte', max: 100 },
  { cle: 'telephone', libelle: 'Numéro de téléphone', mode: 'telephone', max: 20 },
  { cle: 'adresse', libelle: 'Adresse (quartier, ville)', mode: 'adresse', max: 255 },
]

/** Filtre la saisie comme le fait la validation serveur (BorneController). */
function nettoyer(c: Champ, v: string): string {
  const max = c === 'motif_precision' ? 255 : CHAMPS.find((x) => x.cle === c)!.max
  let r = v.replace(/\s+/g, ' ').replace(/^ /, '')
  if (c === 'nom' || c === 'prenom') r = r.replace(/[^\p{L} '\-.]/gu, '')
  if (c === 'telephone') r = r.replace(/[^0-9+ ]/g, '').replace(/(?!^)\+/g, '')
  return r.slice(0, max)
}

export default function BornePage() {
  const [cle, setCle] = useState('')
  const [config, setConfig] = useState<{ borne: string; delai_inactivite: number; delai_confirmation: number; guichet_information: { numero: string; libelle: string } | null } | null>(null)
  const [etape, setEtape] = useState<Etape>('accueil')
  const [saisie, setSaisie] = useState<Saisie>(VIDE)
  const [champ, setChamp] = useState<Champ>('nom')
  const [erreur, setErreur] = useState<string | null>(null)
  const [resultat, setResultat] = useState<{ statut: 'affectee' | 'en_attente'; guichet: { numero: string; libelle: string } | null } | null>(null)
  const [cleSaisie, setCleSaisie] = useState('')
  const [compteRebours, setCompteRebours] = useState<number | null>(null)
  const derniereActivite = useRef(Date.now())
  const tapsReglages = useRef<number[]>([])

  // ── Démarrage : clé d'appareil et configuration ───────────────────────────
  const verifierCle = useCallback(async (c: string) => {
    try {
      const { data } = await client(c).get('/api/borne/configuration')
      setConfig(data); setCle(c)
      try { localStorage.setItem(CLE_STOCKAGE, c) } catch {}
      // Ne jamais interrompre un parcours en cours si la configuration arrive tardivement
      setEtape((e) => (e === 'configuration' ? 'accueil' : e))
      return true
    } catch {
      setEtape('configuration')
      return false
    }
  }, [])

  useEffect(() => {
    const c = lireCle()
    if (c) { setCle(c); verifierCle(c) } else setEtape('configuration')
  }, [verifierCle])

  // ── Réinitialisation complète (effacement des données personnelles) ───────
  const reinitialiser = useCallback(() => {
    setSaisie(VIDE); setChamp('nom'); setErreur(null); setResultat(null); setCompteRebours(null)
    setEtape((e) => (e === 'configuration' ? e : 'accueil'))
  }, [])

  // ── Inactivité : retour automatique à l'accueil ──────────────────────────
  useEffect(() => {
    const activite = () => { derniereActivite.current = Date.now() }
    // La frappe au clavier de l'appareil compte aussi comme une activité
    window.addEventListener('pointerdown', activite)
    window.addEventListener('keydown', activite)
    window.addEventListener('input', activite)
    const t = setInterval(() => {
      const delai = (config?.delai_inactivite ?? 60) * 1000
      if (!['accueil', 'configuration', 'envoi'].includes(etape) && Date.now() - derniereActivite.current > delai) {
        ;(document.activeElement as HTMLElement | null)?.blur?.()   // referme le clavier de l'appareil
        reinitialiser()
      }
    }, 1000)
    return () => {
      window.removeEventListener('pointerdown', activite)
      window.removeEventListener('keydown', activite)
      window.removeEventListener('input', activite)
      clearInterval(t)
    }
  }, [etape, config, reinitialiser])

  // ── Écrans finaux : compte à rebours puis retour à l'accueil ─────────────
  useEffect(() => {
    if (etape !== 'confirmation' && etape !== 'information') return
    let restant = config?.delai_confirmation ?? 20
    setCompteRebours(restant)
    const t = setInterval(() => {
      restant -= 1
      setCompteRebours(restant)
      if (restant <= 0) { clearInterval(t); reinitialiser() }
    }, 1000)
    return () => clearInterval(t)
  }, [etape, config, reinitialiser])

  // ── Navigation ────────────────────────────────────────────────────────────
  function precedent() {
    setErreur(null)
    const ordre: Partial<Record<Etape, Etape>> = {
      type: 'accueil', motif: 'type', precision: 'motif', civilite: saisie.type === 'duplicata' ? (saisie.motif === 'autre' ? 'precision' : 'motif') : 'type',
      identite: 'civilite', verification: 'identite',
    }
    if (etape === 'identite' && champ !== 'nom') {
      const i = CHAMPS.findIndex((c) => c.cle === champ)
      setChamp(CHAMPS[i - 1].cle)
      return
    }
    setEtape(ordre[etape] ?? 'accueil')
  }

  async function information() {
    setEtape('envoi')
    try {
      const { data } = await client(cle).post('/api/borne/information')
      setResultat({ statut: 'affectee', guichet: data.guichet })
      setEtape('information')
    } catch {
      setErreur("Le service est momentanément indisponible. Veuillez vous adresser à l'accueil.")
      setEtape('accueil')
    }
  }

  // ── Saisie au clavier de l'appareil ──────────────────────────────────────
  function modifier(c: Champ, v: string) {
    setSaisie((s) => ({ ...s, [c]: nettoyer(c, v) }))
    setErreur(null)
  }

  function validerChamp(c: Champ): string | null {
    const v = (saisie[c] as string).trim()
    if (c === 'nom' || c === 'prenom') return v.length >= 2 ? null : `Veuillez saisir votre ${c === 'nom' ? 'nom' : 'prénom'}.`
    if (c === 'telephone') return /^\+?[0-9 ]{9,20}$/.test(v) && v.replace(/\D/g, '').length >= 9 ? null : 'Numéro de téléphone incomplet (9 chiffres au moins).'
    if (c === 'adresse') return v.length >= 3 ? null : 'Veuillez saisir votre adresse.'
    if (c === 'motif_precision') return v.length >= 3 ? null : 'Veuillez préciser le motif.'
    return null
  }

  function suivantChamp() {
    const e = validerChamp(champ)
    if (e) { setErreur(e); return }
    const i = CHAMPS.findIndex((c) => c.cle === champ)
    if (i < CHAMPS.length - 1) setChamp(CHAMPS[i + 1].cle)
    else setEtape('verification')
  }

  async function envoyer() {
    setEtape('envoi'); setErreur(null)
    try {
      const { data } = await client(cle).post('/api/borne/preenregistrements', {
        civilite: saisie.civilite, nom: saisie.nom.trim(), prenom: saisie.prenom.trim(),
        telephone: saisie.telephone.trim(), adresse: saisie.adresse.trim(),
        service: saisie.service, type_demande: saisie.type,
        motif_duplicata: saisie.type === 'duplicata' ? saisie.motif : null,
        motif_precision: saisie.motif === 'autre' ? saisie.motif_precision.trim() : null,
      })
      setResultat(data)
      setSaisie(VIDE)                 // effacement immédiat des données saisies
      setEtape('confirmation')
    } catch (err: any) {
      if (err?.response?.status === 401) { setEtape('configuration'); return }
      const erreurs = err?.response?.data?.errors
      setErreur(erreurs ? String(Object.values(erreurs)[0]) : "L'enregistrement n'a pas abouti. Veuillez réessayer ou vous adresser à l'accueil.")
      setEtape('verification')
    }
  }

  // Accès caché aux réglages : 5 touches rapides sur l'emblème
  function toucheEmbleme() {
    const maintenant = Date.now()
    tapsReglages.current = [...tapsReglages.current.filter((t) => maintenant - t < 3000), maintenant]
    if (tapsReglages.current.length >= 5) { tapsReglages.current = []; setEtape('configuration') }
  }

  // ── Rendu ─────────────────────────────────────────────────────────────────
  const gros = 'select-none rounded-3xl border-4 shadow-lg active:scale-[0.98] transition-all text-left'
  const titreDemande = saisie.service ? `${LIBELLES_SERVICE[saisie.service]}${saisie.type ? ` — ${saisie.type === 'duplicata' ? 'Duplicata' : saisie.service === 'permis' ? 'Nouveau' : 'Nouvelle'}` : ''}` : ''

  return (
    <div className="min-h-screen flex flex-col bg-gradient-to-br from-[#f3f7f4] to-[#e4efe7] text-gray-900 overflow-hidden" style={{ touchAction: 'manipulation' }}>
      {/* Bandeau institutionnel */}
      <header className="flex items-center justify-between px-10 py-5 text-white shadow-md" style={{ background: VERT }}>
        <div className="flex items-center gap-5">
          <button type="button" onClick={toucheEmbleme} aria-label="Emblème" className="w-16 h-16 bg-white rounded-2xl flex items-center justify-center overflow-hidden">
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img src="/armoirie.png" alt="" className="w-14 h-14 object-contain" />
          </button>
          <div>
            <p className="text-sm tracking-[0.25em] text-green-100 uppercase">République du Congo</p>
            <p className="text-2xl font-extrabold">Direction Générale des Transports Terrestres</p>
          </div>
        </div>
        <div className="flex items-center gap-3">
          <button type="button" onClick={() => document.documentElement.requestFullscreen?.().catch(() => {})}
            className="p-3 rounded-xl bg-white/10 hover:bg-white/20" aria-label="Plein écran"><Maximize className="w-6 h-6" /></button>
          {etape !== 'accueil' && etape !== 'configuration' && etape !== 'confirmation' && etape !== 'information' && (
            <button type="button" onClick={reinitialiser} className="flex items-center gap-2 px-5 py-3 rounded-xl bg-white/15 hover:bg-white/25 text-lg font-semibold">
              <Home className="w-6 h-6" /> Accueil
            </button>
          )}
        </div>
      </header>

      <main className="flex-1 flex flex-col px-10 py-8">
        {erreur && (
          <div className="mb-6 rounded-2xl bg-red-50 border-2 border-red-300 text-red-800 px-6 py-4 text-xl font-semibold text-center">{erreur}</div>
        )}

        {/* ── Configuration (administrateur) ── */}
        {etape === 'configuration' && (
          <div className="max-w-2xl mx-auto w-full space-y-6 text-center mt-10">
            <Settings className="w-16 h-16 mx-auto" style={{ color: VERT }} />
            <h1 className="text-3xl font-bold">Configuration de la borne</h1>
            <p className="text-lg text-gray-600">Saisissez la clé d&apos;appareil fournie par l&apos;administrateur (Administration → Bornes d&apos;accueil).</p>
            <input type="password" value={cleSaisie} onChange={(e) => setCleSaisie(e.target.value)} autoComplete="off"
              className="w-full text-xl px-5 py-4 rounded-xl border-2 border-gray-300 focus:border-[#055f2d] outline-none" placeholder="Clé d'appareil" />
            <button type="button" disabled={cleSaisie.trim().length < 32}
              onClick={async () => { if (!(await verifierCle(cleSaisie.trim()))) setErreur('Clé refusée : borne inconnue ou révoquée.'); else { setCleSaisie(''); setErreur(null) } }}
              className="w-full py-4 rounded-xl text-white text-xl font-bold disabled:opacity-40" style={{ background: VERT }}>
              Enregistrer la clé
            </button>
            {cle && <button type="button" onClick={() => setEtape('accueil')} className="text-gray-500 underline">Revenir à l&apos;accueil</button>}
          </div>
        )}

        {/* ── Accueil ── */}
        {etape === 'accueil' && (
          <div className="flex-1 flex flex-col justify-center">
            <h1 className="text-5xl font-extrabold text-center leading-tight" style={{ color: VERT }}>
              BIENVENUE À LA DIRECTION GÉNÉRALE<br />DES TRANSPORTS TERRESTRES
            </h1>
            <p className="text-3xl text-center text-gray-700 mt-6 mb-12">Quel est l&apos;objet de votre visite aujourd&apos;hui ?</p>
            <div className="grid grid-cols-3 gap-8 max-w-6xl mx-auto w-full">
              {([
                { icone: IdCard, titre: 'PERMIS DE CONDUIRE', texte: 'Nouveau permis ou duplicata', action: () => { setSaisie({ ...VIDE, service: 'permis' }); setEtape('type') } },
                { icone: Car, titre: 'CARTE GRISE', texte: 'Nouvelle carte grise ou duplicata', action: () => { setSaisie({ ...VIDE, service: 'carte_grise' }); setEtape('type') } },
                { icone: Info, titre: "DEMANDE D'INFORMATION", texte: 'Renseignements sur vos démarches', action: information },
              ]).map(({ icone: Icone, titre, texte, action }) => (
                <button key={titre} type="button" onClick={action}
                  className={cn(gros, 'bg-white border-white hover:border-[#055f2d] active:border-[#055f2d] active:bg-green-50 p-10 flex flex-col items-center text-center gap-5 min-h-[340px] justify-center')}>
                  <span className="w-28 h-28 rounded-full flex items-center justify-center" style={{ background: '#e7f2ea' }}>
                    <Icone className="w-16 h-16" style={{ color: VERT }} />
                  </span>
                  <span className="text-3xl font-extrabold" style={{ color: VERT }}>{titre}</span>
                  <span className="text-xl text-gray-600">{texte}</span>
                </button>
              ))}
            </div>
          </div>
        )}

        {/* ── Nouveau / duplicata ── */}
        {etape === 'type' && saisie.service && (
          <Ecran titre={LIBELLES_SERVICE[saisie.service]} sousTitre="Quelle est votre demande ?" onPrecedent={precedent}>
            <div className="grid grid-cols-2 gap-8 max-w-5xl mx-auto w-full">
              {([
                { type: 'nouveau' as Type, icone: FilePlus2, titre: saisie.service === 'permis' ? 'Nouveau permis de conduire' : 'Nouvelle carte grise' },
                { type: 'duplicata' as Type, icone: Copy, titre: saisie.service === 'permis' ? 'Duplicata de permis de conduire' : 'Duplicata de carte grise' },
              ]).map(({ type, icone: Icone, titre }) => (
                <button key={type} type="button"
                  onClick={() => { setSaisie((s) => ({ ...s, type, motif: null, motif_precision: '' })); setEtape(type === 'duplicata' ? 'motif' : 'civilite') }}
                  className={cn(gros, 'bg-white border-white active:border-[#055f2d] active:bg-green-50 p-10 flex items-center gap-6 min-h-[200px]')}>
                  <Icone className="w-16 h-16 shrink-0" style={{ color: VERT }} />
                  <span className="text-3xl font-bold">{titre}</span>
                </button>
              ))}
            </div>
          </Ecran>
        )}

        {/* ── Motif du duplicata ── */}
        {etape === 'motif' && saisie.service && (
          <Ecran titre={titreDemande} sousTitre="Quel est le motif du duplicata ?" onPrecedent={precedent}>
            <div className="grid grid-cols-2 gap-6 max-w-5xl mx-auto w-full">
              {MOTIFS.map(({ valeur, libelle, icone: Icone }) => (
                <button key={valeur} type="button"
                  onClick={() => { setSaisie((s) => ({ ...s, motif: valeur, motif_precision: valeur === 'autre' ? s.motif_precision : '' })); if (valeur === 'autre') { setChamp('motif_precision'); setEtape('precision') } else setEtape('civilite') }}
                  className={cn(gros, 'bg-white border-white active:border-[#055f2d] active:bg-green-50 p-8 flex items-center gap-5 min-h-[150px]')}>
                  <Icone className="w-12 h-12 shrink-0" style={{ color: VERT }} />
                  <span className="text-2xl font-bold">{libelle(saisie.service!)}</span>
                </button>
              ))}
            </div>
          </Ecran>
        )}

        {/* ── Précision obligatoire pour « Autre » ── */}
        {etape === 'precision' && (
          <Ecran titre={titreDemande} sousTitre="Veuillez préciser le motif" onPrecedent={precedent}>
            <div className="max-w-5xl mx-auto w-full">
              <ChampSaisie libelle="Précision du motif" nom="motif_precision" mode="adresse" max={255} actif
                valeur={saisie.motif_precision} onChange={(v) => modifier('motif_precision', v)} onFocus={() => {}}
                onValider={() => { const e = validerChamp('motif_precision'); if (e) setErreur(e); else { setErreur(null); setEtape('civilite') } }} />
            </div>
            <BoutonSuivant onClick={() => { const e = validerChamp('motif_precision'); if (e) setErreur(e); else { setErreur(null); setEtape('civilite') } }} />
          </Ecran>
        )}

        {/* ── Civilité ── */}
        {etape === 'civilite' && (
          <Ecran titre={titreDemande} sousTitre="Comment devons-nous vous appeler ?" onPrecedent={precedent}>
            <div className="grid grid-cols-2 gap-8 max-w-4xl mx-auto w-full">
              {([['monsieur', 'Monsieur', User], ['madame', 'Madame', UserRound]] as const).map(([v, l, Icone]) => (
                <button key={v} type="button" onClick={() => { setSaisie((s) => ({ ...s, civilite: v })); setChamp('nom'); setEtape('identite') }}
                  className={cn(gros, 'bg-white border-white active:border-[#055f2d] active:bg-green-50 p-10 flex flex-col items-center gap-4 min-h-[220px] justify-center')}>
                  <Icone className="w-16 h-16" style={{ color: VERT }} />
                  <span className="text-4xl font-bold">{l}</span>
                </button>
              ))}
            </div>
          </Ecran>
        )}

        {/* ── Identité ── */}
        {etape === 'identite' && (
          <Ecran titre="Vos informations" sousTitre={`Étape ${CHAMPS.findIndex((c) => c.cle === champ) + 1} sur ${CHAMPS.length}`} onPrecedent={precedent}>
            <div className="grid grid-cols-2 gap-4 max-w-5xl mx-auto w-full mb-6">
              {CHAMPS.map((c) => (
                <ChampSaisie key={c.cle} libelle={c.libelle} nom={c.cle} mode={c.mode} max={c.max} actif={champ === c.cle}
                  valeur={saisie[c.cle] as string} onChange={(v) => modifier(c.cle, v)} onFocus={() => setChamp(c.cle)}
                  onValider={suivantChamp} dernier={c.cle === 'adresse'} />
              ))}
            </div>
            <BoutonSuivant libelle={champ === 'adresse' ? 'Vérifier mes informations' : 'Suivant'} onClick={suivantChamp} />
          </Ecran>
        )}

        {/* ── Vérification ── */}
        {etape === 'verification' && (
          <Ecran titre="Vérifiez vos informations" sousTitre="Touchez « Confirmer » si tout est correct" onPrecedent={precedent}>
            <div className="max-w-3xl mx-auto w-full bg-white rounded-3xl shadow-lg p-10 text-2xl space-y-4">
              <Ligne libelle="Demande" valeur={titreDemande} />
              {saisie.type === 'duplicata' && saisie.motif && (
                <Ligne libelle="Motif" valeur={saisie.motif === 'autre' ? `Autre : ${saisie.motif_precision}` : MOTIFS.find((m) => m.valeur === saisie.motif)!.libelle(saisie.service!)} />
              )}
              <Ligne libelle="Nom" valeur={`${saisie.civilite === 'madame' ? 'Madame' : 'Monsieur'} ${saisie.prenom} ${saisie.nom.toUpperCase()}`} />
              <Ligne libelle="Téléphone" valeur={saisie.telephone} />
              <Ligne libelle="Adresse" valeur={saisie.adresse} />
            </div>
            <div className="flex justify-center gap-6 mt-8">
              <button type="button" onClick={() => { setChamp('nom'); setEtape('identite') }} className="px-10 py-6 rounded-2xl bg-white border-4 border-gray-300 text-2xl font-bold active:scale-95">Modifier</button>
              <button type="button" onClick={envoyer} className="px-14 py-6 rounded-2xl text-white text-2xl font-extrabold shadow-lg active:scale-95 flex items-center gap-3" style={{ background: VERT }}>
                <CheckCircle2 className="w-8 h-8" /> Confirmer
              </button>
            </div>
          </Ecran>
        )}

        {etape === 'envoi' && (
          <div className="flex-1 flex flex-col items-center justify-center gap-6">
            <Loader2 className="w-20 h-20 animate-spin" style={{ color: VERT }} />
            <p className="text-3xl font-semibold">Enregistrement en cours…</p>
          </div>
        )}

        {/* ── Confirmation (jamais de numéro ni de guichet non attribué) ── */}
        {etape === 'confirmation' && resultat && (
          <Final compteRebours={compteRebours} onTerminer={reinitialiser}>
            {resultat.statut === 'affectee' && resultat.guichet ? (
              <>
                <CheckCircle2 className="w-28 h-28 mx-auto text-green-600" />
                <p className="text-4xl font-extrabold" style={{ color: VERT }}>VOTRE DEMANDE A BIEN ÉTÉ ENREGISTRÉE.</p>
                <p className="text-3xl">Veuillez vous présenter au</p>
                <p className="text-8xl font-black" style={{ color: VERT }}>{libelleGuichet(resultat.guichet.numero)}</p>
                <p className="text-2xl text-gray-600">Un agent vous prendra en charge dans quelques instants.</p>
              </>
            ) : (
              <>
                <Clock className="w-28 h-28 mx-auto text-amber-500" />
                <p className="text-4xl font-extrabold" style={{ color: VERT }}>Votre demande a bien été enregistrée.</p>
                <p className="text-2xl text-gray-700">Tous nos guichets sont actuellement occupés ou indisponibles.</p>
                <p className="text-2xl text-gray-700">Veuillez patienter. Un agent vous sera automatiquement attribué dès qu&apos;un guichet sera disponible.</p>
                <p className="text-xl text-gray-500">Vous serez appelé(e) par votre nom.</p>
              </>
            )}
          </Final>
        )}

        {etape === 'information' && (
          <Final compteRebours={compteRebours} onTerminer={reinitialiser}>
            <Info className="w-28 h-28 mx-auto" style={{ color: VERT }} />
            <p className="text-4xl font-extrabold" style={{ color: VERT }}>Votre demande concerne un renseignement.</p>
            <p className="text-3xl">Veuillez vous présenter au</p>
            <p className="text-8xl font-black" style={{ color: VERT }}>{libelleGuichet(resultat?.guichet?.numero ?? 'G07')}</p>
          </Final>
        )}
      </main>

      <footer className="text-center text-sm text-gray-500 py-3">
        {config?.borne ? `${config.borne} · ` : ''}Aucun ticket n&apos;est délivré : vous serez appelé(e) par votre nom.
      </footer>
    </div>
  )
}

// ── Sous-composants ─────────────────────────────────────────────────────────

function Ecran({ titre, sousTitre, onPrecedent, children }: { titre: string; sousTitre: string; onPrecedent: () => void; children: React.ReactNode }) {
  return (
    <div className="flex-1 flex flex-col">
      <div className="flex items-center gap-6 mb-8">
        <button type="button" onClick={onPrecedent} className="flex items-center gap-2 px-6 py-4 rounded-2xl bg-white border-2 border-gray-200 text-xl font-semibold active:scale-95 shrink-0">
          <ArrowLeft className="w-7 h-7" /> Retour
        </button>
        <div>
          <p className="text-xl text-gray-500">{titre}</p>
          <h2 className="text-4xl font-extrabold" style={{ color: VERT }}>{sousTitre}</h2>
        </div>
      </div>
      {children}
    </div>
  )
}

/**
 * Champ de saisie standard : le toucher ouvre le clavier de l'appareil.
 * Aucune mémorisation par le navigateur (données personnelles d'usagers successifs).
 */
function ChampSaisie({ libelle, nom, mode, max, valeur, actif, dernier = false, onChange, onFocus, onValider }: {
  libelle: string; nom: string; mode: Mode; max: number; valeur: string; actif: boolean; dernier?: boolean
  onChange: (v: string) => void; onFocus: () => void; onValider: () => void
}) {
  const ref = useRef<HTMLInputElement>(null)
  useEffect(() => { if (actif && document.activeElement !== ref.current) ref.current?.focus() }, [actif])
  return (
    <label className={cn('block rounded-2xl border-4 bg-white px-6 py-4 mb-2 cursor-text', actif ? 'border-[#055f2d] shadow-lg' : 'border-gray-200')}>
      <span className="block text-base text-gray-500">{libelle}</span>
      <input
        ref={ref}
        name={`borne-${nom}`}
        type={mode === 'telephone' ? 'tel' : 'text'}
        inputMode={mode === 'telephone' ? 'tel' : 'text'}
        autoComplete="off"
        autoCorrect="off"
        autoCapitalize={mode === 'texte' ? 'words' : 'sentences'}
        spellCheck={false}
        enterKeyHint={dernier ? 'done' : 'next'}
        maxLength={max}
        value={valeur}
        placeholder="—"
        onChange={(e) => onChange(e.target.value)}
        onFocus={onFocus}
        onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); onValider() } }}
        className="w-full bg-transparent outline-none text-3xl font-bold min-h-[2.5rem] placeholder:text-gray-300"
      />
    </label>
  )
}

function BoutonSuivant({ onClick, libelle = 'Suivant' }: { onClick: () => void; libelle?: string }) {
  return (
    <div className="flex justify-center mt-6">
      <button type="button" onClick={onClick} className="px-16 py-5 rounded-2xl text-white text-2xl font-extrabold shadow-lg active:scale-95" style={{ background: VERT }}>
        {libelle}
      </button>
    </div>
  )
}

function Ligne({ libelle, valeur }: { libelle: string; valeur: string }) {
  return (
    <div className="flex gap-6 border-b border-gray-100 pb-3 last:border-0">
      <span className="w-48 text-gray-500 shrink-0">{libelle}</span>
      <span className="font-bold break-words">{valeur}</span>
    </div>
  )
}

function Final({ children, compteRebours, onTerminer }: { children: React.ReactNode; compteRebours: number | null; onTerminer: () => void }) {
  return (
    <div className="flex-1 flex flex-col items-center justify-center text-center gap-6">
      {children}
      <button type="button" onClick={onTerminer} className="mt-6 px-14 py-5 rounded-2xl text-white text-2xl font-bold active:scale-95" style={{ background: VERT }}>
        Terminer{compteRebours !== null && compteRebours > 0 ? ` (${compteRebours})` : ''}
      </button>
    </div>
  )
}
