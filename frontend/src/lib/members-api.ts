export interface Membre {
  id: number;
  prenom: string;
  slug: string;
  couleurBadge: string;
  avatarIcone: string;
  ordreAffichage: number;
  nbLivres: number;
}

const API_BASE_URL = "http://127.0.0.1:8000";

export async function fetchMembres(): Promise<Membre[]> {
  const response = await fetch(`${API_BASE_URL}/api/membres`);
  if (!response.ok) {
    throw new Error(`Erreur API membres (${response.status})`);
  }
  const data = (await response.json()) as { membres: Membre[] };
  return data.membres;
}