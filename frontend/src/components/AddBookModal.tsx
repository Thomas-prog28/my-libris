import { useEffect, useState, type FormEvent } from "react";
import { BookPlus, Loader2, X } from "lucide-react";
import type { LivreSuggestionIa, NouveauLivrePayload } from "../lib/books-api";
import { BookLookupSection } from "./BookLookupSection";
import { SelectOrCreateField } from "./SelectOrCreateField";
import {
  NEW_OPTION_VALUE,
  matchOptionOrNew,
  type OptionItem,
} from "../lib/select-options";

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

const INPUT_CLASS =
  "h-9 w-full max-w-full min-w-0 rounded-lg border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none";

export function AddBookModal(props: AddBookModalProps) {
  if (!props.isOpen) return null;
  return <AddBookModalContent {...props} />;
}

function AddBookModalContent({
  membreSlug,
  membrePrenom,
  auteurs,
  categories,
  editions,
  onClose,
  onSubmit,
}: AddBookModalProps) {
  const [titre, setTitre] = useState("");
  const [auteurMode, setAuteurMode] = useState(auteurs[0]?.slug ?? NEW_OPTION_VALUE);
  const [auteurNom, setAuteurNom] = useState("");
  const [categorieMode, setCategorieMode] = useState(categories[0]?.slug ?? NEW_OPTION_VALUE);
  const [categorieLibelle, setCategorieLibelle] = useState("");
  const [editionMode, setEditionMode] = useState("");
  const [editionNom, setEditionNom] = useState("");
  const [isbn, setIsbn] = useState("");
  const [anneeParution, setAnneeParution] = useState("");
  const [couvertureUrl, setCouvertureUrl] = useState("");
  const [resume, setResume] = useState("");
  const [capturedPhoto, setCapturedPhoto] = useState<{ base64: string; mimeType: string } | null>(
    null,
  );
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape" && !submitting) onClose();
    };
    window.addEventListener("keydown", handleKeyDown);
    return () => window.removeEventListener("keydown", handleKeyDown);
  }, [submitting, onClose]);

  const applySuggestion = (suggestion: LivreSuggestionIa) => {
    if (suggestion.titre) setTitre(suggestion.titre);
    if (suggestion.isbn) setIsbn(suggestion.isbn);
    if (suggestion.anneeParution) setAnneeParution(String(suggestion.anneeParution));
    if (suggestion.couvertureUrl) setCouvertureUrl(suggestion.couvertureUrl);
    if (suggestion.resume) setResume(suggestion.resume);

    if (suggestion.auteurNom) {
      const next = matchOptionOrNew(auteurs, suggestion.auteurNom);
      setAuteurMode(next.mode);
      setAuteurNom(next.customValue);
    }
    if (suggestion.categorieLibelle) {
      const next = matchOptionOrNew(categories, suggestion.categorieLibelle);
      setCategorieMode(next.mode);
      setCategorieLibelle(next.customValue);
    }
    if (suggestion.editionNom) {
      const next = matchOptionOrNew(editions, suggestion.editionNom);
      setEditionMode(next.mode);
      setEditionNom(next.customValue);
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
    const isNewEdition = editionMode === NEW_OPTION_VALUE;
    const trimmedYear = anneeParution.trim();
    const parsedYear =
      trimmedYear !== "" && Number.isFinite(Number(trimmedYear)) ? Number(trimmedYear) : null;

    setSubmitting(true);
    setError(null);

    try {
      await onSubmit({
        titre: cleanTitre,
        auteurSlug: !isNewAuthor ? auteurMode : undefined,
        auteurNom: isNewAuthor ? cleanAuteurNom : undefined,
        categorieSlug: !isNewCategory && categorieMode ? categorieMode : undefined,
        categorieLibelle: isNewCategory ? categorieLibelle.trim() : undefined,
        editionSlug: !isNewEdition && editionMode ? editionMode : undefined,
        editionNom: isNewEdition ? editionNom.trim() : undefined,
        isbn: isbn.trim() || undefined,
        anneeParution: parsedYear,
        couvertureUrl: couvertureUrl.trim() || undefined,
        resume: resume.trim() || undefined,
        photoCouvertureBase64: capturedPhoto?.base64,
        photoCouvertureMimeType: capturedPhoto?.mimeType,
      });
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
        if (!submitting) onClose();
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
            onClick={onClose}
            disabled={submitting}
            aria-label="Fermer la modale"
            className="inline-flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:opacity-50"
          >
            <X className="h-4 w-4" />
          </button>
        </div>

        <BookLookupSection
          membreSlug={membreSlug}
          isbn={isbn}
          onIsbnChange={setIsbn}
          disabled={submitting}
          onSuggestion={applySuggestion}
          onPhotoCaptured={setCapturedPhoto}
          onError={setError}
        />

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
              className={INPUT_CLASS}
            />
          </div>

          <div className="grid min-w-0 max-w-full gap-4 sm:grid-cols-2">
            <SelectOrCreateField
              id="book-author"
              label="Auteur"
              required
              options={auteurs}
              mode={auteurMode}
              onModeChange={setAuteurMode}
              customValue={auteurNom}
              onCustomValueChange={setAuteurNom}
              newOptionLabel="+ Nouvel auteur..."
              customPlaceholder="Prénom et nom de l'auteur"
              forceCustomWhenEmpty
            />

            <SelectOrCreateField
              id="book-category"
              label="Catégorie"
              options={categories}
              mode={categorieMode}
              onModeChange={setCategorieMode}
              customValue={categorieLibelle}
              onCustomValueChange={setCategorieLibelle}
              newOptionLabel="+ Nouvelle catégorie..."
              customPlaceholder="Ex. Policier, Thriller, Roman..."
            />
          </div>

          <div className="grid min-w-0 max-w-full gap-4 sm:grid-cols-3">
            <SelectOrCreateField
              id="book-edition"
              label="Édition"
              options={editions}
              mode={editionMode}
              onModeChange={setEditionMode}
              customValue={editionNom}
              onCustomValueChange={setEditionNom}
              newOptionLabel="+ Nouvelle édition..."
              customPlaceholder="Nom de l'édition"
              emptyOptionLabel="Non précisée"
            />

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
                className={INPUT_CLASS}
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
                className={INPUT_CLASS}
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
              className={INPUT_CLASS}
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
              onClick={onClose}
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
