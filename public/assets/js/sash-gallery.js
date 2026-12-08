document.querySelectorAll('[data-product-gallery]').forEach(viewer => {
    const container = viewer.querySelector('.media-slides');
    let current = 0;

    function show(index) {
        const slides = Array.from(container.children);
        current = slides.length ? (index + slides.length) % slides.length : 0;
        slides.forEach((slide, i) => {
            slide.hidden = i !== current;
            if (slide.hidden) slide.querySelector('video')?.pause();
        });
        viewer.querySelector('.media-controls').hidden = slides.length < 2;
        viewer.querySelector('.media-empty').hidden = slides.length > 0;
        viewer.querySelector('output').textContent = (current + 1) + ' / ' + slides.length;
    }

    viewer.querySelector('[data-prev]').onclick = () => show(current - 1);
    viewer.querySelector('[data-next]').onclick = () => show(current + 1);
    let touchStart;
    container.addEventListener('touchstart', event => {
        touchStart = event.touches.length === 1 && event.target.tagName === 'IMG' ? event.touches[0] : null;
    }, { passive: true });
    container.addEventListener('touchend', event => {
        if (!touchStart) return;
        const dx = event.changedTouches[0].clientX - touchStart.clientX;
        const dy = event.changedTouches[0].clientY - touchStart.clientY;
        touchStart = null;
        if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy)) show(current + (dx > 0 ? 1 : -1));
    }, { passive: true });
    viewer.closest('.modal')?.addEventListener('hide.bs.modal', () => {
        viewer.querySelectorAll('video').forEach(video => video.pause());
    });
    const input = document.getElementById(viewer.dataset.previewInput);
    input?.addEventListener('change', () => {
        container.querySelectorAll('[data-preview]').forEach(slide => {
            slide.querySelector('video')?.pause();
            URL.revokeObjectURL(slide.dataset.preview);
            slide.remove();
        });
        const firstNew = container.children.length;
        for (const file of input.files) {
            const slide = document.createElement('div');
            slide.className = 'media-frame';
            slide.dataset.preview = URL.createObjectURL(file);
            const isVideo = file.type.startsWith('video/');
            const media = document.createElement(isVideo ? 'video' : 'img');
            if (isVideo) {
                media.controls = true;
                media.playsInline = true;
                media.preload = 'metadata';
            } else {
                media.alt = file.name;
            }
            media.src = slide.dataset.preview;
            slide.append(media);
            container.append(slide);
        }
        show(input.files.length ? firstNew : 0);
    });
    show(0);
});
