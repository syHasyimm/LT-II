/** Sisi terpanjang pas foto setelah diperkecil (px); jauh di atas kebutuhan cetak ID Card. */
const MAX_SIDE = 1600;
const QUALITY = 0.85;

function loadImage(file: File): Promise<HTMLImageElement> {
    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const image = new Image();

        image.onload = () => {
            URL.revokeObjectURL(url);
            resolve(image);
        };
        image.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error('Gambar tidak bisa dibaca.'));
        };
        image.src = url;
    });
}

function toBlob(canvas: HTMLCanvasElement): Promise<Blob | null> {
    return new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', QUALITY));
}

/**
 * Foto dari galeri HP sering lebih besar dari batas unggah atau berformat
 * lain (HEIC/WebP). Perkecil dan ubah ke JPEG di browser sebelum dikirim.
 * Bila gagal (browser tidak bisa membaca formatnya), file asli dikembalikan
 * dan validasi server yang memberi pesan.
 */
export async function compressPhoto(file: File): Promise<File> {
    try {
        const image = await loadImage(file);
        const scale = Math.min(1, MAX_SIDE / Math.max(image.naturalWidth, image.naturalHeight));

        // Sudah JPEG/PNG dan kecil: kirim apa adanya.
        if (scale === 1 && ['image/jpeg', 'image/png'].includes(file.type) && file.size <= 1024 * 1024) {
            return file;
        }

        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
        canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));

        const context = canvas.getContext('2d');

        if (!context) {
            return file;
        }

        // Latar putih untuk PNG transparan, karena JPEG tidak punya transparansi.
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(image, 0, 0, canvas.width, canvas.height);

        const blob = await toBlob(canvas);

        if (!blob) {
            return file;
        }

        const name = (file.name.replace(/\.[^.]+$/, '') || 'pas-foto') + '.jpg';

        return new File([blob], name, { type: 'image/jpeg', lastModified: Date.now() });
    } catch {
        return file;
    }
}

/** Ganti isi <input type="file"> agar <Form> mengirim file hasil kompresi. */
export function replaceInputFile(input: HTMLInputElement, file: File): boolean {
    try {
        const transfer = new DataTransfer();
        transfer.items.add(file);
        input.files = transfer.files;

        return true;
    } catch {
        return false;
    }
}
