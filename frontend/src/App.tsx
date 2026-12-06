import { useEffect, useMemo, useRef, useState } from "react";
import {
  BookPlus,
  Building2,
  ChevronDown,
  ChevronLeft,
  RotateCcw,
  Search,
  Tag,
  User,
  UserPlus,
} from "lucide-react";
import { AddBookModal } from "./components/AddBookModal";
import { BookCard, type BookDisplayMode } from "./components/BookCard";
import { CreateMemberModal } from "./components/CreateMemberModal";
import { DisplayModeToggle } from "./components/DisplayModeToggle";
import { EditBookModal } from "./components/EditBookModal";
import {
  ajouterLivreDepuisExterne,
  creerLivreMembre,
  fetchLivresMembre,
  modifierLivreMembre,
  type FiltresActifs,
  type LivreMembre,
  type LivreNonPossede,
  type NouveauLivrePayload,
} from "./lib/books-api";
import {
  FilterCapsuleDropdown,
  type FilterCapsuleKey,
} from "./components/FilterCapsuleDropdown";
import { MemberCapsulePicker } from "./components/MemberCapsulePicker";
import {
  fetchMembres,
  getStoredMemberSlug,
  setStoredMemberSlug,
  type Membre,
} from "./lib/members-api";
import { cn } from "./lib/utils";
import { ResumeModal } from "./components/ResumeModal";

const FILTRES_VIDES: FiltresActifs = {
  q: "",
  categorie: "",
  auteur: "",
  edition: "",
};

const DISPLAY_MODE_STORAGE_KEY = "my-libris-display-mode";

function getStoredDisplayMode(): BookDisplayMode {
  if (typeof window === "undefined") return "vignettes";
  const stored = window.localStorage.getItem(DISPLAY_MODE_STORAGE_KEY);
  if (stored === "miniatures") return "miniatures";
  if (stored === "liste") return "liste";
  return "vignettes";
}

function getInitial(name: string): string {
  return name.trim().charAt(0).toUpperCase() || "?";
}

export function App() {
  const [membres, setMembres] = useState<Membre[]>([]);
  const [loadingMembres, setLoadingMembres] = useState(true);
  const [activeSlug, setActiveSlug] = useState<string | null>(() => getStoredMemberSlug());
  const [screen, setScreen] = useState<"home" | "library">(() =>
    getStoredMemberSlug() ? "library" : "home",
  );
  const [openSwitcher, setOpenSwitcher] = useState(false);
  const [openFilter, setOpenFilter] = useState<FilterCapsuleKey | null>(null);
  const [isAddModalOpen, setIsAddModalOpen] = useState(false);
  const [isCreateMemberOpen, setIsCreateMemberOpen] = useState(false);
  const [displayMode, setDisplayMode] = useState<BookDisplayMode>(() =>
    getStoredDisplayMode(),
  );

  const [isMobile, setIsMobile] = useState(() =>
    typeof window !== "undefined" ? window.innerWidth < 640 : false,
  );

  const [allLivres, setAllLivres] = useState<LivreMembre[]>([]);
  const [livres, setLivres] = useState<LivreMembre[]>([]);
  const [livresNonPossedes, setLivresNonPossedes] = useState<LivreNonPossede[]>([]);
  const [filtres, setFiltres] = useState<FiltresActifs>(FILTRES_VIDES);

  const [loadingLivres, setLoadingLivres] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const switcherRef = useRef<HTMLElement>(null);

  const [editingBook, setEditingBook] = useState<LivreMembre | null>(null);
  const [resumeModalLivre, setResumeModalLivre] = useState<{
    title: string;
    author?: string;
    edition?: string;
    summary: string;
  } | null>(null);

  const handleChangeDisplayMode = (mode: BookDisplayMode) => {
    setDisplayMode(mode);
    if (typeof window !== "undefined") {
      window.localStorage.setItem(DISPLAY_MODE_STORAGE_KEY, mode);
    }
  };

  const handleUpdateBook = async (
    livreId: number,
    payload: Partial<NouveauLivrePayload>,
  ) => {
    if (!activeSlug) return;

    setError(null);
    const livreModifie = await modifierLivreMembre(activeSlug, livreId, payload);

    setLivres((prev) =>
      prev.map((item) => (item.id === livreId ? livreModifie : item)),
    );
    setAllLivres((prev) =>
      prev.map((item) => (item.id === livreId ? livreModifie : item)),
    );
  };

  useEffect(() => {
    const onResize = () => setIsMobile(window.innerWidth < 640);
    window.addEventListener("resize", onResize);
    return () => window.removeEventListener("resize", onResize);
  }, []);

  useEffect(() => {
    if (!openSwitcher) return;

    const handlePointerDown = (event: PointerEvent) => {
      if (switcherRef.current && !switcherRef.current.contains(event.target as Node)) {
        setOpenSwitcher(false);
      }
    };

    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        setOpenSwitcher(false);
      }
    };

    document.addEventListener("pointerdown", handlePointerDown);
    document.addEventListener("keydown", handleKeyDown);
    return () => {
      document.removeEventListener("pointerdown", handlePointerDown);
      document.removeEventListener("keydown", handleKeyDown);
    };
  }, [openSwitcher]);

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
    setIsAddModalOpen(false);
    setScreen("library");
  };

  const handleMemberCreated = (nouveauMembre: Membre) => {
    setMembres((prev) => [...prev, nouveauMembre]);
    selectMember(nouveauMembre.slug);
  };

  const openCreateMemberFromSwitcher = () => {
    setOpenSwitcher(false);
    setOpenFilter(null);
    setIsAddModalOpen(false);
    setIsCreateMemberOpen(true);
  };

  useEffect(() => {
    if (screen !== "library" || !activeSlug) return;

    setFiltres(FILTRES_VIDES);
    setLivresNonPossedes([]);
    setOpenFilter(null);
    fetchLivresMembre(activeSlug)
      .then(({ livres: listeComplete }) => {
        setAllLivres(listeComplete);
      })
      .catch(() => {
        // Géré par l'effet filtré ci-dessous
      });
  }, [screen, activeSlug]);

  useEffect(() => {
    if (screen !== "library" || !activeSlug) return;

    if (!filtres.auteur) {
      setLivresNonPossedes([]);
    }

    setLoadingLivres(true);
    setError(null);

    fetchLivresMembre(activeSlug, filtres)
      .then(({ livres: listeLivres, livresNonPossedes: nonPossedes }) => {
        setLivres(listeLivres);
        setLivresNonPossedes(filtres.auteur ? nonPossedes : []);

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

  const handleAddMissingBook = async (item: LivreNonPossede) => {
    if (!activeSlug) return;

    setError(null);
    const livreAjoute = await ajouterLivreDepuisExterne(activeSlug, item.id);

    setLivres((prev) => [livreAjoute, ...prev]);
    setAllLivres((prev) => [livreAjoute, ...prev]);
    setLivresNonPossedes((prev) => prev.filter((ext) => ext.id !== item.id));
  };

  const handleCreateBook = async (payload: NouveauLivrePayload) => {
    if (!activeSlug) return;

    setError(null);
    const livreCree = await creerLivreMembre(activeSlug, payload);

    setLivres((prev) => [livreCree, ...prev]);
    setAllLivres((prev) => [livreCree, ...prev]);
  };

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
    setLivresNonPossedes([]);
    setOpenFilter(null);
  };

  const activeMembre = membres.find((m) => m.slug === activeSlug) ?? null;
  const otherMembres = activeMembre ? membres.filter((m) => m.slug !== activeMembre.slug) : [];
  const selectedAuthorOption =
    optionsFiltres.auteurs.find((a) => a.slug === filtres.auteur) ?? null;

  const gridClasses = cn(
    "relative z-10 grid grid-cols-1",
    displayMode === "liste"
      ? "gap-2"
      : displayMode === "miniatures"
        ? "gap-3 sm:grid-cols-2 lg:grid-cols-3"
        : "gap-4 md:grid-cols-2",
  );

  return (
    <div className="min-h-screen bg-background text-foreground">
      <header
        style={{ overflow: "visible" }}
        className="hero-band relative z-30 overflow-visible px-6 py-8 text-on-hero shadow-[0_8px_22px_-4px_rgba(0,0,0,0.32)]"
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
              ref={switcherRef}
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

                      <div className="my-0.5 h-px w-full bg-border sm:hidden" />

                      <button
                        type="button"
                        onClick={openCreateMemberFromSwitcher}
                        className="inline-flex cursor-pointer items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-medium text-primary transition-colors hover:bg-muted sm:hidden"
                      >
                        <UserPlus className="h-3.5 w-3.5" />
                        <span>Créer un utilisateur</span>
                      </button>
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
              <div className="space-y-6">
                <MemberCapsulePicker membres={membres} onSelectMembre={selectMember} />
                <div className="flex justify-center">
                  <button
                    type="button"
                    onClick={() => setIsCreateMemberOpen(true)}
                    className="inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-full bg-primary px-4 text-xs font-semibold text-primary-foreground shadow-sm transition hover:bg-primary/90"
                  >
                    <UserPlus className="h-3.5 w-3.5" />
                    <span>Créer un profil</span>
                  </button>
                </div>
              </div>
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

                <div className="flex flex-wrap items-center gap-2.5">
                  <button
                    type="button"
                    onClick={() => setIsCreateMemberOpen(true)}
                    className="hidden h-9 cursor-pointer items-center gap-1.5 rounded-full border border-input bg-background px-3.5 text-xs font-medium text-muted-foreground transition-colors hover:border-primary hover:text-primary sm:inline-flex"
                  >
                    <UserPlus className="h-3.5 w-3.5" />
                    <span>Créer un utilisateur</span>
                  </button>

                  <button
                    type="button"
                    onClick={() => setIsAddModalOpen(true)}
                    className="inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-full bg-primary px-3.5 text-xs font-semibold text-primary-foreground shadow-sm transition hover:bg-primary/90"
                  >
                    <BookPlus className="h-3.5 w-3.5" />
                    <span>Ajouter un livre</span>
                  </button>

                  <DisplayModeToggle
                    value={displayMode}
                    onChange={handleChangeDisplayMode}
                  />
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

              {!loadingLivres && livres.length === 0 && livresNonPossedes.length === 0 ? (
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
                <div className="space-y-8">
                  {livres.length > 0 && (
                    <div className={gridClasses}>
                      {livres.map((livre, index) => {
                        const auteurLabel = livre.auteur.nomComplet ?? "Auteur inconnu";
                        const editionLabel = livre.edition?.nom ?? "Édition non précisée";
                        const resumeTexte = livre.resume?.trim() ?? "";

                        return (
                          <BookCard
                            key={livre.id}
                            index={index}
                            title={livre.titre}
                            author={auteurLabel}
                            category={livre.categorie.libelle ?? "Sans catégorie"}
                            edition={editionLabel}
                            summary={resumeTexte || "Aucun résumé disponible pour cet ouvrage."}
                            coverUrl={livre.couvertureUrl}
                            variant="owned"
                            displayMode={displayMode}
                            onEdit={() => setEditingBook(livre)}
                            onOpenResume={
                              resumeTexte
                                ? () =>
                                  setResumeModalLivre({
                                    title: livre.titre,
                                    author: auteurLabel,
                                    edition: editionLabel,
                                    summary: resumeTexte,
                                  })
                                : undefined
                            }
                          />
                        );
                      })}
                    </div>
                  )}

                  {filtres.auteur && livresNonPossedes.length > 0 && (
                    <section aria-labelledby="missing-books-heading" className="space-y-4">
                      <div className="flex flex-wrap items-baseline justify-between gap-2 border-t border-border/70 pt-6">
                        <h3
                          id="missing-books-heading"
                          className="text-base font-semibold text-muted-foreground"
                        >
                          Également de {selectedAuthorOption?.label ?? "cet auteur"} (non possédés)
                        </h3>
                        <span className="text-xs text-muted-foreground">
                          {livresNonPossedes.length} titre{livresNonPossedes.length > 1 ? "s" : ""}
                        </span>
                      </div>

                      <div className={gridClasses}>
                        {livresNonPossedes.map((item, index) => (
                          <BookCard
                            key={String(item.id)}
                            index={index}
                            title={item.titre}
                            author={
                              item.auteur.nomComplet ??
                              selectedAuthorOption?.label ??
                              "Auteur inconnu"
                            }
                            category="À découvrir"
                            edition={
                              item.anneeParution
                                ? `Paru en ${item.anneeParution}`
                                : item.source ?? "Catalogue externe"
                            }
                            summary={
                              item.isbn
                                ? `ISBN ${item.isbn} — Non présent dans la bibliothèque de ${activeMembre.prenom}.`
                                : `Non présent dans la bibliothèque de ${activeMembre.prenom}.`
                            }
                            coverUrl={item.couvertureUrl}
                            variant="missing"
                            displayMode={displayMode}
                            onAddMissing={() => handleAddMissingBook(item)}
                          />
                        ))}
                      </div>
                    </section>
                  )}
                </div>
              )}
            </section>
          )
        )}
      </main>

      <CreateMemberModal
        isOpen={isCreateMemberOpen}
        onClose={() => setIsCreateMemberOpen(false)}
        onCreated={handleMemberCreated}
      />

      {activeMembre && (
        <AddBookModal
          isOpen={isAddModalOpen}
          membreSlug={activeMembre.slug}
          membrePrenom={activeMembre.prenom}
          auteurs={optionsFiltres.auteurs}
          categories={optionsFiltres.categories}
          editions={optionsFiltres.editions}
          onClose={() => setIsAddModalOpen(false)}
          onSubmit={handleCreateBook}
        />
      )}

      {activeMembre && (
        <EditBookModal
          livre={editingBook}
          auteurs={optionsFiltres.auteurs}
          categories={optionsFiltres.categories}
          editions={optionsFiltres.editions}
          onClose={() => setEditingBook(null)}
          onSave={handleUpdateBook}
        />
      )}

      <ResumeModal
        isOpen={resumeModalLivre !== null}
        titre={resumeModalLivre?.title ?? ""}
        auteurNom={resumeModalLivre?.author}
        resume={resumeModalLivre?.summary ?? ""}
        onClose={() => setResumeModalLivre(null)}
      />
    </div>
  );
}

export default App;