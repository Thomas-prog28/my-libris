import { useEffect, useState } from "react";
import { cn } from "../lib/utils";

interface BookCoverProps {
  title: string;
  author: string;
  edition: string;
  coverUrl?: string;
  muted?: boolean;
  className?: string;
}

export function BookCover({
  title,
  author,
  edition,
  coverUrl,
  muted = false,
  className,
}: BookCoverProps) {
  const [failed, setFailed] = useState(false);
  
  useEffect(() => {
    setFailed(false);
  }, [coverUrl]);

  const showImage = Boolean(coverUrl) && !failed;

  return (
    <div
      className={cn(
        "book-cover aspect-2/3 shrink-0 select-none border border-border/80 bg-cover-paper",
        muted && "opacity-90 saturate-[0.82]",
        className,
      )}
    >
      {showImage && coverUrl ? (
        <img
          src={coverUrl}
          alt={`Couverture de ${title}`}
          loading="lazy"
          onError={() => setFailed(true)}
          className="h-full w-full object-cover"
        />
      ) : (
        <div className="flex h-full w-full flex-col justify-between bg-cover-paper p-2.5 text-center text-cover-ink">
          <div className="flex h-full flex-col justify-between border border-primary/40 px-2 py-2.5">
            <span className="line-clamp-2 text-[9px] font-medium uppercase tracking-[0.14em] text-muted-foreground">
              {author}
            </span>
            <span className="line-clamp-3 font-serif text-sm font-semibold leading-tight text-cover-ink">
              {title}
            </span>
            <span className="line-clamp-1 border-t border-primary/40 pt-1.5 text-[7.5px] uppercase tracking-[0.09em] text-primary">
              {edition}
            </span>
          </div>
        </div>
      )}
    </div>
  );
}