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
  notePerso?: string | null;
  auteur: {
    slug?: string | null;
    nomComplet?: string | null;
  };
  categorie: {
    slug?: string | null;
    libelle?: string | null;
  };
  edition?: {
    slug?: string | null;
    nom?: string | null;
  } | null;
}

const API_BASE_URL = "http://127.0.0.1:8000";

export async function fetchLivresMembre(
  slug: string,
  filtres: FiltresActifs = { q: "", categorie: "", auteur: "", edition: "" },
): Promise<LivreMembre[]> {
  const params = new URLSearchParams();

  if (filtres.q.trim()) params.set("q", filtres.q.trim());
  if (filtres.categorie) params.set("categorie", filtres.categorie);
  if (filtres.auteur) params.set("auteur", filtres.auteur);
  if (filtres.edition) params.set("edition", filtres.edition);

  const queryString = params.toString();
  const url = `${API_BASE_URL}/api/membres/${encodeURIComponent(slug)}/livres${
    queryString ? `?${queryString}` : ""
  }`;

  const response = await fetch(url);
  if (!response.ok) {
    throw new Error(`Erreur API livres (${response.status})`);
  }

  const data = (await response.json()) as { livres?: LivreMembre[] } | LivreMembre[];
  return Array.isArray(data) ? data : (data.livres ?? []);
}