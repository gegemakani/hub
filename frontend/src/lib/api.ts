import axios, {
  type AxiosInstance,
  type AxiosResponse,
  type InternalAxiosRequestConfig,
} from "axios";
import { useAuthStore } from "@/store/authStore";

// ────────────────────────────────────────────────────────────────────────────
// Instance Axios
// ────────────────────────────────────────────────────────────────────────────

const api: AxiosInstance = axios.create({
  baseURL: "",
  headers: {
    "Content-Type": "application/json",
    Accept: "application/json",
  },
  timeout: 30_000,
  // V1.2 — authentification SPA par cookie de session HttpOnly (Sanctum) :
  // aucun jeton n'est stocké ni envoyé par le JavaScript.
  withCredentials: true,
  // Recopie le cookie XSRF-TOKEN dans l'en-tête X-XSRF-TOKEN (protection CSRF)
  withXSRFToken: true,
  xsrfCookieName: "XSRF-TOKEN",
  xsrfHeaderName: "X-XSRF-TOKEN",
});

/** Initialise le cookie CSRF de Sanctum (requis avant la connexion). */
export function initialiserCsrf() {
  return api.get("/sanctum/csrf-cookie");
}

type ConfigAvecRelance = InternalAxiosRequestConfig & { _relanceCsrf?: boolean };

// ── Intercepteur réponse : 419 (CSRF expiré) relancé une fois, 401 centralisé
api.interceptors.response.use(
  (response: AxiosResponse) => response,
  async (error) => {
    const config = error.config as ConfigAvecRelance | undefined;
    if (error.response?.status === 419 && config && !config._relanceCsrf) {
      config._relanceCsrf = true;
      await initialiserCsrf();
      return api.request(config);
    }

    const isLoginRoute = error.config?.url?.includes('/api/auth/login')
    if (error.response?.status === 401 && !isLoginRoute) {
      useAuthStore.getState().clearAuth();
      // Redirection vers /login si on est côté client
      if (typeof window !== "undefined") {
        window.location.replace("/login");
      }
    }
    return Promise.reject(error);
  },
);

export default api;

// ────────────────────────────────────────────────────────────────────────────
// Helpers typés — chaque endpoint exposé comme fonction nommée
// ────────────────────────────────────────────────────────────────────────────

import type {
  AuthResponse,
  Dossier,
  DossierFilters,
  PaginatedResponse,
  StoreDossierPayload,
  Usager,
  StoreUsagerPayload,
  UpdateUsagerPayload,
  ValidateDossierPayload,
  RemisePayload,
  Guichet,
  Utilisateur,
  StoreUtilisateurPayload,
  UpdateUtilisateurPayload,
  DoublonsResponse,
  GuichetAdmin,
  StatFiltres,
  StatistiquesResponse,
  JournalEntree,
} from "@/types";

// ── Auth ──────────────────────────────────────────────────────────────────

export const authApi = {
  login: async (email: string, password: string) => {
    await initialiserCsrf();
    return api.post<AuthResponse>("/api/auth/login", { email, password });
  },

  logout: () => api.post("/api/auth/logout"),

  me: () => api.get("/api/auth/me"),
};

// ── Guichets ──────────────────────────────────────────────────────────────

export const guichetsApi = {
  list: () => api.get<{ data: Guichet[] }>("/api/guichets"),
};

// ── Usagers ───────────────────────────────────────────────────────────────

export const usagersApi = {
  list: (params?: Record<string, unknown>) =>
    api.get<PaginatedResponse<Usager>>("/api/usagers", { params }),

  get: (id: number) => api.get<{ data: Usager }>(`/api/usagers/${id}`),

  create: (payload: StoreUsagerPayload) =>
    api.post<{ message: string; data: Usager }>("/api/usagers", payload),

  update: (id: number, payload: UpdateUsagerPayload) =>
    api.put<{ message: string; data: Usager }>(`/api/usagers/${id}`, payload),
};

// ── Dossiers ──────────────────────────────────────────────────────────────

export const dossiersApi = {
  list: (params?: DossierFilters) =>
    api.get<PaginatedResponse<Dossier>>("/api/dossiers", {
      params: params as Record<string, unknown>,
    }),

  get: (id: number) => api.get<{ data: Dossier }>(`/api/dossiers/${id}`),

  create: (payload: StoreDossierPayload) =>
    api.post<{ message: string; data: Dossier }>("/api/dossiers", payload),

  valider: (id: number, payload: ValidateDossierPayload) =>
    api.post<{ message: string; data: unknown }>(
      `/api/dossiers/${id}/valider`,
      payload,
    ),

  remise: (id: number, payload: RemisePayload) =>
    api.post<{ message: string; data: unknown }>(
      `/api/dossiers/${id}/remise`,
      payload,
    ),

  reouverture: (id: number, formData: FormData) =>
    api.post<{ message: string }>(`/api/dossiers/${id}/reouverture`, formData, {
      headers: { "Content-Type": "multipart/form-data" },
    }),

  appeler: (id: number, guichetId?: number) =>
    api.post<{ message: string; temps_reel?: boolean }>(
      `/api/dossiers/${id}/appeler`,
      guichetId ? { guichet_id: guichetId } : {},
    ),

  /** V1.1 — doublons de permis (numéro + catégorie + département), historique complet */
  doublons: (id: number) =>
    api.get<DoublonsResponse>(`/api/dossiers/${id}/doublons`),

  /** Télécharge le PDF — renvoie un Blob */
  pdf: async (id: number, numeroDossier: string) => {
    const response = await api.get(`/api/dossiers/${id}/pdf`, {
      responseType: "blob",
    });
    const url = window.URL.createObjectURL(new Blob([response.data]));
    const link = document.createElement("a");
    link.href = url;
    link.download = `DGTT-${numeroDossier}.pdf`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.URL.revokeObjectURL(url);
  },
};

// ── Admin : gestion des utilisateurs ─────────────────────────────────────

export const adminApi = {
  list: (params?: Record<string, unknown>) =>
    api.get<PaginatedResponse<Utilisateur>>("/api/admin/utilisateurs", {
      params,
    }),

  create: (payload: StoreUtilisateurPayload) =>
    api.post<{ message: string; data: Utilisateur }>(
      "/api/admin/utilisateurs",
      payload,
    ),

  update: (id: number, payload: UpdateUtilisateurPayload) =>
    api.put<{ message: string; data: Utilisateur }>(
      `/api/admin/utilisateurs/${id}`,
      payload,
    ),

  destroy: (id: number) =>
    api.delete<{ message: string }>(`/api/admin/utilisateurs/${id}`),
};

// ── File d'appel persistante (V1.1) ──────────────────────────────────────

export const fileAppelApi = {
  list: (params?: { search?: string; page?: number; per_page?: number }) =>
    api.get<PaginatedResponse<Dossier>>("/api/file-appel", { params }),
};

// ── Admin : guichets (V1.1) ──────────────────────────────────────────────

export const adminGuichetsApi = {
  list: () => api.get<{ data: GuichetAdmin[] }>("/api/admin/guichets"),

  create: (payload: { numero: string; libelle: string; actif?: boolean }) =>
    api.post<{ message: string; data: Guichet }>("/api/admin/guichets", payload),

  update: (id: number, payload: Partial<{ numero: string; libelle: string; actif: boolean }>) =>
    api.put<{ message: string; data: Guichet }>(`/api/admin/guichets/${id}`, payload),
};

// ── Admin : statistiques & BI (V1.1) ─────────────────────────────────────

/** Supprime les filtres vides avant envoi */
function nettoyerFiltres(f: StatFiltres): Record<string, string | number> {
  return Object.fromEntries(
    Object.entries(f).filter(([, v]) => v !== '' && v !== undefined && v !== null),
  ) as Record<string, string | number>;
}

export const statistiquesApi = {
  get: (filtres: StatFiltres) =>
    api.get<StatistiquesResponse>("/api/admin/statistiques", { params: nettoyerFiltres(filtres) }),

  /** Télécharge l'export Excel ou PDF */
  exporter: async (filtres: StatFiltres, format: 'xlsx' | 'pdf') => {
    const response = await api.get("/api/admin/statistiques/export", {
      params: { ...nettoyerFiltres(filtres), format },
      responseType: "blob",
      timeout: 120_000,
    });
    const horodatage = new Date().toISOString().slice(0, 16).replace(/[-:T]/g, '');
    const url = window.URL.createObjectURL(new Blob([response.data]));
    const link = document.createElement("a");
    link.href = url;
    link.download = `DGTT-statistiques-${horodatage}.${format}`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.URL.revokeObjectURL(url);
  },
};

// ── Admin : journal d'audit (V1.1) ───────────────────────────────────────

export const journalApi = {
  list: (params?: { page?: number; action?: string; date_debut?: string; date_fin?: string }) =>
    api.get<PaginatedResponse<JournalEntree>>("/api/admin/journal", { params }),
};
