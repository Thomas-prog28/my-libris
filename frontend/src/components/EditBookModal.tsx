import { useEffect, useRef, useState, type ChangeEvent, type FormEvent } from "react";
import { BookOpen, Camera, Loader2, Save, Trash2, X } from "lucide-react";
import type { LivreMembre, NouveauLivrePayload } from "../lib/books-api";
import { compressCoverFile } from "../lib/cover-image";

interface OptionItem {
    slug: string;
    label: string;
}

interface EditBookModalProps {
    livre: LivreMembre | null;
    auteurs: OptionItem[];
    categories: OptionItem[];
    editions: OptionItem[];
    onClose: () => void;
    onSave: (livreId: number, payload: Partial<NouveauLivrePayload>) => Promise<void>;
}

const NEW_OPTION_VALUE = "__new__";

export function EditBookModal({
    livre,
    auteurs,
    categories,
    editions,
    onClose,
    onSave,
}: EditBookModalProps) {
    const [titre, setTitre] = useState("");
    const [auteurMode, setAuteurMode] = useState("");
    const [auteurNom, setAuteurNom] = useState("");
    const [categorieMode, setCategorieMode] = useState("");
    const [categorieLibelle, setCategorieLibelle] = useState("");
    const [editionMode, setEditionMode] = useState("");
    const [editionNom, setEditionNom] = useState("");
    const [anneeParution, setAnneeParution] = useState("");
    const [isbn, setIsbn] = useState("");
    const [couvertureUrl, setCouvertureUrl] = useState("");
    const [resume, setResume] = useState("");
    const [notePerso, setNotePerso] = useState("");

    const [photoBase64, setPhotoBase64] = useState<string | null>(null);
    const [photoMimeType, setPhotoMimeType] = useState<string | null>(null);
    const [photoPreviewUrl, setPhotoPreviewUrl] = useState<string | null>(null);

    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const coverInputRef = useRef<HTMLInputElement | null>(null);

    const clearCapturedPhoto = () => {
        setPhotoBase64(null);
        setPhotoMimeType(null);
        setPhotoPreviewUrl(null);
    };

    useEffect(() => {
        if (!livre) return;

        setTitre(livre.titre ?? "");
        setAuteurMode(livre.auteur.slug ?? auteurs[0]?.slug ?? NEW_OPTION_VALUE);
        setAuteurNom(livre.auteur.nomComplet ?? "");
        setCategorieMode(livre.categorie.slug ?? "");
        setCategorieLibelle(livre.categorie.libelle ?? "");
        setEditionMode(livre.edition?.slug ?? "");
        setEditionNom(livre.edition?.nom ?? "");
        setAnneeParution(
            livre.anneeParution !== null && livre.anneeParution !== undefined
                ? String(livre.anneeParution)
                : "",
        );
        setIsbn(livre.isbn ?? "");
        setCouvertureUrl(livre.couvertureUrl ?? "");
        setResume(livre.resume ?? "");
        setNotePerso(livre.notePerso ?? "");
        clearCapturedPhoto();
        setError(null);
        setSaving(false);
    }, [livre, auteurs]);

    useEffect(() => {
        if (!livre) return;

        const handleKeyDown = (event: KeyboardEvent) => {
            if (event.key === "Escape" && !saving) {
                onClose();
            }
        };

        window.addEventListener("keydown", handleKeyDown);
        return () => window.removeEventListener("keydown", handleKeyDown);
    }, [livre, saving, onClose]);

    if (!livre) return null;

    const handlePhotoChange = async (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        e.target.value = "";
        if (!file) return;

        try {
            const compressed = await compressCoverFile(file);
            setPhotoBase64(compressed.base64);
            setPhotoMimeType(compressed.mimeType);
            setPhotoPreviewUrl(compressed.previewDataUrl);
            setError(null);
        } catch (err) {
            setError(err instanceof Error ? err.message : "Erreur de lecture de la photo.");
        }
    };

    const handleSubmit = async (e: FormEvent) => {
        e.preventDefault();
        if (saving) return;

        const cleanTitre = titre.trim();
        if (!cleanTitre) {
            setError("Le titre du livre est obligatoire.");
            return;
        }

        const isNewAuthor = auteurMode === NEW_OPTION_VALUE;
        const cleanAuteurNom = auteurNom.trim();
        if (isNewAuthor && !cleanAuteurNom) {
            setError("Indique le nom de l'auteur.");
            return;
        }

        const parsedYear =
            anneeParution.trim() !== "" && Number.isFinite(Number(anneeParution.trim()))
                ? Number(anneeParution.trim())
                : null;

        setSaving(true);
        setError(null);

        try {
            await onSave(livre.id, {
                titre: cleanTitre,
                auteurSlug: !isNewAuthor && auteurMode ? auteurMode : undefined,
                auteurNom: isNewAuthor ? cleanAuteurNom : undefined,
                categorieSlug:
                    categorieMode && categorieMode !== NEW_OPTION_VALUE
                        ? categorieMode
                        : undefined,
                categorieLibelle:
                    categorieMode === NEW_OPTION_VALUE
                        ? categorieLibelle.trim() || undefined
                        : undefined,
                editionSlug:
                    editionMode && editionMode !== NEW_OPTION_VALUE
                        ? editionMode
                        : "",
                editionNom:
                    editionMode === NEW_OPTION_VALUE
                        ? editionNom.trim() || undefined
                        : undefined,
                anneeParution: parsedYear,
                isbn: isbn.trim(),
                couvertureUrl: couvertureUrl.trim(),
                resume: resume.trim(),
                notePerso: notePerso.trim(),
                photoCouvertureBase64: photoBase64 ?? undefined,
                photoCouvertureMimeType: photoMimeType ?? undefined,
            });
            onClose();
        } catch (err) {
            setError(
                err instanceof Error ? err.message : "Erreur lors de l'enregistrement.",
            );
            setSaving(false);
        }
    };

    return (
        <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="edit-book-modal-title"
            onClick={() => {
                if (!saving) onClose();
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
                            <BookOpen className="h-5 w-5" />
                        </span>
                        <div className="min-w-0">
                            <h2
                                id="edit-book-modal-title"
                                className="truncate font-serif text-lg font-bold sm:text-xl"
                            >
                                Modifier le livre
                            </h2>
                            <p className="truncate text-xs text-muted-foreground">
                                {livre.titre}
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        onClick={onClose}
                        disabled={saving}
                        aria-label="Fermer la modale"
                        className="inline-flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:opacity-50"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>

                {error && (
                    <p className="mb-4 rounded-lg border border-destructive/40 bg-destructive/10 px-3.5 py-2.5 text-xs font-medium text-destructive">
                        {error}
                    </p>
                )}

                <form onSubmit={handleSubmit} className="min-w-0 max-w-full space-y-4">
                    <div className="min-w-0 max-w-full">
                        <label htmlFor="edit-book-title" className="mb-1 block text-xs font-medium">
                            Titre <span className="text-destructive">*</span>
                        </label>
                        <input
                            id="edit-book-title"
                            type="text"
                            required
                            value={titre}
                            onChange={(e) => setTitre(e.target.value)}
                            className="h-9 w-full max-w-full min-w-0 rounded-lg border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none"
                        />
                    </div>

                    <div className="grid min-w-0 max-w-full gap-4 sm:grid-cols-2">
                        <div className="min-w-0 max-w-full">
                            <label htmlFor="edit-book-author" className="mb-1 block text-xs font-medium">
                                Auteur
                            </label>
                            <select
                                id="edit-book-author"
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

                            {auteurMode === NEW_OPTION_VALUE && (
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
                            <label htmlFor="edit-book-category" className="mb-1 block text-xs font-medium">
                                Catégorie
                            </label>
                            <select
                                id="edit-book-category"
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
                                    placeholder="Libellé de la catégorie"
                                    className="mt-2 h-9 w-full max-w-full min-w-0 rounded-lg border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none"
                                />
                            )}
                        </div>
                    </div>

                    <div className="grid min-w-0 max-w-full gap-4 sm:grid-cols-3">
                        <div className="min-w-0 max-w-full">
                            <label htmlFor="edit-book-edition" className="mb-1 block text-xs font-medium">
                                Édition
                            </label>
                            <select
                                id="edit-book-edition"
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
                            <label htmlFor="edit-book-year" className="mb-1 block text-xs font-medium">
                                Année
                            </label>
                            <input
                                id="edit-book-year"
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
                            <label htmlFor="edit-book-isbn" className="mb-1 block text-xs font-medium">
                                ISBN
                            </label>
                            <input
                                id="edit-book-isbn"
                                type="text"
                                value={isbn}
                                onChange={(e) => setIsbn(e.target.value)}
                                placeholder="9791041430185"
                                className="h-9 w-full max-w-full min-w-0 rounded-lg border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none"
                            />
                        </div>
                    </div>

                    <div className="min-w-0 max-w-full space-y-2">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <label htmlFor="edit-book-cover" className="text-xs font-medium">
                                URL de couverture ou photo
                            </label>

                            <input
                                ref={coverInputRef}
                                type="file"
                                accept="image/*"
                                capture="environment"
                                onChange={handlePhotoChange}
                                className="hidden"
                            />

                            <button
                                type="button"
                                disabled={saving}
                                onClick={() => coverInputRef.current?.click()}
                                className="inline-flex h-7 cursor-pointer items-center gap-1.5 rounded-full border border-primary/35 bg-primary/10 px-2.5 text-xs font-medium text-primary transition hover:bg-primary hover:text-primary-foreground disabled:opacity-50"
                            >
                                <Camera className="h-3.5 w-3.5" />
                                <span>Photo 1re de couverture</span>
                            </button>
                        </div>

                        <input
                            id="edit-book-cover"
                            type="url"
                            value={couvertureUrl}
                            onChange={(e) => setCouvertureUrl(e.target.value)}
                            placeholder="https://... ou /uploads/covers/..."
                            className="h-9 w-full max-w-full min-w-0 rounded-lg border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none"
                        />

                        {photoPreviewUrl && (
                            <div className="flex items-center justify-between gap-3 rounded-lg border border-border/80 bg-muted/40 p-2">
                                <div className="flex min-w-0 items-center gap-2.5">
                                    <img
                                        src={photoPreviewUrl}
                                        alt="Nouvelle photo de couverture"
                                        className="h-14 w-10 shrink-0 rounded border border-border object-cover"
                                    />
                                    <p className="text-[11px] leading-snug text-muted-foreground">
                                        Nouvelle photo prête (utilisée en secours si aucune couverture propre n&apos;est trouvée en ligne).
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={clearCapturedPhoto}
                                    disabled={saving}
                                    aria-label="Retirer la nouvelle photo"
                                    className="inline-flex h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-md text-muted-foreground transition hover:bg-muted hover:text-destructive"
                                >
                                    <Trash2 className="h-3.5 w-3.5" />
                                </button>
                            </div>
                        )}
                    </div>

                    <div className="min-w-0 max-w-full">
                        <label htmlFor="edit-book-summary" className="mb-1 block text-xs font-medium">
                            Résumé
                        </label>
                        <textarea
                            id="edit-book-summary"
                            rows={3}
                            value={resume}
                            onChange={(e) => setResume(e.target.value)}
                            placeholder="Résumé de l'ouvrage..."
                            className="w-full max-w-full min-w-0 rounded-lg border border-input bg-background p-3 text-sm focus:border-primary focus:outline-none"
                        />
                    </div>

                    <div className="min-w-0 max-w-full">
                        <label htmlFor="edit-book-note" className="mb-1 block text-xs font-medium">
                            Note personnelle
                        </label>
                        <textarea
                            id="edit-book-note"
                            rows={2}
                            value={notePerso}
                            onChange={(e) => setNotePerso(e.target.value)}
                            placeholder="Ton ressenti ou commentaire..."
                            className="w-full max-w-full min-w-0 rounded-lg border border-input bg-background p-3 text-sm focus:border-primary focus:outline-none"
                        />
                    </div>

                    <div className="flex flex-wrap items-center justify-end gap-2.5 border-t border-border/70 pt-4">
                        <button
                            type="button"
                            onClick={onClose}
                            disabled={saving}
                            className="h-9 cursor-pointer rounded-full border border-input bg-background px-4 text-xs font-medium text-muted-foreground transition-colors hover:border-foreground hover:text-foreground disabled:opacity-50"
                        >
                            Annuler
                        </button>
                        <button
                            type="submit"
                            disabled={saving}
                            className="inline-flex h-9 max-w-full cursor-pointer items-center gap-1.5 rounded-full bg-primary px-4 text-xs font-medium text-primary-foreground transition-colors hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            {saving ? (
                                <>
                                    <Loader2 className="h-3.5 w-3.5 shrink-0 animate-spin" />
                                    <span>Enregistrement...</span>
                                </>
                            ) : (
                                <>
                                    <Save className="h-3.5 w-3.5 shrink-0" />
                                    <span>Enregistrer</span>
                                </>
                            )}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}