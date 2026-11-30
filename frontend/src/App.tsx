import {
  useEffect,
  useMemo,
  useRef,
  useState,
  type TouchEvent,
  type WheelEvent,
} from "react";
import {
  ArrowRight,
  BookOpen,
  Building2,
  Check,
  ChevronDown,
  ChevronLeft,
  LayoutList,
  RotateCcw,
  Search,
  Tag,
  User,
  X,
} from "lucide-react";
import { BookCard, type BookDisplayMode } from "./components/BookCard";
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

const DISPLAY_MODE_STORAGE_KEY = "my-libris-display-mode";

type FilterKey = "auteur" | "categorie" | "edition";

interface OptionFiltre {
  slug: string;
  label: string;
}

function getStoredDisplayMode(): BookDisplayMode {
  if (typeof window === "undefined") return "vignettes";
  const stored = window.localStorage.getItem(DISPLAY_MODE_STORAGE_KEY);
  return stored === "miniatures" ? "miniatures" : "vignettes";
}

function getInitial(name: string): string {
  return name.trim().charAt(0).toUpperCase() || "?";
}

function getCapsuleOpacityClass(distanceFromFocus: number): string {
  if (distanceFromFocus === 0) return "opacity-100 scale-100";
  if (distanceFromFocus === 1) return "opacity-45 scale-[0.98] hover:opacity-85";
  return "opacity-20 scale-[0.96] hover:opacity-80";
}

interface FilterCapsuleDropdownProps {
  filterKey: FilterKey;
  label: string;
  emptyLabel: string;
  icon: typeof User;
  options: OptionFiltre[];
  selectedSlug: string;
  isOpen: boolean;
  onToggleOpen: (key: FilterKey | null) => void;
  onChange: (slug: string) => void;
}

function FilterCapsuleDropdown({
  filterKey,
  label,
  emptyLabel,
  icon: Icon,
  options,
  selectedSlug,
  isOpen,
  onToggleOpen,
  onChange,
}: FilterCapsuleDropdownProps) {
  const selectedOption = options.find((opt) => opt.slug === selectedSlug) ?? null;
  const isActive = Boolean(selectedOption);

  const handleTriggerClick = () => {
    if (isActive) {
      onChange("");
      onToggleOpen(null);
      return;
    }
    onToggleOpen(isOpen ? null : filterKey);
  };

  return (
    <div
      onMouseEnter={() => {
        if (window.matchMedia("(hover: hover)").matches) {
          onToggleOpen(filterKey);
        }
      }}
      onMouseLeave={() => {
        if (window.matchMedia("(hover: hover)").matches) {
          onToggleOpen(null);
        }
      }}
      onBlur={(e) => {
        if (!e.currentTarget.contains(e.relatedTarget)) {
          onToggleOpen(null);
        }
      }}
      className={cn("relative", isOpen ? "z-50" : "z-10")}
    >
      <button
        type="button"
        aria-expanded={isOpen}
        aria-haspopup="listbox"
        onClick={handleTriggerClick}
        className={cn(
          "inline-flex cursor-pointer items-center gap-2 rounded-full border px-4 py-2 text-sm font-medium transition-all duration-200",
          isActive
            ? "psyche-capsule-active border-transparent text-white"
            : "psyche-capsule-idle border-border/80 text-foreground hover:border-primary/40",
        )}
      >
        <Icon className="h-4 w-4 shrink-0" aria-hidden="true" />
        <span>{selectedOption ? selectedOption.label : label}</span>
        {isActive ? (
          <X className="ml-0.5 h-3.5 w-3.5 shrink-0 opacity-90" aria-hidden="true" />
        ) : (
          <ChevronDown
            className={cn(
              "h-3.5 w-3.5 shrink-0 opacity-70 transition-transform duration-200",
              isOpen && "rotate-180 opacity-100",
            )}
            aria-hidden="true"
          />
        )}
      </button>

      <div
        role="listbox"
        aria-label={`Filtrer par ${label.toLowerCase()}`}
        className={cn(
          "absolute left-0 top-full z-50 mt-2 w-60 max-w-[calc(100vw-3rem)] origin-top rounded-2xl border border-border bg-popover p-1.5 shadow-2xl transition-all duration-200 ease-out",
          isOpen
            ? "pointer-events-auto translate-y-0 scale-100 opacity-100"
            : "pointer-events-none -translate-y-2 scale-95 opacity-0",
        )}
      >
        <div className="flex max-h-64 flex-col gap-0.5 overflow-y-auto">
          <button
            type="button"
            role="option"
            aria-selected={selectedSlug === ""}
            onClick={() => {
              onChange("");
              onToggleOpen(null);
            }}
            className={cn(
              "flex w-full cursor-pointer items-center justify-between rounded-xl px-3 py-2 text-left text-sm transition-colors",
              selectedSlug === ""
                ? "bg-accent font-medium text-foreground"
                : "text-muted-foreground hover:bg-muted hover:text-foreground",
            )}
          >
            <span>{emptyLabel}</span>
            {selectedSlug === "" ? (
              <Check className="h-4 w-4 shrink-0 text-primary" aria-hidden="true" />
            ) : null}
          </button>

          {options.length === 0 ? (
            <p className="px-3 py-2 text-xs text-muted-foreground">
              Aucune option disponible
            </p>
          ) : (
            options.map((opt) => {
              const isSelected = opt.slug === selectedSlug;
              return (
                <button
                  key={opt.slug}
                  type="button"
                  role="option"
                  aria-selected={isSelected}
                  onClick={() => {
                    onChange(opt.slug);
                    onToggleOpen(null);
                  }}
                  className={cn(
                    "flex w-full cursor-pointer items-center justify-between rounded-xl px-3 py-2 text-left text-sm transition-colors",
                    isSelected
                      ? "bg-accent font-semibold text-primary"
                      : "text-foreground hover:bg-muted",
                  )}
                >
                  <span className="truncate">{opt.label}</span>
                  {isSelected ? (
                    <Check className="h-4 w-4 shrink-0 text-primary" aria-hidden="true" />
                  ) : null}
                </button>
              );
            })
          )}
        </div>
      </div>
    </div>
  );
}

interface MemberCapsulePickerProps {
  membres: Membre[];
  onSelectMembre: (slug: string) => void;
}

function MemberCapsulePicker({ membres, onSelectMembre }: MemberCapsulePickerProps) {
  const [focusIndex, setFocusIndex] = useState(0);
  const wheelLockRef = useRef(0);
  const touchStartYRef = useRef<number | null>(null);

  const stepIndex = (delta: number) => {
    if (membres.length <= 1) return;
    setFocusIndex((prev) => {
      const next = prev + delta;
      if (next < 0) return 0;
      if (next >= membres.length) return membres.length - 1;
      return next;
    });
  };

  const handleWheel = (e: WheelEvent<HTMLDivElement>) => {
    if (membres.length <= 1) return;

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
    if (touchStartYRef.current === null || membres.length <= 1) return;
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

  if (membres.length === 0) {
    return (
      <p className="text-center text-sm text-muted-foreground">
        Aucun profil disponible en base.
      </p>
    );
  }

  const windowSize = Math.min(3, membres.length);
  const startIndex =
    membres.length <= 3
      ? 0
      : Math.max(0, Math.min(focusIndex - 1, membres.length - windowSize));
  const visibleEntries = membres
    .slice(startIndex, startIndex + windowSize)
    .map((membre, offset) => ({
      membre,
      realIndex: startIndex + offset,
    }));

  return (
    <div
      onWheel={handleWheel}
      onTouchStart={handleTouchStart}
      onTouchMove={handleTouchMove}
      onTouchEnd={handleTouchEnd}
      role="listbox"
      aria-label="Choisir un profil utilisateur"
      className="mx-auto flex w-full max-w-xl select-none flex-col gap-4 py-2"
    >
      {visibleEntries.map(({ membre, realIndex }) => {
        const distance = Math.abs(realIndex - focusIndex);
        const isFocused = realIndex === focusIndex;

        return (
          <button
            key={membre.id}
            type="button"
            role="option"
            aria-selected={isFocused}
            onMouseEnter={() => setFocusIndex(realIndex)}
            onClick={() => onSelectMembre(membre.slug)}
            className={cn(
              "group flex w-full cursor-pointer items-center justify-between gap-4 rounded-full px-7 py-4 text-left transition-all duration-300 ease-out",
              isFocused
                ? "psyche-capsule-active text-white"
                : "psyche-capsule-idle text-foreground",
              getCapsuleOpacityClass(distance),
            )}
          >
            <span className="flex min-w-0 items-center gap-4">
              <span
                className={cn(
                  "flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-base font-extrabold shadow-md",
                  isFocused
                    ? "bg-white/20 text-white backdrop-blur-xs"
                    : "bg-primary text-primary-foreground",
                )}
              >
                {getInitial(membre.prenom)}
              </span>
              <span className="truncate font-psyche text-xl font-bold tracking-wide sm:text-2xl">
                {membre.prenom}
              </span>
            </span>

            <ArrowRight
              className={cn(
                "h-5 w-5 shrink-0 transition-transform duration-200 group-hover:translate-x-1",
                isFocused ? "text-white" : "text-primary",
              )}
            />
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
  const [openFilter, setOpenFilter] = useState<FilterKey | null>(null);
  const [displayMode, setDisplayMode] = useState<BookDisplayMode>(() =>
    getStoredDisplayMode(),
  );

  const [isMobile, setIsMobile] = useState(() =>
    typeof window !== "undefined" ? window.innerWidth < 640 : false,
  );

  const [allLivres, setAllLivres] = useState<LivreMembre[]>([]);
  const [livres, setLivres] = useState<LivreMembre[]>([]);
  const [filtres, setFiltres] = useState<FiltresActifs>(FILTRES_VIDES);

  const [loadingLivres, setLoadingLivres] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const handleChangeDisplayMode = (mode: BookDisplayMode) => {
    setDisplayMode(mode);
    if (typeof window !== "undefined") {
      window.localStorage.setItem(DISPLAY_MODE_STORAGE_KEY, mode);
    }
  };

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
    setOpenFilter(null);
    setScreen("library");
  };

  useEffect(() => {
    if (screen !== "library" || !activeSlug) return;

    setFiltres(FILTRES_VIDES);
    setOpenFilter(null);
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
    setOpenFilter(null);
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
            onClick={() => {
              setOpenFilter(null);
              setScreen("home");
            }}
            className="cursor-pointer text-left"
          >
            <p className="text-xs font-medium uppercase tracking-wider text-on-hero-muted">
              Bibliothèque familiale
            </p>
            <h1 className="text-[1.75rem] font-bold tracking-tight sm:text-3xl">My-libris</h1>
          </button>

          {screen === "library" && activeMembre && (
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
              <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                  <h2 id="collection-heading" className="text-2xl font-bold tracking-tight">
                    Bibliothèque de {activeMembre.prenom}
                  </h2>
                  <p className="text-sm text-muted-foreground">
                    {loadingLivres
                      ? "Chargement des livres..."
                      : `${livres.length} livre${livres.length > 1 ? "s" : ""}`}
                  </p>
                </div>

                <div
                  role="group"
                  aria-label="Mode d'affichage des livres"
                  className="inline-flex items-center rounded-full border border-border/80 bg-card p-1 shadow-xs"
                >
                  <button
                    type="button"
                    aria-pressed={displayMode === "vignettes"}
                    onClick={() => handleChangeDisplayMode("vignettes")}
                    className={cn(
                      "inline-flex cursor-pointer items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-medium transition-all duration-200",
                      displayMode === "vignettes"
                        ? "psyche-capsule-active text-white shadow-xs"
                        : "text-muted-foreground hover:text-foreground",
                    )}
                  >
                    <BookOpen className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                    <span>Vignettes</span>
                  </button>

                  <button
                    type="button"
                    aria-pressed={displayMode === "miniatures"}
                    onClick={() => handleChangeDisplayMode("miniatures")}
                    className={cn(
                      "inline-flex cursor-pointer items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-medium transition-all duration-200",
                      displayMode === "miniatures"
                        ? "psyche-capsule-active text-white shadow-xs"
                        : "text-muted-foreground hover:text-foreground",
                    )}
                  >
                    <LayoutList className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                    <span>Miniatures</span>
                  </button>
                </div>
              </div>

              <div className="relative z-20 mb-6 flex flex-col gap-3.5 rounded-xl border border-border/80 bg-card p-4">
                <label className="relative block">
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

                <div className="flex flex-wrap items-center gap-2.5">
                  <FilterCapsuleDropdown
                    filterKey="auteur"
                    label="Auteur"
                    emptyLabel="Tous auteurs"
                    icon={User}
                    options={optionsFiltres.auteurs}
                    selectedSlug={filtres.auteur}
                    isOpen={openFilter === "auteur"}
                    onToggleOpen={setOpenFilter}
                    onChange={(slug) => setFiltres((prev) => ({ ...prev, auteur: slug }))}
                  />

                  <FilterCapsuleDropdown
                    filterKey="categorie"
                    label="Catégorie"
                    emptyLabel="Toutes catégories"
                    icon={Tag}
                    options={optionsFiltres.categories}
                    selectedSlug={filtres.categorie}
                    isOpen={openFilter === "categorie"}
                    onToggleOpen={setOpenFilter}
                    onChange={(slug) => setFiltres((prev) => ({ ...prev, categorie: slug }))}
                  />

                  <FilterCapsuleDropdown
                    filterKey="edition"
                    label="Édition"
                    emptyLabel="Toutes éditions"
                    icon={Building2}
                    options={optionsFiltres.editions}
                    selectedSlug={filtres.edition}
                    isOpen={openFilter === "edition"}
                    onToggleOpen={setOpenFilter}
                    onChange={(slug) => setFiltres((prev) => ({ ...prev, edition: slug }))}
                  />

                  {aDesFiltresActifs && (
                    <button
                      type="button"
                      onClick={reinitialiserFiltres}
                      title="Réinitialiser les filtres"
                      className="inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-full border border-input bg-background px-3.5 text-xs font-medium text-muted-foreground transition-colors hover:border-primary hover:text-primary"
                    >
                      <RotateCcw className="h-3.5 w-3.5" />
                      <span>Réinitialiser</span>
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
                <div
                  className={cn(
                    "relative z-10 grid",
                    displayMode === "miniatures"
                      ? "gap-3 sm:grid-cols-2 lg:grid-cols-3"
                      : "gap-4 md:grid-cols-2",
                  )}
                >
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
                      displayMode={displayMode}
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