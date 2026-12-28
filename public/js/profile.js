// Schneidet das gewählte Bild quadratisch zu und verkleinert es, bevor es
// hochgeladen wird. Geprüft wird es danach trotzdem auf dem Server.
const input = document.getElementById('image');
const canvas = document.querySelector('.picture canvas');
const current = document.querySelector('.picture .avatar:not(canvas)');
const info = document.querySelector('[data-info]') ?? document.getElementById('image-info');

input.addEventListener('change', async () => {
    const [file] = input.files;
    if (!file) {
        return;
    }

    try {
        const image = await createImageBitmap(file);
        const side = Math.min(image.width, image.height);
        const context = canvas.getContext('2d');
        context.fillStyle = '#fff'; // JPEG kennt keine durchsichtigen Stellen
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.imageSmoothingQuality = 'high';
        context.drawImage(image, (image.width - side) / 2, (image.height - side) / 2, side, side, 0, 0, canvas.width, canvas.height);

        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.88));
        const files = new DataTransfer();
        files.items.add(new File([blob], 'profilbild.jpg', { type: 'image/jpeg' }));
        input.files = files.files;
        canvas.hidden = false;
        current.hidden = true;
        info.className = 'hint';
        info.textContent = 'So sieht dein Bild aus. Es gilt erst, wenn du speicherst.';
    } catch {
        input.value = '';
        canvas.hidden = true;
        current.hidden = false;
        info.className = 'error';
        info.textContent = 'Dieses Bild lässt sich nicht öffnen. Nimm bitte ein PNG oder JPEG.';
    }
});
