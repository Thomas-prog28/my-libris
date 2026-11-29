import { useEffect, useState } from "react";
import { ChevronLeft, ChevronDown, RotateCcw, Search } from "lucide-react";
import { BookCard } from "./components/BookCard";
import { fetchLivresMembre, type LivreMembre } from "./lib/books-api";
import { fetchMembres, type Membre } from "./lib/members-api";
import { cn } from "./lib/utils";

function getInitial(name: string): string {
  return name.trim().charAt(0).toUpperCase() || "?";
}

export function App() {
  const [membres, setMembres] = useState<Membre[]>([]);
  const [activeSlug, setActiveSlug] = useState<string | null>(null);
  const [openSwitcher, setOpenSwitcher] = useState(false);
  const [livres, setLivres] = useState<LivreMembre[]>([]);
  const [loadingLivres, setLoadingLivres] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    fetchMembres()
      .then((liste) => {
        setMembres(liste);
        if (liste.length > 0) {
          setActiveSlug(liste[0].slug);
        }
      })
      .catch((err: unknown) => {
        setError(err instanceof Error ? err.message : "Erreur de chargement des membres");
      });
  }, []);

  useEffect(() => {
    if (!activeSlug) return;

    setLoadingLivres(true);
    setError(null);

    fetchLivresMembre(activeSlug)
      .then((listeLivres) => {
        setLivres(listeLivres);
      })
      .catch((err: unknown) => {
        setError(err instanceof Error ? err.message : "Erreur de chargement des livres");
      })
      .finally(() => {
        setLoadingLivres(false);
      });
  }, [activeSlug]);

  const activeMembre = membres.find((m) => m.slug === activeSlug) ?? membres[0] ?? null;
  const otherMembres = activeMembre ? membres.filter((m) => m.slug !== activeMembre.slug) : [];

  return (
    <div className="min-h-screen bg-background text-foreground">
      <header className="hero-band px-6 py-8 text-on-hero">
        <div className="mx-auto flex max-w-5xl items-center justify-between gap-4">
          <div>
            <p className="text-xs font-medium uppercase tracking-wider text-on-hero-muted">
              Bibliothèque familiale
            </p>
            <h1 className="text-2xl font-bold tracking-tight">My-libris</h1>
          </div>

          {activeMembre && (
            <nav
              aria-label="Changer de membre"
              onMouseEnter={() => {
                if (window.matchMedia("(hover: hover)").matches && otherMembres.length > 0) {
                  setOpenSwitcher(true);
                }
              }}
              onMouseLeave={() => {
                if (window.matchMedia("(hover: hover)").matches) {
                  setOpenSwitcher(false);
                }
              }}
              className="relative z-50 inline-flex items-center justify-end"
            >
              <button
                type="button"
                aria-expanded={openSwitcher}
                onClick={() => setOpenSwitcher((prev) => !prev)}
                className="inline-flex cursor-pointer items-center gap-2 rounded-full border border-on-hero/45 bg-card py-1.5 pl-1.5 pr-3.5 text-sm font-semibold text-foreground shadow-sm transition hover:bg-card/95 sm:order-2"
              >
                <span className="flex h-6 w-6 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground">
                  {getInitial(activeMembre.prenom)}
                </span>
                <span>{activeMembre.prenom}</span>
                {otherMembres.length > 0 && (
                  <>
                    <ChevronDown
                      className={cn(
                        "h-3.5 w-3.5 text-muted-foreground transition-transform duration-300 sm:hidden",
                        openSwitcher && "rotate-180 text-primary",
                      )}
                    />
                    <ChevronLeft
                      className={cn(
                        "hidden h-3.5 w-3.5 text-muted-foreground transition-transform duration-300 sm:block",
                        openSwitcher && "-translate-x-0.5 text-primary",
                      )}
                    />
                  </>
                )}
              </button>

              {otherMembres.length > 0 && (
                <div
                  className={cn(
                    "absolute right-0 top-full z-50 mt-2 w-max min-w-full origin-top-right transition-all duration-300 ease-out sm:static sm:order-1 sm:mt-0 sm:w-auto sm:min-w-0 sm:origin-right sm:grid sm:transition-[grid-template-columns,opacity,transform] sm:duration-500",
                    openSwitcher
                      ? "translate-y-0 scale-100 opacity-100 sm:delay-100 sm:grid-cols-[1fr] sm:translate-x-0 sm:scale-100"
                      : "pointer-events-none -translate-y-1 scale-95 opacity-0 sm:delay-0 sm:grid-cols-[0fr] sm:translate-x-4 sm:translate-y-0 sm:scale-100",
                  )}
                >
                  <div className="sm:min-w-0 sm:overflow-hidden sm:pr-1.5">
                    <div className="user-slide-tray flex flex-col gap-1 rounded-2xl border border-border bg-card p-1.5 shadow-xl sm:flex-row sm:items-center sm:rounded-full sm:border-on-hero/35 sm:bg-transparent sm:py-1 sm:shadow-sm sm:backdrop-blur-md">
                      {otherMembres.map((membre) => (
                        <button
                          key={membre.id}
                          type="button"
                          onClick={() => {
                            setActiveSlug(membre.slug);
                            setOpenSwitcher(false);
                          }}
                          className="inline-flex cursor-pointer items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-medium text-foreground transition-colors hover:bg-muted hover:text-primary sm:py-1"
                        >
                          <span className="flex h-4 w-4 items-center justify-center rounded-full bg-bookmark-soft text-[10px] font-semibold text-pop">
                            {getInitial(membre.prenom)}
                          </span>
                          <span>{membre.prenom}</span>
                        </button>
                      ))}
                    </div>
                  </div>
                </div>
              )}
            </nav>
          )}
        </div>
      </header>

      <main className="mx-auto max-w-5xl px-6 py-8">
        {error && (
          <p className="mb-6 rounded-lg border border-destructive/40 bg-destructive/10 px-4 py-3 text-sm text-destructive">
            {error}
          </p>
        )}

        {activeMembre && (
          <section aria-labelledby="collection-heading">
            <div className="mb-6 flex flex-wrap items-baseline justify-between gap-2">
              <h2 id="collection-heading" className="text-2xl font-bold tracking-tight">
                Bibliothèque de {activeMembre.prenom}
              </h2>
              <p className="text-sm text-muted-foreground">
                {loadingLivres
                  ? "Chargement des livres..."
                  : `${livres.length} livre${livres.length > 1 ? "s" : ""}`}
              </p>
            </div>

            {!loadingLivres && livres.length === 0 ? (
              <div className="rounded-xl border border-dashed bg-card/60 p-10 text-center text-sm text-muted-foreground">
                Aucun livre enregistré dans la bibliothèque de {activeMembre.prenom} pour le moment.
              </div>
            ) : (
              <div className="grid gap-4 md:grid-cols-2">
                {livres.map((livre, index) => (
                  <BookCard
                    key={livre.id}
                    index={index}
                    title={livre.titre}
                    author={livre.auteur.nomComplet ?? "Auteur inconnu"}
                    category={livre.categorie.libelle ?? "Sans catégorie"}
                    edition={livre.edition?.nom ?? "Édition non précisée"}
                    summary={livre.resume ?? "Aucun résumé disponible pour cet ouvrage."}
                    coverUrl={livre.couvertureUrl}
                    variant="owned"
                  />
                ))}
              </div>
            )}
          </section>
        )}
      </main>
    </div>
  );
}

export default App;