import { Plus, Trash2 } from "lucide-react";
import { BookCover } from "./BookCover";
import { cn } from "../lib/utils";

interface BookCardProps {
    title: string;
    author: string;
    category: string;
    edition: string;
    summary: string;
    coverUrl?: string | null;
    variant?: "owned" | "missing";
    index?: number;
    onRemove?: () => void;
    onAddMissing?: () => void;
}

export function BookCard({
    title,
    author,
    category,
    edition,
    summary,
    coverUrl,
    variant = "owned",
    index = 0,
    onRemove,
    onAddMissing,
}: BookCardProps) {
    const isMissing = variant === "missing";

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
                        <span className="text-pop">{edition}</span>
                    </p>

                    {!isMissing && onRemove ? (
                        <button
                            type="button"
                            onClick={onRemove}
                            aria-label={`Retirer ${title} de la bibliothèque`}
                            className="-mr-1 -mt-1 inline-flex h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-md text-muted-foreground/70 transition-colors hover:bg-secondary hover:text-destructive sm:opacity-0 sm:group-hover:opacity-100 focus-visible:opacity-100 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
                        >
                            <Trash2 className="h-3.5 w-3.5" />
                        </button>
                    ) : null}
                </div>

                <h3 className="mt-1 font-serif text-xl font-semibold leading-snug text-foreground sm:text-2xl">
                    {title}
                </h3>

                <p className="mt-2 line-clamp-3 text-sm leading-relaxed text-muted-foreground">
                    {summary}
                </p>

                <div className="mt-3.5 flex flex-wrap items-center justify-between gap-2 pt-1">
                    <span
                        className={cn(
                            "inline-flex items-center rounded-full genre-pill px-3 py-1 text-xs font-medium]",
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