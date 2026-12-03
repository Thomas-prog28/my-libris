import { useEffect } from "react";
import { BookOpen, X } from "lucide-react";

interface ResumeModalProps {
    isOpen: boolean;
    titre: string;
    auteurNom?: string | null;
    resume: string;
    onClose: () => void;
}

export function ResumeModal({
    isOpen,
    titre,
    auteurNom,
    resume,
    onClose,
}: ResumeModalProps) {
    useEffect(() => {
        if (!isOpen) return;

        const handleKeyDown = (event: KeyboardEvent) => {
            if (event.key === "Escape") {
                onClose();
            }
        };

        window.addEventListener("keydown", handleKeyDown);
        return () => window.removeEventListener("keydown", handleKeyDown);
    }, [isOpen, onClose]);

    if (!isOpen) return null;

    return (
        <div
            className="fixed inset-0 z-50 flex items-end justify-center bg-black/60 p-0 sm:items-center sm:p-4"
            onClick={onClose}
            role="dialog"
            aria-modal="true"
            aria-labelledby="resume-modal-title"
        >
            <div
                className="flex max-h-[85vh] w-full flex-col overflow-hidden rounded-t-2xl border border-border bg-card text-card-foreground shadow-2xl sm:max-w-lg sm:rounded-2xl"
                onClick={(event) => event.stopPropagation()}
            >
                <div className="flex items-start justify-between gap-3 border-b border-border px-5 py-4">
                    <div className="min-w-0">
                        <div className="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-primary">
                            <BookOpen className="h-3.5 w-3.5 shrink-0" />
                            <span>Résumé</span>
                        </div>
                        <h2
                            id="resume-modal-title"
                            className="mt-1 truncate text-base font-semibold sm:text-lg"
                        >
                            {titre}
                        </h2>
                        {auteurNom && (
                            <p className="truncate text-xs text-muted-foreground sm:text-sm">
                                {auteurNom}
                            </p>
                        )}
                    </div>

                    <button
                        type="button"
                        onClick={onClose}
                        aria-label="Fermer le résumé"
                        className="cursor-pointer rounded-lg p-1.5 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                    >
                        <X className="h-5 w-5" />
                    </button>
                </div>

                <div className="overflow-y-auto px-5 py-4 text-sm leading-relaxed text-foreground/90 whitespace-pre-line sm:text-base">
                    {resume}
                </div>

                <div className="flex justify-end border-t border-border bg-muted/40 px-5 py-3">
                    <button
                        type="button"
                        onClick={onClose}
                        className="cursor-pointer rounded-full bg-primary px-4 py-2 text-xs font-semibold text-primary-foreground shadow-sm transition hover:bg-primary/90 sm:text-sm"
                    >
                        Fermer
                    </button>
                </div>
            </div>
        </div>
    );
}