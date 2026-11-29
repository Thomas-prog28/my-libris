import { useEffect, useState } from "react";
import { ChevronLeft } from "lucide-react";
import { fetchMembres, type Membre } from "./lib/members-api";
import { cn } from "./lib/utils";

function getInitial(name: string): string {
  return name.trim().charAt(0).toUpperCase() || "?";
}

export function App() {
  const [membres, setMembres] = useState<Membre[]>([]);
  const [activeSlug, setActiveSlug] = useState<string | null>(null);
  const [openSwitcher, setOpenSwitcher] = useState(false);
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
        setError(err instanceof Error ? err.message : "Erreur de chargement");
      });
  }, []);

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
              onPointerEnter={() => otherMembres.length > 0 && setOpenSwitcher(true)}
              onPointerLeave={() => setOpenSwitcher(false)}
              className="relative inline-flex items-center justify-end"
            >
              {otherMembres.length > 0 && (
                <div
                  className={cn(
                    "grid transition-[grid-template-columns,opacity,transform] duration-700 ease-[cubic-bezier(0.22,1,0.36,1)]",
                    openSwitcher
                      ? "grid-cols-[1fr] translate-x-0 opacity-100 delay-100"
                      : "pointer-events-none grid-cols-[0fr] translate-x-4 opacity-0 delay-0",
                  )}
                >
                  <div className="min-w-0 overflow-hidden pr-1.5">
                    <div className="user-slide-tray flex items-center gap-1 rounded-full border border-on-hero/35 px-1.5 py-1 shadow-sm backdrop-blur-md">
                      {otherMembres.map((membre) => (
                        <button
                          key={membre.id}
                          type="button"
                          onClick={() => {
                            setActiveSlug(membre.slug);
                            setOpenSwitcher(false);
                          }}
                          className="inline-flex cursor-pointer items-center gap-1.5 rounded-full px-3 py-1 text-xs font-medium text-foreground/90 transition-colors hover:bg-card hover:text-primary"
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

              <button
                type="button"
                onClick={() => setOpenSwitcher((prev) => !prev)}
                className="inline-flex cursor-pointer items-center gap-2 rounded-full border border-on-hero/45 bg-card/95 py-1.5 pl-1.5 pr-3.5 text-sm font-semibold text-foreground shadow-sm backdrop-blur-md transition hover:bg-card"
              >
                <span className="flex h-6 w-6 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground">
                  {getInitial(activeMembre.prenom)}
                </span>
                <span>{activeMembre.prenom}</span>
                {otherMembres.length > 0 && (
                  <ChevronLeft
                    className={cn(
                      "h-3.5 w-3.5 text-muted-foreground transition-transform duration-300",
                      openSwitcher && "-translate-x-0.5 text-primary",
                    )}
                  />
                )}
              </button>
            </nav>
          )}
        </div>
      </header>

      <main className="mx-auto max-w-5xl px-6 py-8">
        {error && (
          <p className="rounded-lg border border-destructive/40 bg-destructive/10 px-4 py-3 text-sm text-destructive">
            {error} — vérifie que le serveur Symfony tourne bien sur http://127.0.0.1:8000 et que CORS est configuré.
          </p>
        )}

        {activeMembre && (
          <div className="rounded-xl border bg-card p-6 shadow-sm">
            <p className="text-sm text-muted-foreground">Membre actif</p>
            <p className="mt-1 text-xl font-semibold">{activeMembre.prenom}</p>
            <p className="mt-2 text-sm text-muted-foreground">
              {activeMembre.nbLivres} livre(s) enregistré(s) en base
            </p>
          </div>
        )}
      </main>
    </div>
  );
}

export default App;