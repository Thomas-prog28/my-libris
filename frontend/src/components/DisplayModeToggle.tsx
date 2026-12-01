import { BookOpen, LayoutList, List } from "lucide-react";
import type { BookDisplayMode } from "./BookCard";
import { cn } from "../lib/utils";

export interface DisplayModeToggleProps {
    value: BookDisplayMode;
    onChange: (mode: BookDisplayMode) => void;
    className?: string;
}

export function DisplayModeToggle({
    value,
    onChange,
    className,
}: DisplayModeToggleProps) {
    return (
        <div
            role="group"
            aria-label="Mode d'affichage des livres"
            className={cn(
                "inline-flex items-center rounded-full border border-border/80 bg-card p-1 shadow-xs",
                className,
            )}
        >
            <button
                type="button"
                aria-pressed={value === "vignettes"}
                onClick={() => onChange("vignettes")}
                className={cn(
                    "inline-flex cursor-pointer items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-medium transition-all duration-200",
                    value === "vignettes"
                        ? "psyche-capsule-active text-white shadow-xs"
                        : "text-muted-foreground hover:text-foreground",
                )}
            >
                <BookOpen className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                <span>Vignettes</span>
            </button>

            <button
                type="button"
                aria-pressed={value === "miniatures"}
                onClick={() => onChange("miniatures")}
                className={cn(
                    "inline-flex cursor-pointer items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-medium transition-all duration-200",
                    value === "miniatures"
                        ? "psyche-capsule-active text-white shadow-xs"
                        : "text-muted-foreground hover:text-foreground",
                )}
            >
                <LayoutList className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                <span>Miniatures</span>
            </button>

            <button
                type="button"
                aria-pressed={value === "liste"}
                onClick={() => onChange("liste")}
                className={cn(
                    "inline-flex cursor-pointer items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-medium transition-all duration-200",
                    value === "liste"
                        ? "psyche-capsule-active text-white shadow-xs"
                        : "text-muted-foreground hover:text-foreground",
                )}
            >
                <List className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                <span>Liste</span>
            </button>
        </div>
    );
}