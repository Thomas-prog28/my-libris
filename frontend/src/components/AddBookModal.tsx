import { useEffect, useRef, useState, type ChangeEvent, type FormEvent } from "react";
import {
  Barcode,
  BookPlus,
  Camera,
  Loader2,
  Sparkles,
  Trash2,
  X,
} from "lucide-react";
import {
  identifierLivreParIa,
  type NouveauLivrePayload,
} from "../lib/books-api";
import { compressCoverFile } from "../lib/cover-image";

interface OptionItem {
  slug: string;
  label: string;
}

interface AddBookModalProps {
  isOpen: boolean;
  membreSlug: string;
  membrePrenom: string;
  auteurs: OptionItem[];
  categories: OptionItem[];
  editions: OptionItem[];
  onClose: () => void;
  onSubmit: (payload: NouveauLivrePayload) => Promise<void>;
}

const NEW_OPTION_VALUE = "__new__";

export function AddBookModal({
  isOpen,
  membreSlug,
  membrePrenom,
  auteurs,
  categories,
  editions,
  onClose,
  onSubmit,
}: AddBookModalProps) {
  const [titre, setTitre] = useState("");
  const [auteurMode, setAuteurMode] = useState<string>(auteurs[0]?.slug ?? NEW_OPTION_VALUE);
  const [auteurNom, setAuteurNom] = useState("");
  const [categorieMode, setCategorieMode] = useState<string>(
    categories[0]?.slug ?? NEW_OPTION_VALUE,
  );
  const [categorieLibelle, setCategorieLibelle] = useState("");
  const [editionMode, setEditionMode] = useState<string>("");
  const [editionNom, setEditionNom] = useState("");
  const [isbn, setIsbn] = useState("");
  const [anneeParution, setAnneeParution] = useState("");
  const [couvertureUrl, setCouvertureUrl] = useState("");
  const [resume, setResume] = useState("");

  const [photoBase64, setPhotoBase64] = useState<string | null>(null);
  const [photoMimeType, setPhotoMimeType] = useState<string | null>(null);
  const [photoPreviewUrl, setPhotoPreviewUrl] = useState<string | null>(null);

  const [iaLoading, setIaLoading] = useState(false);
  const [iaMessage, setIaMessage] = useState<string | null>(null);
  const [cameraActive, setCameraActive] = useState(false);

  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const coverInputRef = useRef<HTMLInputElement | null>(null);
  const videoRef = useRef<HTMLVideoElement | null>(null);
  const streamRef = useRef<MediaStream | null>(null);

  const stopCamera = () => {
    if (streamRef.current) {
      streamRef.current.getTracks().forEach((t) => t.stop());
      streamRef.current = null;
    }
    setCameraActive(false);
  };

  const clearCapturedPhoto = () => {
    setPhotoBase64(null);
    setPhotoMimeType(null);
    setPhotoPreviewUrl(null);
  };

  useEffect(() => {
    if (!isOpen) {
      stopCamera();
      return;
    }

    setTitre("");
    setAuteurMode(auteurs[0]?.slug ?? NEW_OPTION_VALUE);
    setAuteurNom("");
    setCategorieMode(categories[0]?.slug ?? NEW_OPTION_VALUE);
    setCategorieLibelle("");
    setEditionMode("");
    setEditionNom("");
    setIsbn("");
    setAnneeParution("");
    setCouvertureUrl("");
    setResume("");
    clearCapturedPhoto();
    setIaLoading(false);
    setIaMessage(null);
    setError(null);
    setSubmitting(false);
  }, [isOpen, auteurs, categories]);

  useEffect(() => {
    if (!isOpen) return;

    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape" && !submitting) {
        stopCamera();
        onClose();
      }
    };

    window.addEventListener("keydown", handleKeyDown);
    return () => window.removeEventListener("keydown", handleKeyDown);
  }, [isOpen, submitting, onClose]);

  useEffect(() => {
    if (!cameraActive || !videoRef.current) return;

    let cancelled = false;
    let rafId = 0;

    const startScan = async () => {
      try {
        const stream = await navigator.mediaDevices.getUserMedia({
          video: { facingMode: { ideal: "environment" } },
          audio: false,
        });
        if (cancelled) {
          stream.getTracks().forEach((t) => t.stop());
          return;
        }
        streamRef.current = stream;
        if (videoRef.current) {
          videoRef.current.srcObject = stream;
          await videoRef.current.play();
        }

        const BarcodeDetectorCtor = (window as unknown as {
          BarcodeDetector?: new (opts?: { formats?: string[] }) => {
            detect: (source: HTMLVideoElement) => Promise<Array<{ rawValue?: string }>>;
          };
        }).BarcodeDetector;

        if (!BarcodeDetectorCtor) {
          setIaMessage("Caméra ouverte : capture une photo du code-barres ou saisis l'ISBN.");
          return;
        }

        const detector = new BarcodeDetectorCtor({
          formats: ["ean_13", "ean_8", "upc_a", "upc_e", "code_128"],
        });

        const tick = async () => {
          if (cancelled || !videoRef.current) return;
          try {
            const codes = await detector.detect(videoRef.current);
            const found = codes.find((c) => typeof c.rawValue === "string" && c.rawValue.trim() !== "");
            if (found?.rawValue) {
              const cleaned = found.rawValue.replace(/[^0-9Xx]/g, "");
              setIsbn(cleaned);
              stopCamera();
              await runAiLookup({ isbn: cleaned });
              return;
            }
          } catch {
            // Continue le scan
          }
          rafId = window.requestAnimationFrame(tick);
        };

        rafId = window.requestAnimationFrame(tick);
      } catch {
        setError("Impossible d'accéder à la caméra.");
        setCameraActive(false);
      }
    };

    void startScan();

    return () => {
      cancelled = true;
      if (rafId) window.cancelAnimationFrame(rafId);
    };
  }, [cameraActive]);

  if (!isOpen) return null;

  const applySuggestion = (suggestion: {
    titre?: string | null;
    auteurNom?: string | null;
    categorieLibelle?: string | null;
    editionNom?: string | null;
    anneeParution?: number | null;
    isbn?: string | null;
    couvertureUrl?: string | null;
    resume?: string | null;
  }) => {
    if (suggestion.titre) setTitre(suggestion.titre);
    if (suggestion.isbn) setIsbn(suggestion.isbn);
    if (suggestion.anneeParution) setAnneeParution(String(suggestion.anneeParution));
    if (suggestion.couvertureUrl) setCouvertureUrl(suggestion.couvertureUrl);
    if (suggestion.resume) setResume(suggestion.resume);

    if (suggestion.auteurNom) {
      const match = auteurs.find(
        (a) => a.label.toLowerCase() === suggestion.auteurNom!.toLowerCase(),
      );
      if (match) {
        setAuteurMode(match.slug);
        setAuteurNom("");
      } else {
        setAuteurMode(NEW_OPTION_VALUE);
        setAuteurNom(suggestion.auteurNom);
      }
    }

    if (suggestion.categorieLibelle) {
      const match = categories.find(
        (c) => c.label.toLowerCase() === suggestion.categorieLibelle!.toLowerCase(),
      );
      if (match) {
        setCategorieMode(match.slug);
        setCategorieLibelle("");
      } else {
        setCategorieMode(NEW_OPTION_VALUE);
        setCategorieLibelle(suggestion.categorieLibelle);
      }
    }

    if (suggestion.editionNom) {
      const match = editions.find(
        (e) => e.label.toLowerCase() === suggestion.editionNom!.toLowerCase(),
      );
      if (match) {
        setEditionMode(match.slug);
        setEditionNom("");
      } else {
        setEditionMode(NEW_OPTION_VALUE);
        setEditionNom(suggestion.editionNom);
      }
    }
  };

  const runAiLookup = async (input: {
    isbn?: string;
    imageBase64?: string;
    imageMimeType?: string;
  }) => {
    if (iaLoading) return;
    setIaLoading(true);
    setError(null);
    setIaMessage("Recherche en cours...");

    try {
      const suggestion = await identifierLivreParIa(membreSlug, input);
      applySuggestion(suggestion);
      setIaMessage("Champs remplis automatiquement. Vérifie puis valide.");
    } catch (err) {
      setIaMessage(null);
      setError(err instanceof Error ? err.message : "Erreur lors de la recherche.");
    } finally {
      setIaLoading(false);
    }
  };

  const handleCoverPhotoChange = async (e: ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    e.target.value = "";
    if (!file) return;

    try {
      const compressed = await compressCoverFile(file);
      setPhotoBase64(compressed.base64);
      setPhotoMimeType(compressed.mimeType);
      setPhotoPreviewUrl(compressed.previewDataUrl);

      await runAiLookup({
        isbn: isbn.trim() || undefined,
        imageBase64: compressed.base64,
        imageMimeType: compressed.mimeType,
      });
    } catch (err) {
      setError(err instanceof Error ? err.message : "Erreur de lecture de la photo.");
    }
  };

  const handleSubmit = async (e: FormEvent) => {
    e.preventDefault();
    if (submitting) return;

    const cleanTitre = titre.trim();
    if (!cleanTitre) {
      setError("Le titre est obligatoire.");
      return;
    }

    const isNewAuthor = auteurMode === NEW_OPTION_VALUE || auteurs.length === 0;
    const cleanAuteurNom = auteurNom.trim();
    if (isNewAuthor && !cleanAuteurNom) {
      setError("Indique le nom de l'auteur ou choisis-en un dans la liste.");
      return;
    }

    const isNewCategory = categorieMode === NEW_OPTION_VALUE;
    const cleanCategorieLibelle = categorieLibelle.trim();

    const isNewEdition = editionMode === NEW_OPTION_VALUE;
    const cleanEditionNom = editionNom.trim();

    const parsedYear =
      anneeParution.trim() !== "" && Number.isFinite(Number(anneeParution.trim()))
        ? Number(anneeParution.trim())
        : null;

    setSubmitting(true);
    setError(null);

    try {
      await onSubmit({
        titre: cleanTitre,
        auteurSlug: !isNewAuthor ? auteurMode : undefined,
        auteurNom: isNewAuthor ? cleanAuteurNom : undefined,
        categorieSlug: !isNewCategory && categorieMode ? categorieMode : undefined,
        categorieLibelle: isNewCategory ? cleanCategorieLibelle : undefined,
        editionSlug: !isNewEdition && editionMode ? editionMode : undefined,
        editionNom: isNewEdition ? cleanEditionNom : undefined,
        isbn: isbn.trim() || undefined,
        anneeParution: parsedYear,
        couvertureUrl: couvertureUrl.trim() || undefined,
        resume: resume.trim() || undefined,
        photoCouvertureBase64: photoBase64 ?? undefined,
        photoCouvertureMimeType: photoMimeType ?? undefined,
      });
      stopCamera();
      onClose();
    } catch (err) {
      setError(err instanceof Error ? err.message : "Erreur lors de l'ajout.");
      setSubmitting(false);
    }
  };

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-labelledby="add-book-modal-title"
      onClick={() => {
        if (!submitting) {
          stopCamera();
          onClose();
        }
      }}
      className="fixed inset-0 z-50 flex w-screen max-w-[100vw] items-center justify-center overflow-y-auto overflow-x-hidden bg-black/50 p-3 backdrop-blur-[2px] sm:p-4"
    >
      <div
        onClick={(e) => e.stopPropagation()}
        className="max-h-[90vh] w-full max-w-[calc(100vw-1.5rem)] min-w-0 overflow-x-hidden overflow-y-auto rounded-2xl border border-border bg-card p-4 text-card-foreground shadow-2xl sm:max-w-xl sm:p-6"
      >
        <div className="mb-5 flex min-w-0 items-start justify-between gap-2 border-b border-border/70 pb-4">
          <div className="flex min-w-0 items-center gap-2.5">
            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
              <BookPlus className="h-5 w-5" />
            </span>
            <div className="min-w-0">
              <h2 id="add-book-modal-title" className="truncate font-serif text-lg font-bold sm:text-xl">
                Ajouter un livre
              </h2>
              <p className="text-xs text-muted-foreground">
                Bibliothèque de {membrePrenom} — recherche ISBN ou photo de 1re de couverture
              </p>
            </div>
          </div>

          <button
            type="button"
            onClick={() => {
              stopCamera();
              onClose();
            }}
            disabled={submitting}
            aria-label="Fermer la modale"
            className="inline-flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:opacity-50"
          >
            <X className="h-4 w-4" />
          </button>
        </div>

        <div className="mb-5 min-w-0 max-w-full space-y-3 rounded-xl border border-primary/25 bg-primary/5 p-3 sm:p-3.5">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <span className="inline-flex min-w-0 items-center gap-1.5 text-xs font-semibold text-primary">
              <Sparkles className="h-3.5 w-3.5 shrink-0" />
              <span className="truncate">Pré-remplissage ISBN &amp; IA couverture</span>
            </span>

            <input
              ref={coverInputRef}
              type="file"
              accept="image/*"
              capture="environment"
              onChange={handleCoverPhotoChange}
              className="hidden"
            />

            <button
              type="button"
              disabled={iaLoading || submitting}
              onClick={() => coverInputRef.current?.click()}
              className="inline-flex h-8 max-w-full shrink-0 cursor-pointer items-center gap-1.5 rounded-full bg-primary px-3 text-xs font-medium text-primary-foreground transition hover:bg-primary/90 disabled:opacity-60"
            >
              {iaLoading ? (
                <Loader2 className="h-3.5 w-3.5 shrink-0 animate-spin" />
              ) : (
                <Camera className="h-3.5 w-3.5 shrink-0" />
              )}
              <span className="truncate">Photo 1re de couverture</span>
            </button>
          </div>

          <div className="flex min-w-0 max-w-full flex-wrap items-center gap-2">
            <div className="relative min-w-0 flex-1 basis-36">
              <Barcode className="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
              <input
                type="text"
                value={isbn}
                onChange={(e) => setIsbn(e.target.value)}
                onKeyDown={(e) => {
                  if (e.key === "Enter") {
                    e.preventDefault();
                    if (!iaLoading && !submitting && isbn.trim()) {
                      void runAiLookup({ isbn: isbn.trim() });
                    }
                  }
                }}
                placeholder="ISBN ou code-barres"
                className="h-8 w-full max-w-full min-w-0 rounded-lg border border-input bg-background pl-8 pr-2.5 text-xs focus:border-primary focus:outline-none"
              />
            </div>

            <button
              type="button"
              disabled={iaLoading || submitting || !isbn.trim()}
              onClick={() => void runAiLookup({ isbn: isbn.trim() })}
              className="inline-flex h-8 shrink-0 cursor-pointer items-center gap-1 rounded-lg border border-primary/35 bg-background px-2.5 text-xs font-medium text-primary transition hover:bg-primary hover:text-primary-foreground disabled:cursor-not-allowed disabled:opacity-50"
            >
              <span>Lire ISBN</span>
            </button>

            <button
              type="button"
              disabled={iaLoading || submitting}
              onClick={() => (cameraActive ? stopCamera() : setCameraActive(true))}
              className="inline-flex h-8 shrink-0 cursor-pointer items-center gap-1 rounded-lg border border-input bg-background px-2.5 text-xs font-medium text-muted-foreground transition hover:border-primary hover:text-primary disabled:opacity-50"
            >
              <span>{cameraActive ? "Fermer caméra" : "Scanner ISBN"}</span>
            </button>
          </div>

          {photoPreviewUrl && (
            <div className="flex items-center justify-between gap-3 rounded-lg border border-border/80 bg-background/80 p-2">
              <div className="flex min-w-0 items-center gap-2.5">
                <img
                  src={photoPreviewUrl}
                  alt="Aperçu de la photo prise"
                  className="h-14 w-10 shrink-0 rounded border border-border object-cover"
                />
                <p className="text-[11px] leading-snug text-muted-foreground">
                  Photo prête (utilisée en secours si aucune couverture propre n&apos;est trouvée en ligne).
                </p>
              </div>
              <button
                type="button"
                onClick={clearCapturedPhoto}
                disabled={submitting}
                aria-label="Retirer la photo"
                className="inline-flex h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-md text-muted-foreground transition hover:bg-muted hover:text-destructive"
              >
                <Trash2 className="h-3.5 w-3.5" />
              </button>
            </div>
          )}

          {cameraActive && (
            <div className="overflow-hidden rounded-lg border border-border bg-black">
              <video ref={videoRef} playsInline muted className="max-h-48 w-full object-cover" />
            </div>
          )}

          {iaMessage && (
            <p className="text-xs font-medium text-primary">{iaMessage}</p>
          )}
        </div>

        {error && (
          <p className="mb-4 rounded-lg border border-destructive/40 bg-destructive/10 px-3.5 py-2.5 text-xs font-medium text-destructive">
            {error}
          </p>
        )}

        <form onSubmit={handleSubmit} className="min-w-0 max-w-full space-y-4">
          <div className="min-w-0 max-w-full">
            <label htmlFor="book-title" className="mb-1 block text-xs font-medium">
              Titre <span className="text-destructive">*</span>
            </label>
            <input
              id="book-title"
              type="text"
              required
              value={titre}
              onChange={(e) => setTitre(e.target.value)}
              placeholder="Ex. Nóta"
              className="h-9 w-full max-w-full min-w-0 rounded-lg border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none"
            />
          </div>

          <div className="grid min-w-0 max-w-full gap-4 sm:grid-cols-2">
            <div className="min-w-0 max-w-full">
              <label htmlFor="book-author" className="mb-1 block text-xs font-medium">
                Auteur <span className="text-destructive">*</span>
              </label>
              <select
                id="book-author"
                value={auteurMode}
                onChange={(e) => setAuteurMode(e.target.value)}
                className="h-9 w-full max-w-full min-w-0 rounded-lg border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none"
              >
                {auteurs.map((a) => (
                  <option key={a.slug} value={a.slug}>
                    {a.label}
                  </option>
                ))}
                <option value={NEW_OPTION_VALUE}>+ Nouvel auteur...</option>
              </select>

              {(auteurMode === NEW_OPTION_VALUE || auteurs.length === 0) && (
                <input
                  type="text"
                  value={auteurNom}
                  onChange={(e) => setAuteurNom(e.target.value)}
                  placeholder="Prénom et nom de l'auteur"
                  className="mt-2 h-9 w-full max-w-full min-w-0 rounded-lg border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none"
                />
              )}
            </div>

            <div className="min-w-0 max-w-full">
              <label htmlFor="book-category" className="mb-1 block text-xs font-medium">
                Catégorie
              </label>
              <select
                id="book-category"
                value={categorieMode}
                onChange={(e) => setCategorieMode(e.target.value)}
                className="h-9 w-full max-w-full min-w-0 rounded-lg border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none"
              >
                {categories.map((c) => (
                  <option key={c.slug} value={c.slug}>
                    {c.label}
                  </option>
                ))}
                <option value={NEW_OPTION_VALUE}>+ Nouvelle catégorie...</option>
              </select>

              {categorieMode === NEW_OPTION_VALUE && (
                <input
                  type="text"
                  value={categorieLibelle}
                  onChange={(e) => setCategorieLibelle(e.target.value)}
                  placeholder="Ex. Policier, Thriller, Roman..."
                  className="mt-2 h-9 w-full max-w-full min-w-0 rounded-lg border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none"
                />
              )}
            </div>
          </div>

          <div className="grid min-w-0 max-w-full gap-4 sm:grid-cols-3">
            <div className="min-w-0 max-w-full">
              <label htmlFor="book-edition" className="mb-1 block text-xs font-medium">
                Édition
              </label>
              <select
                id="book-edition"
                value={editionMode}
                onChange={(e) => setEditionMode(e.target.value)}
                className="h-9 w-full max-w-full min-w-0 rounded-lg border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none"
              >
                <option value="">Non précisée</option>
                {editions.map((ed) => (
                  <option key={ed.slug} value={ed.slug}>
                    {ed.label}
                  </option>
                ))}
                <option value={NEW_OPTION_VALUE}>+ Nouvelle édition...</option>
              </select>

              {editionMode === NEW_OPTION_VALUE && (
                <input
                  type="text"
                  value={editionNom}
                  onChange={(e) => setEditionNom(e.target.value)}
                  placeholder="Nom de l'édition"
                  className="mt-2 h-9 w-full max-w-full min-w-0 rounded-lg border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none"
                />
              )}
            </div>

            <div className="min-w-0 max-w-full">
              <label htmlFor="book-year" className="mb-1 block text-xs font-medium">
                Année
              </label>
              <input
                id="book-year"
                type="number"
                min={1000}
                max={2100}
                value={anneeParution}
                onChange={(e) => setAnneeParution(e.target.value)}
                placeholder="2026"
                className="h-9 w-full max-w-full min-w-0 rounded-lg border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none"
              />
            </div>

            <div className="min-w-0 max-w-full">
              <label htmlFor="book-isbn-field" className="mb-1 block text-xs font-medium">
                ISBN
              </label>
              <input
                id="book-isbn-field"
                type="text"
                value={isbn}
                onChange={(e) => setIsbn(e.target.value)}
                placeholder="9791041430185"
                className="h-9 w-full max-w-full min-w-0 rounded-lg border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none"
              />
            </div>
          </div>

          <div className="min-w-0 max-w-full">
            <label htmlFor="book-cover" className="mb-1 block text-xs font-medium">
              URL de couverture (optionnel)
            </label>
            <input
              id="book-cover"
              type="url"
              value={couvertureUrl}
              onChange={(e) => setCouvertureUrl(e.target.value)}
              placeholder="https://..."
              className="h-9 w-full max-w-full min-w-0 rounded-lg border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none"
            />
          </div>

          <div className="min-w-0 max-w-full">
            <label htmlFor="book-summary" className="mb-1 block text-xs font-medium">
              Résumé / Notes
            </label>
            <textarea
              id="book-summary"
              rows={3}
              value={resume}
              onChange={(e) => setResume(e.target.value)}
              placeholder="Quelques mots sur l'histoire ou ton ressenti..."
              className="w-full max-w-full min-w-0 rounded-lg border border-input bg-background p-3 text-sm focus:border-primary focus:outline-none"
            />
          </div>

          <div className="flex flex-wrap items-center justify-end gap-2.5 border-t border-border/70 pt-4">
            <button
              type="button"
              onClick={() => {
                stopCamera();
                onClose();
              }}
              disabled={submitting}
              className="h-9 cursor-pointer rounded-full border border-input bg-background px-4 text-xs font-medium text-muted-foreground transition-colors hover:border-foreground hover:text-foreground disabled:opacity-50"
            >
              Annuler
            </button>
            <button
              type="submit"
              disabled={submitting}
              className="inline-flex h-9 max-w-full cursor-pointer items-center gap-1.5 rounded-full bg-primary px-4 text-xs font-medium text-primary-foreground transition-colors hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-60"
            >
              {submitting ? (
                <>
                  <Loader2 className="h-3.5 w-3.5 shrink-0 animate-spin" />
                  <span>Enregistrement...</span>
                </>
              ) : (
                <>
                  <BookPlus className="h-3.5 w-3.5 shrink-0" />
                  <span>Ajouter à la bibliothèque</span>
                </>
              )}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}