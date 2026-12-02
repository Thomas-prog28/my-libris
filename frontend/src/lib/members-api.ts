export interface Membre {
  id: number;
  prenom: string;
  slug: string;
  couleurBadge: string;
  avatarIcone: string;
  ordreAffichage: number;
  nbLivres: number;
}

const ACTIVE_MEMBER_STORAGE_KEY = "my_libris:active_member_slug";

export function getStoredMemberSlug(): string | null {
  try {
    return window.localStorage.getItem(ACTIVE_MEMBER_STORAGE_KEY);
  } catch {
    return null;
  }
}

export function setStoredMemberSlug(slug: string | null): void {
  try {
    if (slug) {
      window.localStorage.setItem(ACTIVE_MEMBER_STORAGE_KEY, slug);
    } else {
      window.localStorage.removeItem(ACTIVE_MEMBER_STORAGE_KEY);
    }
  } catch {
    // Ignore les erreurs d'accès au localStorage
  }
}

const API_BASE_URL = (import.meta.env.VITE_API_URL ?? "").replace(/\/+$/, "");

export async function fetchMembres(): Promise<Membre[]> {
  const response = await fetch(`${API_BASE_URL}/api/membres`);
  if (!response.ok) {
    throw new Error(`Erreur API membres (${response.status})`);
  }
  const data = (await response.json()) as { membres: Membre[] };
  return data.membres;
}