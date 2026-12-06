import { useCallback, useEffect, useRef, useState, type ChangeEvent } from "react";
import { Barcode, Camera, Loader2, Sparkles, Trash2 } from "lucide-react";
import { identifierLivreParIa, type LivreSuggestionIa } from "../lib/books-api";
import { compressCoverFile } from "../lib/cover-image";

interface BookLookupSectionProps {
  membreSlug: string;
  isbn: string;
  onIsbnChange: (value: string) => void;
  disabled?: boolean;
  onSuggestion: (suggestion: LivreSuggestionIa) => void;
  onPhotoCaptured: (photo: { base64: string; mimeType: string } | null) => void;
  onError: (message: string | null) => void;
}

type BarcodeDetectorCtor = new (opts?: { formats?: string[] }) => {
  detect: (source: HTMLVideoElement) => Promise<Array<{ rawValue?: string }>>;
};

export function BookLookupSection({
  membreSlug,
  isbn,
  onIsbnChange,
  disabled = false,
  onSuggestion,
  onPhotoCaptured,
  onError,
}: BookLookupSectionProps) {
  const [photoPreviewUrl, setPhotoPreviewUrl] = useState<string | null>(null);
  const [iaLoading, setIaLoading] = useState(false);
  const [iaMessage, setIaMessage] = useState<string | null>(null);
  const [cameraActive, setCameraActive] = useState(false);

  const coverInputRef = useRef<HTMLInputElement | null>(null);
  const videoRef = useRef<HTMLVideoElement | null>(null);
  const iaLoadingRef = useRef(false);

  const callbacksRef = useRef({ onIsbnChange, onSuggestion, onError });
  useEffect(() => {
    callbacksRef.current = { onIsbnChange, onSuggestion, onError };
  });

  const runAiLookup = useCallback(
    async (input: { isbn?: string; imageBase64?: string; imageMimeType?: string }) => {
      if (iaLoadingRef.current) return;

      iaLoadingRef.current = true;
      setIaLoading(true);
      callbacksRef.current.onError(null);
      setIaMessage("Recherche en cours...");

      try {
        const suggestion = await identifierLivreParIa(membreSlug, input);
        callbacksRef.current.onSuggestion(suggestion);
        setIaMessage("Champs remplis automatiquement. Vérifie puis valide.");
      } catch (err) {
        setIaMessage(null);
        callbacksRef.current.onError(
          err instanceof Error ? err.message : "Erreur lors de la recherche.",
        );
      } finally {
        iaLoadingRef.current = false;
        setIaLoading(false);
      }
    },
    [membreSlug],
  );

  useEffect(() => {
    if (!cameraActive || !videoRef.current) return;

    let cancelled = false;
    let rafId = 0;
    let stream: MediaStream | null = null;

    const startScan = async () => {
      try {
        stream = await navigator.mediaDevices.getUserMedia({
          video: { facingMode: { ideal: "environment" } },
          audio: false,
        });

        if (cancelled) {
          stream.getTracks().forEach((t) => t.stop());
          return;
        }

        if (videoRef.current) {
          videoRef.current.srcObject = stream;
          await videoRef.current.play();
        }

        const Detector = (window as unknown as { BarcodeDetector?: BarcodeDetectorCtor })
          .BarcodeDetector;

        if (!Detector) {
          setIaMessage("Caméra ouverte : capture une photo du code-barres ou saisis l'ISBN.");
          return;
        }

        const detector = new Detector({
          formats: ["ean_13", "ean_8", "upc_a", "upc_e", "code_128"],
        });

        const tick = async () => {
          if (cancelled || !videoRef.current) return;
          try {
            const codes = await detector.detect(videoRef.current);
            const found = codes.find((c) => typeof c.rawValue === "string" && c.rawValue.trim() !== "");
            if (found?.rawValue) {
              const cleaned = found.rawValue.replace(/[^0-9Xx]/g, "");
              callbacksRef.current.onIsbnChange(cleaned);
              setCameraActive(false);
              await runAiLookup({ isbn: cleaned });
              return;
            }
          } catch {
            // Continue le scan
          }
          rafId = window.requestAnimationFrame(tick);
        };

        rafId = window.requestAnimationFrame(tick);
      } catch {
        callbacksRef.current.onError("Impossible d'accéder à la caméra.");
        setCameraActive(false);
      }
    };

    void startScan();

    return () => {
      cancelled = true;
      if (rafId) window.cancelAnimationFrame(rafId);
      stream?.getTracks().forEach((t) => t.stop());
    };
  }, [cameraActive, runAiLookup]);

  const handleCoverPhotoChange = async (e: ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    e.target.value = "";
    if (!file) return;

    try {
      const compressed = await compressCoverFile(file);
      setPhotoPreviewUrl(compressed.previewDataUrl);
      onPhotoCaptured({ base64: compressed.base64, mimeType: compressed.mimeType });

      await runAiLookup({
        isbn: isbn.trim() || undefined,
        imageBase64: compressed.base64,
        imageMimeType: compressed.mimeType,
      });
    } catch (err) {
      onError(err instanceof Error ? err.message : "Erreur de lecture de la photo.");
    }
  };

  const clearPhoto = () => {
    setPhotoPreviewUrl(null);
    onPhotoCaptured(null);
  };

  const triggerIsbnLookup = () => {
    if (!iaLoading && !disabled && isbn.trim()) {
      void runAiLookup({ isbn: isbn.trim() });
    }
  };

  return (
    <div className="mb-5 min-w-0 max-w-full space-y-3 rounded-xl border border-primary/25 bg-primary/5 p-3 sm:p-3.5">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <span className="inline-flex min-w-0 items-center gap-1.5 text-xs font-semibold text-primary">
          <Sparkles className="h-3.5 w-3.5 shrink-0" />
          <span className="truncate">Pré-remplissage ISBN &amp; IA couverture</span>
        </span>

        <input
          ref={coverInputRef}
          type="file"
          accept="image/*"
          capture="environment"
          onChange={handleCoverPhotoChange}
          className="hidden"
        />

        <button
          type="button"
          disabled={iaLoading || disabled}
          onClick={() => coverInputRef.current?.click()}
          className="inline-flex h-8 max-w-full shrink-0 cursor-pointer items-center gap-1.5 rounded-full bg-primary px-3 text-xs font-medium text-primary-foreground transition hover:bg-primary/90 disabled:opacity-60"
        >
          {iaLoading ? (
            <Loader2 className="h-3.5 w-3.5 shrink-0 animate-spin" />
          ) : (
            <Camera className="h-3.5 w-3.5 shrink-0" />
          )}
          <span className="truncate">Photo 1re de couverture</span>
        </button>
      </div>

      <div className="flex min-w-0 max-w-full flex-wrap items-center gap-2">
        <div className="relative min-w-0 flex-1 basis-36">
          <Barcode className="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
          <input
            type="text"
            value={isbn}
            onChange={(e) => onIsbnChange(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === "Enter") {
                e.preventDefault();
                triggerIsbnLookup();
              }
            }}
            placeholder="ISBN ou code-barres"
            className="h-8 w-full max-w-full min-w-0 rounded-lg border border-input bg-background pl-8 pr-2.5 text-xs focus:border-primary focus:outline-none"
          />
        </div>

        <button
          type="button"
          disabled={iaLoading || disabled || !isbn.trim()}
          onClick={triggerIsbnLookup}
          className="inline-flex h-8 shrink-0 cursor-pointer items-center gap-1 rounded-lg border border-primary/35 bg-background px-2.5 text-xs font-medium text-primary transition hover:bg-primary hover:text-primary-foreground disabled:cursor-not-allowed disabled:opacity-50"
        >
          <span>Lire ISBN</span>
        </button>

        <button
          type="button"
          disabled={iaLoading || disabled}
          onClick={() => setCameraActive((prev) => !prev)}
          className="inline-flex h-8 shrink-0 cursor-pointer items-center gap-1 rounded-lg border border-input bg-background px-2.5 text-xs font-medium text-muted-foreground transition hover:border-primary hover:text-primary disabled:opacity-50"
        >
          <span>{cameraActive ? "Fermer caméra" : "Scanner ISBN"}</span>
        </button>
      </div>

      {photoPreviewUrl && (
        <div className="flex items-center justify-between gap-3 rounded-lg border border-border/80 bg-background/80 p-2">
          <div className="flex min-w-0 items-center gap-2.5">
            <img
              src={photoPreviewUrl}
              alt="Aperçu de la photo prise"
              className="h-14 w-10 shrink-0 rounded border border-border object-cover"
            />
            <p className="text-[11px] leading-snug text-muted-foreground">
              Photo prête (utilisée en secours si aucune couverture propre n&apos;est trouvée en ligne).
            </p>
          </div>
          <button
            type="button"
            onClick={clearPhoto}
            disabled={disabled}
            aria-label="Retirer la photo"
            className="inline-flex h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-md text-muted-foreground transition hover:bg-muted hover:text-destructive"
          >
            <Trash2 className="h-3.5 w-3.5" />
          </button>
        </div>
      )}

      {cameraActive && (
        <div className="overflow-hidden rounded-lg border border-border bg-black">
          <video ref={videoRef} playsInline muted className="max-h-48 w-full object-cover" />
        </div>
      )}

      {iaMessage && <p className="text-xs font-medium text-primary">{iaMessage}</p>}
    </div>
  );
}
