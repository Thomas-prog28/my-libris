import { useState, type FormEvent } from "react";
import { X } from "lucide-react";
import { creerMembre, type Membre } from "../lib/members-api";
import { cn } from "../lib/utils";

const COULEURS_BADGE = [
    "#6d4aff",
    "#e11d48",
    "#0284c7",
    "#059669",
    "#d97706",
    "#7c3aed",
];

type CreateMemberModalProps = {
    isOpen: boolean;
    onClose: () => void;
    onCreated: (membre: Membre) => void;
};

export function CreateMemberModal({
    isOpen,
    onClose,
    onCreated,
}: CreateMemberModalProps) {
    const [prenom, setPrenom] = useState("");
    const [couleurBadge, setCouleurBadge] = useState(COULEURS_BADGE[0]);
    const [submitting, setSubmitting] = useState(false);
    const [error, setError] = useState<string | null>(null);

    if (!isOpen) return null;

    const handleSubmit = async (e: FormEvent) => {
        e.preventDefault();
        const cleaned = prenom.trim();
        if (!cleaned) {
            setError("Merci d'indiquer un prénom.");
            return;
        }

        setSubmitting(true);
        setError(null);

        try {
            const membre = await creerMembre({
                prenom: cleaned,
                couleurBadge,
            });
            setPrenom("");
            setCouleurBadge(COULEURS_BADGE[0]);
            onCreated(membre);
            onClose();
        } catch (err: unknown) {
            setError(err instanceof Error ? err.message : "Erreur lors de la création.");
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="create-member-title"
            className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-xs"
        >
            <div className="w-full max-w-md rounded-2xl border border-border bg-card p-6 text-card-foreground shadow-xl">
                <div className="mb-4 flex items-center justify-between">
                    <h2 id="create-member-title" className="text-lg font-bold">
                        Créer un profil
                    </h2>
                    <button
                        type="button"
                        onClick={onClose}
                        aria-label="Fermer"
                        className="cursor-pointer rounded-full p-1 text-muted-foreground transition hover:bg-muted hover:text-foreground"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>

                {error && (
                    <p className="mb-4 rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-xs text-destructive">
                        {error}
                    </p>
                )}

                <form onSubmit={handleSubmit} className="space-y-4">
                    <div>
                        <label htmlFor="membre-prenom" className="mb-1.5 block text-xs font-medium">
                            Prénom
                        </label>
                        <input
                            id="membre-prenom"
                            type="text"
                            maxLength={80}
                            value={prenom}
                            onChange={(e) => setPrenom(e.target.value)}
                            placeholder="Ex. Thomas"
                            autoFocus
                            className="h-10 w-full rounded-lg border border-input bg-background px-3 text-sm text-foreground focus:border-primary focus:outline-none"
                        />
                    </div>

                    <div>
                        <span className="mb-1.5 block text-xs font-medium">Couleur du badge</span>
                        <div className="flex items-center gap-2.5">
                            {COULEURS_BADGE.map((hex) => (
                                <button
                                    key={hex}
                                    type="button"
                                    onClick={() => setCouleurBadge(hex)}
                                    aria-label={`Couleur ${hex}`}
                                    style={{ backgroundColor: hex }}
                                    className={cn(
                                        "h-7 w-7 cursor-pointer rounded-full transition",
                                        couleurBadge === hex && "ring-2 ring-primary ring-offset-2 ring-offset-card",
                                    )}
                                />
                            ))}
                        </div>
                    </div>

                    <div className="flex justify-end gap-2 pt-2">
                        <button
                            type="button"
                            onClick={onClose}
                            disabled={submitting}
                            className="cursor-pointer rounded-full border border-input bg-background px-4 py-2 text-xs font-medium text-foreground transition hover:bg-muted"
                        >
                            Annuler
                        </button>
                        <button
                            type="submit"
                            disabled={submitting}
                            className="cursor-pointer rounded-full bg-primary px-4 py-2 text-xs font-semibold text-primary-foreground transition hover:bg-primary/90 disabled:opacity-60"
                        >
                            {submitting ? "Création..." : "Créer"}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}