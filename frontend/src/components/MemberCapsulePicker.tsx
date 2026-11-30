import { useRef, useState, type TouchEvent, type WheelEvent } from "react";
import { ArrowRight } from "lucide-react";
import type { Membre } from "../lib/members-api";
import { cn } from "../lib/utils";

function getInitial(name: string): string {
    return name.trim().charAt(0).toUpperCase() || "?";
}

function getCapsuleOpacityClass(distanceFromFocus: number): string {
    if (distanceFromFocus === 0) return "opacity-100 scale-100";
    if (distanceFromFocus === 1) return "opacity-45 scale-[0.98] hover:opacity-85";
    return "opacity-20 scale-[0.96] hover:opacity-80";
}

export interface MemberCapsulePickerProps {
    membres: Membre[];
    onSelectMembre: (slug: string) => void;
}

export function MemberCapsulePicker({
    membres,
    onSelectMembre,
}: MemberCapsulePickerProps) {
    const [focusIndex, setFocusIndex] = useState(0);
    const wheelLockRef = useRef(0);
    const touchStartYRef = useRef<number | null>(null);

    const stepIndex = (delta: number) => {
        if (membres.length <= 1) return;
        setFocusIndex((prev) => {
            const next = prev + delta;
            if (next < 0) return 0;
            if (next >= membres.length) return membres.length - 1;
            return next;
        });
    };

    const handleWheel = (e: WheelEvent<HTMLDivElement>) => {
        if (membres.length <= 1) return;

        const now = Date.now();
        if (now - wheelLockRef.current < 160) return;
        if (Math.abs(e.deltaY) < 8) return;

        wheelLockRef.current = now;
        stepIndex(e.deltaY > 0 ? 1 : -1);
    };

    const handleTouchStart = (e: TouchEvent<HTMLDivElement>) => {
        touchStartYRef.current = e.touches[0]?.clientY ?? null;
    };

    const handleTouchMove = (e: TouchEvent<HTMLDivElement>) => {
        if (touchStartYRef.current === null || membres.length <= 1) return;
        const currentY = e.touches[0]?.clientY;
        if (currentY === undefined) return;

        const diff = touchStartYRef.current - currentY;
        if (Math.abs(diff) > 36) {
            stepIndex(diff > 0 ? 1 : -1);
            touchStartYRef.current = currentY;
        }
    };

    const handleTouchEnd = () => {
        touchStartYRef.current = null;
    };

    if (membres.length === 0) {
        return (
            <p className="text-center text-sm text-muted-foreground">
                Aucun profil disponible en base.
            </p>
        );
    }

    const windowSize = Math.min(3, membres.length);
    const startIndex =
        membres.length <= 3
            ? 0
            : Math.max(0, Math.min(focusIndex - 1, membres.length - windowSize));
    const visibleEntries = membres
        .slice(startIndex, startIndex + windowSize)
        .map((membre, offset) => ({
            membre,
            realIndex: startIndex + offset,
        }));

    return (
        <div
            onWheel={handleWheel}
            onTouchStart={handleTouchStart}
            onTouchMove={handleTouchMove}
            onTouchEnd={handleTouchEnd}
            role="listbox"
            aria-label="Choisir un profil utilisateur"
            className="mx-auto flex w-full max-w-xl select-none flex-col gap-4 py-2"
        >
            {visibleEntries.map(({ membre, realIndex }) => {
                const distance = Math.abs(realIndex - focusIndex);
                const isFocused = realIndex === focusIndex;

                return (
                    <button
                        key={membre.id}
                        type="button"
                        role="option"
                        aria-selected={isFocused}
                        onMouseEnter={() => setFocusIndex(realIndex)}
                        onClick={() => onSelectMembre(membre.slug)}
                        className={cn(
                            "group flex w-full cursor-pointer items-center justify-between gap-4 rounded-full px-7 py-4 text-left transition-all duration-300 ease-out",
                            isFocused
                                ? "psyche-capsule-active text-white"
                                : "psyche-capsule-idle text-foreground",
                            getCapsuleOpacityClass(distance),
                        )}
                    >
                        <span className="flex min-w-0 items-center gap-4">
                            <span
                                className={cn(
                                    "flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-base font-extrabold shadow-md",
                                    isFocused
                                        ? "bg-white/20 text-white backdrop-blur-xs"
                                        : "bg-primary text-primary-foreground",
                                )}
                            >
                                {getInitial(membre.prenom)}
                            </span>
                            <span className="truncate font-psyche text-xl font-bold tracking-wide sm:text-2xl">
                                {membre.prenom}
                            </span>
                        </span>

                        <ArrowRight
                            className={cn(
                                "h-5 w-5 shrink-0 transition-transform duration-200 group-hover:translate-x-1",
                                isFocused ? "text-white" : "text-primary",
                            )}
                        />
                    </button>
                );
            })}
        </div>
    );
}