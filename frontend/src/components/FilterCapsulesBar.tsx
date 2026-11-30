import { Building2, Check, Tag, User, X } from "lucide-react";
import { cn } from "../lib/utils";

export interface FilterOption {
    slug: string;
    label: string;
}

export interface FilterCapsulesBarProps {
    authors: FilterOption[];
    categories: FilterOption[];
    editions: FilterOption[];
    selectedAuthor: string;
    selectedCategory: string;
    selectedEdition: string;
    onSelectAuthor: (slug: string) => void;
    onSelectCategory: (slug: string) => void;
    onSelectEdition: (slug: string) => void;
    onResetFilters?: () => void;
    className?: string;
}

interface CapsuleConfig {
    key: "author" | "category" | "edition";
    label: string;
    emptyText: string;
    options: FilterOption[];
    selectedSlug: string;
    onSelect: (slug: string) => void;
    icon: typeof User;
}

export function FilterCapsulesBar({
    authors,
    categories,
    editions,
    selectedAuthor,
    selectedCategory,
    selectedEdition,
    onSelectAuthor,
    onSelectCategory,
    onSelectEdition,
    onResetFilters,
    className,
}: FilterCapsulesBarProps) {
    const capsules: CapsuleConfig[] = [
        {
            key: "author",
            label: "Auteur",
            emptyText: "Aucun auteur disponible",
            options: authors,
            selectedSlug: selectedAuthor,
            onSelect: onSelectAuthor,
            icon: User,
        },
        {
            key: "category",
            label: "Catégorie",
            emptyText: "Aucune catégorie disponible",
            options: categories,
            selectedSlug: selectedCategory,
            onSelect: onSelectCategory,
            icon: Tag,
        },
        {
            key: "edition",
            label: "Édition",
            emptyText: "Aucune édition disponible",
            options: editions,
            selectedSlug: selectedEdition,
            onSelect: onSelectEdition,
            icon: Building2,
        },
    ];

    const hasActiveFilter = Boolean(
        selectedAuthor || selectedCategory || selectedEdition,
    );

    return (
        <div
            className={cn(
                "relative z-30 flex flex-wrap items-center gap-2.5",
                className,
            )}
            role="group"
            aria-label="Filtrer les livres"
        >
            {capsules.map((capsule) => {
                const Icon = capsule.icon;
                const activeOption = capsule.options.find(
                    (option) => option.slug === capsule.selectedSlug,
                );
                const isActive = Boolean(activeOption);

                return (
                    <div key={capsule.key} className="filter-capsule-item">
                        <button
                            type="button"
                            aria-expanded={false}
                            aria-haspopup="listbox"
                            onClick={() => {
                                if (isActive) {
                                    capsule.onSelect("");
                                }
                            }}
                            className={cn(
                                "filter-capsule-trigger cursor-pointer border",
                                isActive
                                    ? "psyche-capsule-active border-transparent text-white"
                                    : "psyche-capsule-idle border-border/80 text-foreground hover:border-primary/40",
                            )}
                        >
                            <Icon className="h-4 w-4 shrink-0" aria-hidden="true" />
                            <span>{activeOption ? activeOption.label : capsule.label}</span>
                            {isActive ? (
                                <X
                                    className="ml-0.5 h-3.5 w-3.5 shrink-0 opacity-90"
                                    aria-hidden="true"
                                />
                            ) : null}
                        </button>

                        <div
                            role="listbox"
                            aria-label={`Choisir un filtre ${capsule.label.toLowerCase()}`}
                            className="filter-capsule-drawer"
                        >
                            <button
                                type="button"
                                role="option"
                                aria-selected={capsule.selectedSlug === ""}
                                onClick={() => capsule.onSelect("")}
                                className={cn(
                                    "flex w-full cursor-pointer items-center justify-between rounded-xl px-3 py-2 text-left text-sm transition-colors",
                                    capsule.selectedSlug === ""
                                        ? "bg-accent font-medium text-foreground"
                                        : "text-muted-foreground hover:bg-muted hover:text-foreground",
                                )}
                            >
                                <span>Tous ({capsule.label.toLowerCase()})</span>
                                {capsule.selectedSlug === "" ? (
                                    <Check className="h-4 w-4 shrink-0 text-primary" />
                                ) : null}
                            </button>

                            {capsule.options.length === 0 ? (
                                <p className="px-3 py-2 text-xs text-muted-foreground">
                                    {capsule.emptyText}
                                </p>
                            ) : (
                                <div className="mt-1 flex flex-col gap-0.5">
                                    {capsule.options.map((option) => {
                                        const selected = option.slug === capsule.selectedSlug;
                                        return (
                                            <button
                                                key={option.slug}
                                                type="button"
                                                role="option"
                                                aria-selected={selected}
                                                onClick={() => capsule.onSelect(option.slug)}
                                                className={cn(
                                                    "flex w-full cursor-pointer items-center justify-between rounded-xl px-3 py-2 text-left text-sm transition-colors",
                                                    selected
                                                        ? "bg-primary/12 font-medium text-primary"
                                                        : "text-foreground hover:bg-muted",
                                                )}
                                            >
                                                <span className="truncate">{option.label}</span>
                                                {selected ? (
                                                    <Check className="h-4 w-4 shrink-0 text-primary" />
                                                ) : null}
                                            </button>
                                        );
                                    })}
                                </div>
                            )}
                        </div>
                    </div>
                );
            })}

            {hasActiveFilter && onResetFilters ? (
                <button
                    type="button"
                    onClick={onResetFilters}
                    className="inline-flex cursor-pointer items-center gap-1 rounded-full border border-border bg-card px-3 py-1.5 text-xs font-medium text-muted-foreground transition-colors hover:border-destructive/40 hover:text-destructive"
                >
                    <X className="h-3.5 w-3.5" aria-hidden="true" />
                    Réinitialiser
                </button>
            ) : null}
        </div>
    );
}