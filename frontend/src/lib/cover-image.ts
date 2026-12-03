export async function compressCoverFile(
    file: File,
    maxWidth = 800,
    quality = 0.8,
): Promise<{ base64: string; mimeType: string; previewDataUrl: string }> {
    const dataUrl = await new Promise<string>((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => {
            if (typeof reader.result === "string") resolve(reader.result);
            else reject(new Error("Lecture de l'image impossible."));
        };
        reader.onerror = () => reject(new Error("Erreur de lecture du fichier."));
        reader.readAsDataURL(file);
    });

    const img = await new Promise<HTMLImageElement>((resolve, reject) => {
        const image = new Image();
        image.onload = () => resolve(image);
        image.onerror = () => reject(new Error("Format d'image non supporté."));
        image.src = dataUrl;
    });

    const ratio = img.width > maxWidth ? maxWidth / img.width : 1;
    const targetWidth = Math.max(1, Math.round(img.width * ratio));
    const targetHeight = Math.max(1, Math.round(img.height * ratio));

    const canvas = document.createElement("canvas");
    canvas.width = targetWidth;
    canvas.height = targetHeight;

    const ctx = canvas.getContext("2d");
    if (!ctx) {
        const commaIdx = dataUrl.indexOf(",");
        return {
            base64: commaIdx >= 0 ? dataUrl.slice(commaIdx + 1) : dataUrl,
            mimeType: file.type || "image/jpeg",
            previewDataUrl: dataUrl,
        };
    }

    ctx.drawImage(img, 0, 0, targetWidth, targetHeight);
    const compressedDataUrl = canvas.toDataURL("image/jpeg", quality);
    const commaIndex = compressedDataUrl.indexOf(",");

    return {
        base64: commaIndex >= 0 ? compressedDataUrl.slice(commaIndex + 1) : compressedDataUrl,
        mimeType: "image/jpeg",
        previewDataUrl: compressedDataUrl,
    };
}