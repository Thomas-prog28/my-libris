import { useEffect, useRef, type FocusEvent } from "react";
import { Check, ChevronDown, X, type LucideIcon } from "lucide-react";
import { cn } from "../lib/utils";

export type FilterCapsuleKey = "auteur" | "categorie" | "edition";

export interface FilterCapsuleOption {
    slug: string;
    label: string;
}

export interface FilterCapsuleDropdownProps {
    filterKey: FilterCapsuleKey;
    label: string;
    emptyLabel: string;
    icon: LucideIcon;
    options: FilterCapsuleOption[];
    selectedSlug: string;
    isOpen: boolean;
    onToggleOpen: (key: FilterCapsuleKey | null) => void;
    onChange: (slug: string) => void;
}

export function FilterCapsuleDropdown({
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
    const containerRef = useRef<HTMLDivElement>(null);
    const closeTimeoutRef = useRef<number | null>(null);

    const clearCloseTimeout = () => {
        if (closeTimeoutRef.current !== null) {
            window.clearTimeout(closeTimeoutRef.current);
            closeTimeoutRef.current = null;
        }
    };

    useEffect(() => {
        return () => {
            clearCloseTimeout();
        };
    }, []);

    const handleMouseEnter = () => {
        if (!window.matchMedia("(hover: hover)").matches) return;
        clearCloseTimeout();
        onToggleOpen(filterKey);
    };

    const handleMouseLeave = () => {
        if (!window.matchMedia("(hover: hover)").matches) return;
        clearCloseTimeout();
        closeTimeoutRef.current = window.setTimeout(() => {
            if (isOpen) {
                onToggleOpen(null);
            }
        }, 140);
    };

    const handleBlur = (e: FocusEvent<HTMLDivElement>) => {
        if (!e.currentTarget.contains(e.relatedTarget)) {
            clearCloseTimeout();
            onToggleOpen(null);
        }
    };

    const selectedOption = options.find((opt) => opt.slug === selectedSlug) ?? null;
    const isActive = Boolean(selectedOption);

    const handleTriggerClick = () => {
        clearCloseTimeout();
        if (isActive) {
            onChange("");
            onToggleOpen(null);
            return;
        }
        onToggleOpen(isOpen ? null : filterKey);
    };

    return (
        <div
            ref={containerRef}
            onMouseEnter={handleMouseEnter}
            onMouseLeave={handleMouseLeave}
            onBlur={handleBlur}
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
                className={cn(
                    "absolute left-0 top-full z-50 pt-2 w-60 max-w-[calc(100vw-3rem)] origin-top transition-all duration-200 ease-out",
                    isOpen
                        ? "pointer-events-auto translate-y-0 scale-100 opacity-100"
                        : "pointer-events-none -translate-y-2 scale-95 opacity-0",
                )}
            >
                <div
                    role="listbox"
                    aria-label={`Filtrer par ${label.toLowerCase()}`}
                    className="rounded-2xl border border-border bg-popover p-1.5 shadow-2xl"
                >
                    <div className="flex max-h-64 flex-col gap-0.5 overflow-y-auto">
                        <button
                            type="button"
                            role="option"
                            aria-selected={selectedSlug === ""}
                            onClick={() => {
                                clearCloseTimeout();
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
                                            clearCloseTimeout();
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
        </div>
    );
}