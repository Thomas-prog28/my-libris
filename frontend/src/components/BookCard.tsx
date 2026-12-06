import { List, Pencil, Plus, Trash2 } from "lucide-react";
import { BookCover } from "./BookCover";
import { cn } from "../lib/utils";

export type BookDisplayMode = "vignettes" | "miniatures" | "liste";

interface BookCardProps {
    title: string;
    author: string;
    category: string;
    edition: string;
    summary: string;
    coverUrl?: string | null;
    variant?: "owned" | "missing";
    displayMode?: BookDisplayMode;
    index?: number;
    onEdit?: () => void;
    onRemove?: () => void;
    onAddMissing?: () => void;
    onOpenResume?: () => void;
}

const ACTION_BTN =
    "inline-flex h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-md text-muted-foreground/70 transition-colors hover:bg-secondary sm:opacity-0 sm:group-hover:opacity-100 focus-visible:opacity-100 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring";

function cardClass(isMissing: boolean, layoutClass: string) {
    return cn(
        "book-reveal group w-full min-w-0 max-w-full rounded-xl border transition-colors duration-200",
        isMissing
            ? "border-dashed border-border bg-card/70 hover:border-pop/50 hover:bg-muted/50"
            : "border-border/80 bg-card hover:border-primary/40",
        layoutClass,
    );
}

function BookCardActions({
    title,
    hidden,
    onEdit,
    onRemove,
    className,
}: {
    title: string;
    hidden: boolean;
    onEdit?: () => void;
    onRemove?: () => void;
    className?: string;
}) {
    if (hidden || (!onEdit && !onRemove)) return null;

    const buttons = (
        <>
            {onEdit && (
                <button
                    type="button"
                    onClick={onEdit}
                    aria-label={`Modifier ${title}`}
                    className={cn(ACTION_BTN, "hover:text-primary")}
                >
                    <Pencil className="h-3.5 w-3.5" />
                </button>
            )}
            {onRemove && (
                <button
                    type="button"
                    onClick={onRemove}
                    aria-label={`Retirer ${title} de la bibliothèque`}
                    className={cn(ACTION_BTN, "hover:text-destructive")}
                >
                    <Trash2 className="h-3.5 w-3.5" />
                </button>
            )}
        </>
    );

    return className ? <div className={className}>{buttons}</div> : buttons;
}

function AddMissingButton({ onClick, label, className }: { onClick?: () => void; label: string; className?: string }) {
    if (!onClick) return null;

    return (
        <button
            type="button"
            onClick={onClick}
            className={cn(
                "inline-flex h-7 cursor-pointer items-center gap-1 rounded-full border border-primary/30 bg-background px-2.5 text-xs font-medium text-primary transition-colors hover:border-primary hover:bg-primary hover:text-primary-foreground",
                className,
            )}
        >
            <Plus className="h-3.5 w-3.5" />
            {label}
        </button>
    );
}

export function BookCard({
    title,
    author,
    category,
    edition,
    summary,
    coverUrl,
    variant = "owned",
    displayMode = "vignettes",
    index = 0,
    onEdit,
    onRemove,
    onAddMissing,
    onOpenResume,
}: BookCardProps) {
    const isMissing = variant === "missing";
    const isCompact = displayMode === "miniatures";

    if (displayMode === "liste") {
        return (
            <article
                style={{ animationDelay: `${Math.min(index * 20, 150)}ms` }}
                className={cardClass(
                    isMissing,
                    "flex flex-col gap-2 px-4 py-2.5 sm:flex-row sm:items-center sm:justify-between sm:gap-3",
                )}
            >
                <div className="flex min-w-0 flex-1 items-start gap-3 sm:items-center">
                    <List
                        className="mt-1 h-4 w-4 shrink-0 text-muted-foreground/70 sm:mt-0"
                        aria-hidden="true"
                    />
                    <div className="flex min-w-0 flex-1 flex-col gap-0.5 sm:flex-row sm:flex-wrap sm:items-baseline sm:gap-x-2">
                        <h3 className="font-serif text-base font-semibold leading-snug text-foreground sm:truncate">
                            {title}
                        </h3>
                        <span className="text-xs text-muted-foreground sm:truncate">
                            {author}
                            <span aria-hidden="true" className="mx-1 opacity-45">·</span>
                            <span className="edition-name">{edition}</span>
                        </span>
                    </div>
                </div>

                <div className="flex items-center justify-between gap-2 pl-7 sm:shrink-0 sm:justify-end sm:gap-1.5 sm:pl-0">
                    <span
                        className={cn(
                            "genre-pill px-2 py-0.5 text-[11px] sm:px-3 sm:py-1 sm:text-xs",
                            isMissing && "opacity-80",
                        )}
                    >
                        {category}
                    </span>
                    <div className="flex shrink-0 items-center gap-1.5">
                        {isMissing && <AddMissingButton onClick={onAddMissing} label="Ajouter" />}
                        <BookCardActions title={title} hidden={isMissing} onEdit={onEdit} onRemove={onRemove} />
                    </div>
                </div>
            </article>
        );
    }

    const titleNode = (
        <h3
            className={cn(
                "font-serif font-semibold leading-snug text-foreground",
                isCompact ? "mt-0.5 line-clamp-1 text-base sm:text-lg" : "mt-1 text-xl sm:text-2xl",
            )}
        >
            {title}
        </h3>
    );

    const summaryClass = cn(
        "min-w-0 max-w-full break-words text-muted-foreground",
        isCompact ? "line-clamp-1 text-xs" : "mt-2 line-clamp-3 text-sm leading-relaxed",
    );

    return (
        <article
            style={{ animationDelay: `${Math.min(index * (isCompact ? 30 : 45), isCompact ? 180 : 240)}ms` }}
            className={cardClass(
                isMissing,
                isCompact
                    ? "relative flex flex-col justify-between gap-2.5 px-4 py-3.5"
                    : "relative flex items-start gap-4 p-4 sm:gap-5 sm:p-5",
            )}
        >
            {!isCompact && (
                <BookCover
                    title={title}
                    author={author}
                    edition={edition}
                    muted={isMissing}
                    className="w-20 sm:w-24"
                    coverUrl={coverUrl ?? undefined}
                />
            )}

            <div className={cn("flex min-w-0 flex-1 flex-col", isCompact && "justify-between gap-2.5")}>
                <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0 flex-1">
                        <p className={cn("text-xs font-medium tracking-wide text-muted-foreground", isCompact && "truncate")}>
                            <span>{author}</span>
                            <span aria-hidden="true" className="mx-1.5 opacity-45">·</span>
                            <span className="edition-name">{edition}</span>
                        </p>
                        {isCompact && titleNode}
                    </div>

                    <BookCardActions
                        title={title}
                        hidden={isMissing}
                        onEdit={onEdit}
                        onRemove={onRemove}
                        className={cn("-mr-1 flex shrink-0 items-center gap-0.5", isCompact ? "-mt-0.5" : "-mt-1")}
                    />
                </div>

                {!isCompact && titleNode}

                {(!isCompact || summary) && (
                    onOpenResume ? (
                        <button
                            type="button"
                            onClick={onOpenResume}
                            title="Lire le résumé complet"
                            className={cn(summaryClass, "cursor-pointer text-left transition-colors hover:text-primary")}
                        >
                            {summary}
                        </button>
                    ) : (
                        <p className={summaryClass}>{summary}</p>
                    )
                )}

                <div className={cn("flex flex-wrap items-center justify-between gap-2", isCompact ? "pt-0.5" : "mt-3.5 pt-1")}>
                    <span className={cn("genre-pill", isMissing && "opacity-80")}>{category}</span>
                    {isMissing && (
                        <AddMissingButton
                            onClick={onAddMissing}
                            label={isCompact ? "Ajouter" : "Ajouter à ma bibliothèque"}
                            className={isCompact ? undefined : "px-3"}
                        />
                    )}
                </div>
            </div>
        </article>
    );
}
