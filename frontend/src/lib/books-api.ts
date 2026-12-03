export interface FiltresActifs {
  q: string;
  categorie: string;
  auteur: string;
  edition: string;
}

export interface LivreMembre {
  id: number;
  titre: string;
  resume?: string | null;
  couvertureUrl?: string | null;
  isbn?: string | null;
  anneeParution?: number | null;
  notePerso?: string | null;
  statut?: "own";
  auteur: {
    id?: number | null;
    slug?: string | null;
    nomComplet?: string | null;
  };
  categorie: {
    id?: number | null;
    slug?: string | null;
    libelle?: string | null;
  };
  edition?: {
    id?: number | null;
    slug?: string | null;
    nom?: string | null;
  } | null;
}

export interface LivreNonPossede {
  id: number | string;
  titre: string;
  anneeParution?: number | null;
  isbn?: string | null;
  couvertureUrl?: string | null;
  source?: string | null;
  statut?: "no-own";
  auteur: {
    id?: number | null;
    slug?: string | null;
    nomComplet?: string | null;
  };
}

export interface ReponseLivresMembre {
  livres: LivreMembre[];
  livresNonPossedes: LivreNonPossede[];
}

export interface NouveauLivrePayload {
  titre: string;
  auteurSlug?: string;
  auteurNom?: string;
  categorieSlug?: string;
  categorieLibelle?: string;
  editionSlug?: string;
  editionNom?: string;
  isbn?: string;
  anneeParution?: number | null;
  couvertureUrl?: string;
  resume?: string;
  notePerso?: string;
}

export interface LivreSuggestionIa {
  titre?: string | null;
  auteurNom?: string | null;
  categorieLibelle?: string | null;
  editionNom?: string | null;
  anneeParution?: number | null;
  isbn?: string | null;
  couvertureUrl?: string | null;
  resume?: string | null;
}

export interface NouveauLivrePayload {
  titre: string;
  auteurSlug?: string;
  auteurNom?: string;
  categorieSlug?: string;
  categorieLibelle?: string;
  editionSlug?: string;
  editionNom?: string;
  isbn?: string;
  anneeParution?: number | null;
  couvertureUrl?: string;
  resume?: string;
  notePerso?: string;
  photoCouvertureBase64?: string;
  photoCouvertureMimeType?: string;
}

const API_BASE_URL = (import.meta.env.VITE_API_URL ?? "").replace(/\/+$/, "");

export async function fetchLivresMembre(
  slug: string,
  filtres: FiltresActifs = { q: "", categorie: "", auteur: "", edition: "" },
): Promise<ReponseLivresMembre> {
  const params = new URLSearchParams();

  if (filtres.q.trim()) params.set("q", filtres.q.trim());
  if (filtres.categorie) params.set("categorie", filtres.categorie);
  if (filtres.auteur) params.set("auteur", filtres.auteur);
  if (filtres.edition) params.set("edition", filtres.edition);

  const queryString = params.toString();
  const url = `${API_BASE_URL}/api/membres/${encodeURIComponent(slug)}/livres${queryString ? `?${queryString}` : ""}`;

  const response = await fetch(url);
  if (!response.ok) {
    throw new Error(`Erreur API livres (${response.status})`);
  }

  const data = (await response.json()) as
    | Partial<ReponseLivresMembre>
    | LivreMembre[];

  if (Array.isArray(data)) {
    return { livres: data, livresNonPossedes: [] };
  }

  return {
    livres: Array.isArray(data.livres) ? data.livres : [],
    livresNonPossedes: Array.isArray(data.livresNonPossedes)
      ? data.livresNonPossedes
      : [],
  };
}

export async function ajouterLivreDepuisExterne(
  membreSlug: string,
  externeId: number | string,
): Promise<LivreMembre> {
  const numericId =
    typeof externeId === "number" ? externeId : Number(externeId);

  if (!Number.isFinite(numericId) || numericId <= 0) {
    throw new Error("Identifiant de livre externe invalide.");
  }

  const response = await fetch(
    `${API_BASE_URL}/api/membres/${encodeURIComponent(membreSlug)}/livres/depuis-externe`,
    {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
      },
      body: JSON.stringify({ externeId: numericId }),
    },
  );

  const data = (await response.json().catch(() => ({}))) as {
    error?: string;
    livre?: LivreMembre;
  };

  if (!response.ok || !data.livre) {
    throw new Error(
      typeof data?.error === "string"
        ? data.error
        : "Impossible d'ajouter ce livre à la bibliothèque.",
    );
  }

  return data.livre;
}

export async function creerLivreMembre(
  membreSlug: string,
  payload: NouveauLivrePayload,
): Promise<LivreMembre> {
  const response = await fetch(
    `${API_BASE_URL}/api/membres/${encodeURIComponent(membreSlug)}/livres`,
    {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
      },
      body: JSON.stringify(payload),
    },
  );

  const data = (await response.json().catch(() => ({}))) as {
    error?: string;
    livre?: LivreMembre;
  };

  if (!response.ok || !data.livre) {
    throw new Error(
      typeof data?.error === "string"
        ? data.error
        : "Impossible d'enregistrer ce livre.",
    );
  }

  return data.livre;
}

export async function modifierLivreMembre(
  membreSlug: string,
  livreId: number,
  payload: Partial<NouveauLivrePayload>,
): Promise<LivreMembre> {
  const response = await fetch(
    `${API_BASE_URL}/api/membres/${encodeURIComponent(membreSlug)}/livres/${livreId}`,
    {
      method: "PATCH",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
      },
      body: JSON.stringify(payload),
    },
  );

  const data = (await response.json().catch(() => ({}))) as {
    error?: string;
    livre?: LivreMembre;
  };

  if (!response.ok || !data.livre) {
    throw new Error(
      typeof data?.error === "string"
        ? data.error
        : "Impossible de modifier ce livre.",
    );
  }

  return data.livre;
}

export async function identifierLivreParIa(
  membreSlug: string,
  input: {
    isbn?: string;
    imageBase64?: string;
    imageMimeType?: string;
  },
): Promise<LivreSuggestionIa> {
  const response = await fetch(
    `${API_BASE_URL}/api/membres/${encodeURIComponent(membreSlug)}/livres/identifier-ia`,
    {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
      },
      body: JSON.stringify(input),
    },
  );

  const data = (await response.json().catch(() => ({}))) as {
    error?: string;
    suggestion?: LivreSuggestionIa;
  };

  if (!response.ok || !data.suggestion) {
    throw new Error(
      typeof data?.error === "string"
        ? data.error
        : "Impossible d'identifier ce livre avec l'IA.",
    );
  }

  return data.suggestion;
}