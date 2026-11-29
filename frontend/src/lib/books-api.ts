export interface LivreMembre {
    id: number;
    titre: string;
    resume: string | null;
    couvertureUrl: string | null;
    isbn: string | null;
    anneeParution: number | null;
    notePerso: number | null;
    dateAjout: string | null;
    auteur: {
        id: number | null;
        nomComplet: string | null;
        slug: string | null;
    };
    categorie: {
        id: number | null;
        libelle: string | null;
        slug: string | null;
    };
    edition: {
        id: number | null;
        nom: string | null;
        slug: string | null;
    } | null;
}

export interface LivresMembreResponse {
    membre: {
        id: number;
        prenom: string;
        slug: string;
        couleurBadge: string;
        avatarIcone: string;
    };
    livres: LivreMembre[];
}

const API_BASE_URL = "http://127.0.0.1:8000";

export async function fetchLivresMembre(slug: string): Promise<LivreMembre[]> {
    const response = await fetch(
        `${API_BASE_URL}/api/membres/${encodeURIComponent(slug)}/livres`,
    );
    if (!response.ok) {
        throw new Error(`Erreur API livres (${response.status})`);
    }
    const data = (await response.json()) as LivresMembreResponse;
    return data.livres;
}