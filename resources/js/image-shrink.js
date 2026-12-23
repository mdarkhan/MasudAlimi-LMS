// Cover pictures are made small in the browser before they are uploaded (owner 2026-12-23): the live server's PHP
// may have no GD, so CoverImage cannot be relied on there. Works on every <input type="file" data-shrink>.
// Whatever goes wrong, the picture the person chose is uploaded as it is.

export const MAX_WIDTH = 1600;   // the same limits as App\Services\Media\CoverImage
const QUALITY = 0.82;
const SMALL_ENOUGH = 150 * 1024;

/** The size to draw at: never wider than MAX_WIDTH, never enlarged. */
export function targetSize(width, height, max = MAX_WIDTH) {
    const scale = Math.min(1, max / width);

    return { width: Math.max(1, Math.round(width * scale)), height: Math.max(1, Math.round(height * scale)) };
}

/** An animated WebP (ANIM chunk) or PNG (acTL chunk) would lose its movement, so it is left alone. */
export function isAnimated(bytes) {
    const head = String.fromCharCode(...bytes.slice(0, 4096));

    return (head.startsWith('RIFF') && head.includes('ANIM')) || (head.startsWith('\x89PNG') && head.includes('acTL'));
}

/** picture.png → picture.webp */
export function renamed(name, type) {
    return name.replace(/\.[^.]*$/, '') + (type === 'image/webp' ? '.webp' : '.jpg');
}

const encode = (canvas, type) => new Promise((done) => canvas.toBlob(done, type, QUALITY));

async function shrink(file) {
    if (file.size <= SMALL_ENOUGH || ! /^image\/(png|jpeg|webp)$/.test(file.type)) return file;
    if (isAnimated(new Uint8Array(await file.slice(0, 4096).arrayBuffer()))) return file;

    const picture = await createImageBitmap(file, { imageOrientation: 'from-image' });
    const { width, height } = targetSize(picture.width, picture.height);
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const pen = canvas.getContext('2d');
    pen.imageSmoothingQuality = 'high';
    pen.drawImage(picture, 0, 0, width, height);
    picture.close();

    let blob = await encode(canvas, 'image/webp');
    // A browser that cannot write WebP (older Safari) returns a PNG: use JPEG for a photo, which has no transparency.
    if (blob && blob.type !== 'image/webp') blob = file.type === 'image/jpeg' ? await encode(canvas, 'image/jpeg') : null;

    return blob && blob.size < file.size ? new File([blob], renamed(file.name, blob.type), { type: blob.type }) : file;
}

if (typeof document !== 'undefined') {
    const working = new Map();   // input → the running job

    document.addEventListener('change', (event) => {
        const input = event.target;
        if (! input.matches?.('input[type=file][data-shrink]')) return;
        const file = input.files[0];
        if (! file) {
            working.delete(input);

            return;
        }
        const job = shrink(file).then((small) => {
            // Another picture may have been chosen meanwhile.
            if (small === file || input.files[0] !== file) return;
            const list = new DataTransfer();
            list.items.add(small);
            input.files = list.files;
        }).catch(() => {}).finally(() => {
            if (working.get(input) === job) working.delete(input);
        });
        working.set(input, job);
    });

    // Saved before the picture is ready: wait for it, then send the form with the same button.
    document.addEventListener('submit', (event) => {
        const form = event.target;
        const jobs = [...working].filter(([input]) => input.form === form).map(([, job]) => job);
        if (! jobs.length || event.defaultPrevented) return;
        event.preventDefault();
        const button = event.submitter;
        Promise.all(jobs).then(() => form.requestSubmit(button?.form === form ? button : undefined));
    });
}
