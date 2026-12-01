import { useState } from "react";
import { Check, Loader2, Plus } from "lucide-react";
import { cn } from "../lib/utils";

interface BadgeAjoutPossedeProps {
    onAdd: () => Promise<void> | void;
    label?: string;
    loadingLabel?: string;
    className?: string;
}

export function BadgeAjoutPossede({
    onAdd,
    label = "Ajouter",
    loadingLabel = "Ajout...",
    className,
}: BadgeAjoutPossedeProps) {
    const [loading, setLoading] = useState(false);
    const [added, setAdded] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const handleClick = async () => {
        if (loading || added) return;

        setLoading(true);
        setError(null);

        try {
            await onAdd();
            setAdded(true);
        } catch (err) {
            setError(err instanceof Error ? err.message : "Erreur d'ajout");
            setLoading(false);
        }
    };

    return (
        <div className="inline-flex flex-col items-end gap-1">
            <button
                type="button"
                onClick={handleClick}
                disabled={loading || added}
                className={cn(
                    "inline-flex h-7 cursor-pointer items-center gap-1 rounded-full border border-primary/30 bg-background px-2.5 text-xs font-medium text-primary transition-colors hover:border-primary hover:bg-primary hover:text-primary-foreground disabled:cursor-not-allowed disabled:opacity-70",
                    added && "border-emerald-600/40 bg-emerald-600/10 text-emerald-700 hover:border-emerald-600/40 hover:bg-emerald-600/10 hover:text-emerald-700",
                    className,
                )}
            >
                {loading ? (
                    <>
                        <Loader2 className="h-3.5 w-3.5 animate-spin" />
                        <span>{loadingLabel}</span>
                    </>
                ) : added ? (
                    <>
                        <Check className="h-3.5 w-3.5" />
                        <span>Possédé</span>
                    </>
                ) : (
                    <>
                        <Plus className="h-3.5 w-3.5" />
                        <span>{label}</span>
                    </>
                )}
            </button>

            {error ? (
                <span className="text-[11px] font-medium text-destructive">
                    {error}
                </span>
            ) : null}
        </div>
    );
}