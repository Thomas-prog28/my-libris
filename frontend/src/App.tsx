import { useEffect, useMemo, useRef, useState, type TouchEvent, type WheelEvent } from "react";
import { ArrowRight, ChevronDown, ChevronLeft, RotateCcw, Search, Users } from "lucide-react";
import { BookCard } from "./components/BookCard";
import {
  fetchLivresMembre,
  type FiltresActifs,
  type LivreMembre,
} from "./lib/books-api";
import {
  fetchMembres,
  getStoredMemberSlug,
  setStoredMemberSlug,
  type Membre,
} from "./lib/members-api";
import { cn } from "./lib/utils";

const FILTRES_VIDES: FiltresActifs = {
  q: "",
  categorie: "",
  auteur: "",
  edition: "",
};

function getInitial(name: string): string {
  return name.trim().charAt(0).toUpperCase() || "?";
}

function getCapsuleOpacityClass(distanceFromFocus: number): string {
  if (distanceFromFocus === 0) return "opacity-100 scale-100";
  if (distanceFromFocus === 1) return "opacity-45 scale-[0.97] hover:opacity-85";
  return "opacity-20 scale-[0.94] hover:opacity-80";
}

interface MemberCapsulePickerProps {
  membres: Membre[];
  onSelectMembre: (slug: string) => void;
}

function MemberCapsulePicker({ membres, onSelectMembre }: MemberCapsulePickerProps) {
  const visibleMembres = membres.slice(0, 3);
  const [focusIndex, setFocusIndex] = useState(0);
  const wheelLockRef = useRef(0);
  const touchStartYRef = useRef<number | null>(null);

  const stepIndex = (delta: number) => {
    if (visibleMembres.length <= 1) return;
    setFocusIndex((prev) => {
      const next = prev + delta;
      if (next < 0) return 0;
      if (next >= visibleMembres.length) return visibleMembres.length - 1;
      return next;
    });
  };

  const handleWheel = (e: WheelEvent<HTMLDivElement>) => {
    if (visibleMembres.length <= 1) return;
    e.preventDefault();

    const now = Date.now();
    if (now - wheelLockRef.current < 160) return;
    if (Math.abs(e.deltaY) < 8) return;

    wheelLockRef.current = now;
    stepIndex(e.deltaY > 0 ? 1 : -1);
  };

  const handleTouchStart = (e: TouchEvent<HTMLDivElement>) => {
    touchStartYRef.current = e.touches[0]?.clientY ?? null;
  };

  const handleTouchMove = (e: TouchEvent<HTMLDivElement>) => {
    if (touchStartYRef.current === null || visibleMembres.length <= 1) return;
    const currentY = e.touches[0]?.clientY;
    if (currentY === undefined) return;

    const diff = touchStartYRef.current - currentY;
    if (Math.abs(diff) > 36) {
      stepIndex(diff > 0 ? 1 : -1);
      touchStartYRef.current = currentY;
    }
  };

  const handleTouchEnd = () => {
    touchStartYRef.current = null;
  };

  if (visibleMembres.length === 0) {
    return (
      <p className="text-center text-sm text-muted-foreground">
        Aucun profil disponible en base.
      </p>
    );
  }

  return (
    <div
      onWheel={handleWheel}
      onTouchStart={handleTouchStart}
      onTouchMove={handleTouchMove}
      onTouchEnd={handleTouchEnd}
      role="listbox"
      aria-label="Choisir un profil utilisateur"
      className="mx-auto flex w-full max-w-sm select-none flex-col gap-3.5 py-2"
    >
      {visibleMembres.map((membre, index) => {
        const distance = Math.abs(index - focusIndex);
        const isFocused = index === focusIndex;

        return (
          <button
            key={membre.id}
            type="button"
            role="option"
            aria-selected={isFocused}
            onMouseEnter={() => setFocusIndex(index)}
            onClick={() => onSelectMembre(membre.slug)}
            className={cn(
              "group flex w-full cursor-pointer items-center justify-between gap-3 rounded-full border px-4 py-3 text-left shadow-sm transition-all duration-300 ease-out",
              isFocused
                ? "border-primary bg-card text-foreground shadow-md ring-2 ring-primary/20"
                : "border-border/80 bg-card/90 text-foreground/85",
              getCapsuleOpacityClass(distance),
            )}
          >
            <span className="flex min-w-0 items-center gap-3">
              <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-bold text-primary-foreground">
                {getInitial(membre.prenom)}
              </span>
              <span className="truncate font-serif text-lg font-semibold">
                {membre.prenom}
              </span>
            </span>

            <span className="inline-flex shrink-0 items-center gap-1 text-xs font-medium text-primary">
              {isFocused && <span className="hidden sm:inline">Sélectionné</span>}
              <ArrowRight className="h-4 w-4 transition-transform duration-200 group-hover:translate-x-0.5" />
            </span>
          </button>
        );
      })}
    </div>
  );
}

export function App() {
  const [membres, setMembres] = useState<Membre[]>([]);
  const [loadingMembres, setLoadingMembres] = useState(true);
  const [activeSlug, setActiveSlug] = useState<string | null>(() => getStoredMemberSlug());
  const [screen, setScreen] = useState<"home" | "library">(() =>
    getStoredMemberSlug() ? "library" : "home",
  );
  const [openSwitcher, setOpenSwitcher] = useState(false);

  const [isMobile, setIsMobile] = useState(() =>
    typeof window !== "undefined" ? window.innerWidth < 640 : false,
  );

  const [allLivres, setAllLivres] = useState<LivreMembre[]>([]);
  const [livres, setLivres] = useState<LivreMembre[]>([]);
  const [filtres, setFiltres] = useState<FiltresActifs>(FILTRES_VIDES);

  const [loadingLivres, setLoadingLivres] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    const onResize = () => setIsMobile(window.innerWidth < 640);
    window.addEventListener("resize", onResize);
    return () => window.removeEventListener("resize", onResize);
  }, []);

  useEffect(() => {
    setLoadingMembres(true);
    fetchMembres()
      .then((liste) => {
        setMembres(liste);
        const stored = getStoredMemberSlug();
        const exists = stored && liste.some((m) => m.slug === stored);

        if (exists) {
          setActiveSlug(stored);
          setScreen("library");
        } else {
          setStoredMemberSlug(null);
          setActiveSlug(null);
          setScreen("home");
        }
      })
      .catch((err: unknown) => {
        setError(err instanceof Error ? err.message : "Erreur de chargement des membres");
      })
      .finally(() => {
        setLoadingMembres(false);
      });
  }, []);

  const selectMember = (slug: string) => {
    setStoredMemberSlug(slug);
    setActiveSlug(slug);
    setOpenSwitcher(false);
    setScreen("library");
  };

  useEffect(() => {
    if (screen !== "library" || !activeSlug) return;

    setFiltres(FILTRES_VIDES);
    fetchLivresMembre(activeSlug)
      .then((listeComplete) => {
        setAllLivres(listeComplete);
      })
      .catch(() => {
        // Géré par l'effet filtré ci-dessous
      });
  }, [screen, activeSlug]);

  useEffect(() => {
    if (screen !== "library" || !activeSlug) return;

    setLoadingLivres(true);
    setError(null);

    fetchLivresMembre(activeSlug, filtres)
      .then((listeLivres) => {
        setLivres(listeLivres);
        const sansFiltre =
          !filtres.q.trim() &&
          !filtres.categorie &&
          !filtres.auteur &&
          !filtres.edition;
        if (sansFiltre) {
          setAllLivres(listeLivres);
        }
      })
      .catch((err: unknown) => {
        setError(err instanceof Error ? err.message : "Erreur de chargement des livres");
      })
      .finally(() => {
        setLoadingLivres(false);
      });
  }, [screen, activeSlug, filtres]);

  const optionsFiltres = useMemo(() => {
    const categoriesMap = new Map<string, string>();
    const auteursMap = new Map<string, string>();
    const editionsMap = new Map<string, string>();

    for (const livre of allLivres) {
      if (livre.categorie.slug && livre.categorie.libelle) {
        categoriesMap.set(livre.categorie.slug, livre.categorie.libelle);
      }
      if (livre.auteur.slug && livre.auteur.nomComplet) {
        auteursMap.set(livre.auteur.slug, livre.auteur.nomComplet);
      }
      if (livre.edition?.slug && livre.edition.nom) {
        editionsMap.set(livre.edition.slug, livre.edition.nom);
      }
    }

    return {
      categories: Array.from(categoriesMap.entries()).map(([slug, label]) => ({ slug, label })),
      auteurs: Array.from(auteursMap.entries()).map(([slug, label]) => ({ slug, label })),
      editions: Array.from(editionsMap.entries()).map(([slug, label]) => ({ slug, label })),
    };
  }, [allLivres]);

  const aDesFiltresActifs = Boolean(
    filtres.q.trim() || filtres.categorie || filtres.auteur || filtres.edition,
  );

  const reinitialiserFiltres = () => {
    setFiltres(FILTRES_VIDES);
  };

  const activeMembre = membres.find((m) => m.slug === activeSlug) ?? null;
  const otherMembres = activeMembre ? membres.filter((m) => m.slug !== activeMembre.slug) : [];

  return (
    <div className="min-h-screen bg-background text-foreground">
      <header
        style={{ overflow: "visible" }}
        className="hero-band relative z-30 overflow-visible px-6 py-8 text-on-hero"
      >
        <div className="mx-auto flex max-w-5xl items-center justify-between gap-4">
          <button
            type="button"
            onClick={() => setScreen("home")}
            className="cursor-pointer text-left"
          >
            <p className="text-xs font-medium uppercase tracking-wider text-on-hero-muted">
              Bibliothèque familiale
            </p>
            <h1 className="text-2xl font-bold tracking-tight">My-libris</h1>
          </button>

          {screen === "library" && activeMembre && (
            <div className="flex items-center gap-2">
              <button
                type="button"
                onClick={() => {
                  setOpenSwitcher(false);
                  setScreen("home");
                }}
                title="Revenir à l'écran d'accueil des profils"
                className="hidden cursor-pointer items-center gap-1.5 rounded-full border border-on-hero/30 bg-card/15 px-3 py-1.5 text-xs font-medium text-on-hero transition hover:bg-card/25 sm:inline-flex"
              >
                <Users className="h-3.5 w-3.5" />
                <span>Profils</span>
              </button>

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
                  {otherMembres.length > 0 &&
                    (isMobile ? (
                      <ChevronDown
                        className={cn(
                          "h-3.5 w-3.5 text-muted-foreground transition-transform duration-300",
                          openSwitcher && "rotate-180 text-primary",
                        )}
                      />
                    ) : (
                      <ChevronLeft
                        className={cn(
                          "h-3.5 w-3.5 text-muted-foreground transition-transform duration-300",
                          openSwitcher && "-translate-x-0.5 text-primary",
                        )}
                      />
                    ))}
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
                            onClick={() => selectMember(membre.slug)}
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
            </div>
          )}
        </div>
      </header>

      <main className="mx-auto max-w-5xl px-6 py-8">
        {error && (
          <p className="mb-6 rounded-lg border border-destructive/40 bg-destructive/10 px-4 py-3 text-sm text-destructive">
            {error}
          </p>
        )}

        {screen === "home" ? (
          <section aria-labelledby="home-heading" className="mx-auto max-w-3xl py-4">
            <div className="mb-8 text-center">
              <h2 id="home-heading" className="font-serif text-3xl font-bold tracking-tight">
                Qui consulte la bibliothèque ?
              </h2>
              <p className="mt-2 text-sm text-muted-foreground">
                Sélectionne un profil : ton choix sera mémorisé sur cet appareil.
              </p>
            </div>

            {loadingMembres ? (
              <p className="text-center text-sm text-muted-foreground">Chargement des profils...</p>
            ) : (
              <MemberCapsulePicker membres={membres} onSelectMembre={selectMember} />
            )}
          </section>
        ) : (
          activeMembre && (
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

              <div className="mb-6 grid gap-3 rounded-xl border border-border/80 bg-card p-4 sm:grid-cols-2 lg:grid-cols-5">
                <label className="relative block sm:col-span-2 lg:col-span-2">
                  <span className="sr-only">Rechercher un titre ou un auteur</span>
                  <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                  <input
                    type="search"
                    value={filtres.q}
                    onChange={(e) => setFiltres((prev) => ({ ...prev, q: e.target.value }))}
                    placeholder="Titre ou auteur..."
                    className="h-9 w-full rounded-lg border border-input bg-background pl-9 pr-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none"
                  />
                </label>

                <select
                  aria-label="Filtrer par catégorie"
                  value={filtres.categorie}
                  onChange={(e) => setFiltres((prev) => ({ ...prev, categorie: e.target.value }))}
                  className="h-9 rounded-lg border border-input bg-background px-3 text-sm text-foreground focus:border-primary focus:outline-none"
                >
                  <option value="">Toutes catégories</option>
                  {optionsFiltres.categories.map((cat) => (
                    <option key={cat.slug} value={cat.slug}>
                      {cat.label}
                    </option>
                  ))}
                </select>

                <select
                  aria-label="Filtrer par auteur"
                  value={filtres.auteur}
                  onChange={(e) => setFiltres((prev) => ({ ...prev, auteur: e.target.value }))}
                  className="h-9 rounded-lg border border-input bg-background px-3 text-sm text-foreground focus:border-primary focus:outline-none"
                >
                  <option value="">Tous auteurs</option>
                  {optionsFiltres.auteurs.map((aut) => (
                    <option key={aut.slug} value={aut.slug}>
                      {aut.label}
                    </option>
                  ))}
                </select>

                <div className="flex items-center gap-2">
                  <select
                    aria-label="Filtrer par édition"
                    value={filtres.edition}
                    onChange={(e) => setFiltres((prev) => ({ ...prev, edition: e.target.value }))}
                    className="h-9 min-w-0 flex-1 rounded-lg border border-input bg-background px-3 text-sm text-foreground focus:border-primary focus:outline-none"
                  >
                    <option value="">Toutes éditions</option>
                    {optionsFiltres.editions.map((ed) => (
                      <option key={ed.slug} value={ed.slug}>
                        {ed.label}
                      </option>
                    ))}
                  </select>

                  {aDesFiltresActifs && (
                    <button
                      type="button"
                      onClick={reinitialiserFiltres}
                      title="Réinitialiser les filtres"
                      className="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-input bg-background text-muted-foreground transition-colors hover:border-primary hover:text-primary"
                    >
                      <RotateCcw className="h-4 w-4" />
                    </button>
                  )}
                </div>
              </div>

              {!loadingLivres && livres.length === 0 ? (
                <div className="rounded-xl border border-dashed bg-card/60 p-10 text-center text-sm text-muted-foreground">
                  {aDesFiltresActifs ? (
                    <div className="flex flex-col items-center gap-3">
                      <span>Aucun livre ne correspond aux filtres sélectionnés.</span>
                      <button
                        type="button"
                        onClick={reinitialiserFiltres}
                        className="inline-flex cursor-pointer items-center gap-1.5 rounded-full border border-primary/30 bg-background px-3.5 py-1.5 text-xs font-medium text-primary transition-colors hover:border-primary hover:bg-primary hover:text-primary-foreground"
                      >
                        <RotateCcw className="h-3.5 w-3.5" />
                        Réinitialiser les filtres
                      </button>
                    </div>
                  ) : (
                    `Aucun livre enregistré dans la bibliothèque de ${activeMembre.prenom} pour le moment.`
                  )}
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
          )
        )}
      </main>
    </div>
  );
}

export default App;