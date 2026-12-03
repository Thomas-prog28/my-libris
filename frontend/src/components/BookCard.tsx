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
    const isList = displayMode === "liste";

    if (isList) {
        return (
            <article
                style={{ animationDelay: `${Math.min(index * 20, 150)}ms` }}
                className={cn(
                    "book-reveal group flex items-center justify-between gap-3 rounded-xl border px-4 py-2.5 transition-colors duration-200",
                    isMissing
                        ? "border-dashed border-border bg-card/70 hover:border-pop/50 hover:bg-muted/50"
                        : "border-border/80 bg-card hover:border-primary/40",
                )}
            >
                <div className="flex min-w-0 flex-1 items-center gap-3">
                    <List
                        className="h-4 w-4 shrink-0 text-muted-foreground/70"
                        aria-hidden="true"
                    />

                    <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-baseline gap-x-2 gap-y-0.5">
                            <h3 className="truncate font-serif text-base font-semibold text-foreground">
                                {title}
                            </h3>
                            <span className="truncate text-xs text-muted-foreground">
                                {author}
                                <span aria-hidden="true" className="mx-1 opacity-45">
                                    ·
                                </span>
                                <span className="edition-name">{edition}</span>
                            </span>
                        </div>
                    </div>
                </div>

                <div className="flex shrink-0 items-center gap-1.5">
                    <span
                        className={cn(
                            "genre-pill hidden sm:inline-flex",
                            isMissing && "opacity-80",
                        )}
                    >
                        {category}
                    </span>

                    {isMissing && onAddMissing ? (
                        <button
                            type="button"
                            onClick={onAddMissing}
                            className="inline-flex h-7 cursor-pointer items-center gap-1 rounded-full border border-primary/30 bg-background px-2.5 text-xs font-medium text-primary transition-colors hover:border-primary hover:bg-primary hover:text-primary-foreground"
                        >
                            <Plus className="h-3.5 w-3.5" />
                            Ajouter
                        </button>
                    ) : null}

                    {!isMissing && onEdit ? (
                        <button
                            type="button"
                            onClick={onEdit}
                            aria-label={`Modifier ${title}`}
                            className="inline-flex h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-md text-muted-foreground/70 transition-colors hover:bg-secondary hover:text-primary sm:opacity-0 sm:group-hover:opacity-100 focus-visible:opacity-100 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
                        >
                            <Pencil className="h-3.5 w-3.5" />
                        </button>
                    ) : null}

                    {!isMissing && onRemove ? (
                        <button
                            type="button"
                            onClick={onRemove}
                            aria-label={`Retirer ${title} de la bibliothèque`}
                            className="inline-flex h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-md text-muted-foreground/70 transition-colors hover:bg-secondary hover:text-destructive sm:opacity-0 sm:group-hover:opacity-100 focus-visible:opacity-100 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
                        >
                            <Trash2 className="h-3.5 w-3.5" />
                        </button>
                    ) : null}
                </div>
            </article>
        );
    }

    if (isCompact) {
        return (
            <article
                style={{ animationDelay: `${Math.min(index * 30, 180)}ms` }}
                className={cn(
                    "book-reveal group relative flex flex-col justify-between gap-2.5 rounded-xl border px-4 py-3.5 transition-colors duration-200",
                    isMissing
                        ? "border-dashed border-border bg-card/70 hover:border-pop/50 hover:bg-muted/50"
                        : "border-border/80 bg-card hover:border-primary/40",
                )}
            >
                <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0 flex-1">
                        <p className="truncate text-xs font-medium tracking-wide text-muted-foreground">
                            <span>{author}</span>
                            <span aria-hidden="true" className="mx-1.5 opacity-45">
                                ·
                            </span>
                            <span className="edition-name">{edition}</span>
                        </p>

                        <h3 className="mt-0.5 line-clamp-1 font-serif text-base font-semibold leading-snug text-foreground sm:text-lg">
                            {title}
                        </h3>
                    </div>

                    {!isMissing && (onEdit || onRemove) ? (
                        <div className="-mr-1 -mt-0.5 flex shrink-0 items-center gap-0.5">
                            {onEdit ? (
                                <button
                                    type="button"
                                    onClick={onEdit}
                                    aria-label={`Modifier ${title}`}
                                    className="inline-flex h-7 w-7 cursor-pointer items-center justify-center rounded-md text-muted-foreground/70 transition-colors hover:bg-secondary hover:text-primary sm:opacity-0 sm:group-hover:opacity-100 focus-visible:opacity-100 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
                                >
                                    <Pencil className="h-3.5 w-3.5" />
                                </button>
                            ) : null}

                            {onRemove ? (
                                <button
                                    type="button"
                                    onClick={onRemove}
                                    aria-label={`Retirer ${title} de la bibliothèque`}
                                    className="inline-flex h-7 w-7 cursor-pointer items-center justify-center rounded-md text-muted-foreground/70 transition-colors hover:bg-secondary hover:text-destructive sm:opacity-0 sm:group-hover:opacity-100 focus-visible:opacity-100 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
                                >
                                    <Trash2 className="h-3.5 w-3.5" />
                                </button>
                            ) : null}
                        </div>
                    ) : null}
                </div>

                {summary ? (
                    onOpenResume ? (
                        <button
                            type="button"
                            onClick={onOpenResume}
                            title="Lire le résumé complet"
                            className="line-clamp-1 cursor-pointer text-left text-xs text-muted-foreground underline decoration-primary/50 underline-offset-2 transition-colors hover:text-primary"
                        >
                            {summary}
                        </button>
                    ) : (
                        <p className="line-clamp-1 text-xs text-muted-foreground">
                            {summary}
                        </p>
                    )
                ) : null}

                <div className="flex flex-wrap items-center justify-between gap-2 pt-0.5">
                    <span
                        className={cn(
                            "genre-pill",
                            isMissing && "opacity-80",
                        )}
                    >
                        {category}
                    </span>

                    {isMissing && onAddMissing ? (
                        <button
                            type="button"
                            onClick={onAddMissing}
                            className="inline-flex h-7 cursor-pointer items-center gap-1 rounded-full border border-primary/30 bg-background px-2.5 text-xs font-medium text-primary transition-colors hover:border-primary hover:bg-primary hover:text-primary-foreground"
                        >
                            <Plus className="h-3.5 w-3.5" />
                            Ajouter
                        </button>
                    ) : null}
                </div>
            </article>
        );
    }

    return (
        <article
            style={{ animationDelay: `${Math.min(index * 45, 240)}ms` }}
            className={cn(
                "book-reveal group relative flex items-start gap-4 rounded-xl border p-4 transition-colors duration-200 sm:gap-5 sm:p-5",
                isMissing
                    ? "border-dashed border-border bg-card/70 hover:border-pop/50 hover:bg-muted/50"
                    : "border-border/80 bg-card hover:border-primary/40",
            )}
        >
            <BookCover
                title={title}
                author={author}
                edition={edition}
                muted={isMissing}
                className="w-20 sm:w-24"
                {...(coverUrl ? { coverUrl } : {})}
            />

            <div className="flex min-w-0 flex-1 flex-col">
                <div className="flex items-start justify-between gap-2">
                    <p className="text-xs font-medium tracking-wide text-muted-foreground">
                        <span>{author}</span>
                        <span aria-hidden="true" className="mx-1.5 opacity-45">
                            ·
                        </span>
                        <span className="edition-name">{edition}</span>
                    </p>

                    {!isMissing && (onEdit || onRemove) ? (
                        <div className="-mr-1 -mt-1 flex shrink-0 items-center gap-0.5">
                            {onEdit ? (
                                <button
                                    type="button"
                                    onClick={onEdit}
                                    aria-label={`Modifier ${title}`}
                                    className="inline-flex h-7 w-7 cursor-pointer items-center justify-center rounded-md text-muted-foreground/70 transition-colors hover:bg-secondary hover:text-primary sm:opacity-0 sm:group-hover:opacity-100 focus-visible:opacity-100 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
                                >
                                    <Pencil className="h-3.5 w-3.5" />
                                </button>
                            ) : null}

                            {onRemove ? (
                                <button
                                    type="button"
                                    onClick={onRemove}
                                    aria-label={`Retirer ${title} de la bibliothèque`}
                                    className="inline-flex h-7 w-7 cursor-pointer items-center justify-center rounded-md text-muted-foreground/70 transition-colors hover:bg-secondary hover:text-destructive sm:opacity-0 sm:group-hover:opacity-100 focus-visible:opacity-100 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
                                >
                                    <Trash2 className="h-3.5 w-3.5" />
                                </button>
                            ) : null}
                        </div>
                    ) : null}
                </div>

                <h3 className="mt-1 font-serif text-xl font-semibold leading-snug text-foreground sm:text-2xl">
                    {title}
                </h3>

                {onOpenResume ? (
                    <button
                        type="button"
                        onClick={onOpenResume}
                        title="Lire le résumé complet"
                        className="mt-2 line-clamp-3 cursor-pointer text-left text-sm leading-relaxed text-muted-foreground underline decoration-primary/50 underline-offset-2 transition-colors hover:text-primary"
                    >
                        {summary}
                    </button>
                ) : (
                    <p className="mt-2 line-clamp-3 text-sm leading-relaxed text-muted-foreground">
                        {summary}
                    </p>
                )}

                <div className="mt-3.5 flex flex-wrap items-center justify-between gap-2 pt-1">
                    <span
                        className={cn(
                            "genre-pill",
                            isMissing && "opacity-80",
                        )}
                    >
                        {category}
                    </span>

                    {isMissing && onAddMissing ? (
                        <button
                            type="button"
                            onClick={onAddMissing}
                            className="inline-flex h-7 cursor-pointer items-center gap-1 rounded-full border border-primary/30 bg-background px-3 text-xs font-medium text-primary transition-colors hover:border-primary hover:bg-primary hover:text-primary-foreground"
                        >
                            <Plus className="h-3.5 w-3.5" />
                            Ajouter à ma bibliothèque
                        </button>
                    ) : null}
                </div>
            </div>
        </article>
    );
}