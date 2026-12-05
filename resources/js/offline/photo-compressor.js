export const MAX_PHOTO_BYTES = 5 * 1024 * 1024;
const ALLOWED_MIME = ['image/jpeg', 'image/jpg', 'image/png'];
const ALLOWED_EXT = ['.jpg', '.jpeg', '.png'];
const MAX_DIMENSION = 1600;
const JPEG_QUALITY = 0.82;

export function validatePhotoFile(file) {
    if (!file) {
        throw new Error('File foto bukti wajib dilampirkan.');
    }

    if (file.size === 0) {
        throw new Error('Berkas gambar tidak valid atau rusak');
    }

    const nameLower = String(file.name || '').toLowerCase();
    const hasValidExt = ALLOWED_EXT.some((ext) => nameLower.endsWith(ext));
    const hasValidMime = ALLOWED_MIME.includes(String(file.type || '').toLowerCase());

    if (!hasValidExt && !hasValidMime) {
        throw new Error('Format berkas harus berupa JPG, JPEG, atau PNG');
    }

    if (file.size > MAX_PHOTO_BYTES) {
        throw new Error('Ukuran berkas maksimal adalah 5 MB');
    }
}

export async function validateAndCompressPhoto(file) {
    validatePhotoFile(file);

    const outputMime = String(file.type || '').toLowerCase() === 'image/png' ? 'image/png' : 'image/jpeg';

    const imageBitmap = await loadImageElement(file);
    const { width, height } = calculateTargetSize(imageBitmap.naturalWidth || imageBitmap.width, imageBitmap.naturalHeight || imageBitmap.height);

    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const context = canvas.getContext('2d');
    if (!context) {
        const fallbackBlob = new Blob([file], { type: outputMime });
        return {
            blob: fallbackBlob,
            mimeType: outputMime,
            fileSize: fallbackBlob.size,
            fileName: file.name || 'foto-lapangan.jpg',
        };
    }

    context.drawImage(imageBitmap, 0, 0, width, height);

    const encodedBlob = await new Promise((resolve) => {
        canvas.toBlob(
            (blob) => resolve(blob),
            outputMime === 'image/png' ? 'image/png' : 'image/jpeg',
            outputMime === 'image/png' ? undefined : JPEG_QUALITY,
        );
    });

    let finalBlob = encodedBlob && encodedBlob.size > 0 && encodedBlob.size < file.size
        ? encodedBlob
        : new Blob([file], { type: outputMime });

    if (finalBlob.size > MAX_PHOTO_BYTES && outputMime === 'image/png') {
        const jpegFallback = await new Promise((resolve) => {
            canvas.toBlob((blob) => resolve(blob), 'image/jpeg', JPEG_QUALITY);
        });
        if (jpegFallback && jpegFallback.size > 0 && jpegFallback.size <= MAX_PHOTO_BYTES) {
            finalBlob = jpegFallback;
        }
    }

    if (finalBlob.size > MAX_PHOTO_BYTES) {
        throw new Error('Ukuran berkas maksimal adalah 5 MB');
    }

    return {
        blob: finalBlob,
        mimeType: finalBlob.type || outputMime,
        fileSize: finalBlob.size,
        fileName: file.name || (finalBlob.type === 'image/png' ? 'foto-lapangan.png' : 'foto-lapangan.jpg'),
    };
}

function calculateTargetSize(width, height) {
    if (!width || !height) {
        return { width: 1, height: 1 };
    }

    const scale = Math.min(1, MAX_DIMENSION / Math.max(width, height));
    return {
        width: Math.max(1, Math.round(width * scale)),
        height: Math.max(1, Math.round(height * scale)),
    };
}

function loadImageElement(file) {
    return new Promise((resolve, reject) => {
        const objectUrl = URL.createObjectURL(file);
        const img = new Image();

        img.onload = () => {
            URL.revokeObjectURL(objectUrl);
            resolve(img);
        };

        img.onerror = () => {
            URL.revokeObjectURL(objectUrl);
            reject(new Error('Berkas gambar tidak valid atau rusak'));
        };

        img.src = objectUrl;
    });
}
