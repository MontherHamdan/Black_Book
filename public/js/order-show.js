/**
 * order-show.js
 * ─────────────
 * Handles interactive elements on the order show page:
 *  1. Status dropdown → AJAX update + badge refresh
 *  2. Designer dropdown / assign-me button → AJAX update
 *  3. Dynamic major dropdowns in graduate info modal
 */
document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    var cfg = window.orderShowConfig || {};
    var csrfToken = cfg.csrfToken;

    // Send one selection in order, splitting only when it exceeds the PHP upload limits.
    const internalForm = document.getElementById('directUploadForm_internal');
    let uploadingInternal = false;
    internalForm?.addEventListener('change', async function (event) {
        const input = event.target;
        const files = Array.from(input.files || []);
        if (!files.length || uploadingInternal) return;

        const maxFiles = Math.max(1, Number(internalForm.dataset.maxFiles) || 20);
        const maxBytes = Number(internalForm.dataset.maxBytes);
        const fileLimit = Math.min(maxBytes, 100 * 1024 * 1024);
        const oversized = files.find(file => file.size > fileLimit);
        internalForm.reset();
        if (oversized) {
            Swal.fire({
                icon: 'error', title: 'الملف أكبر من الحد المسموح',
                text: `${oversized.name} — الحد الأقصى للملف ${fileLimit / 1024 / 1024} ميغابايت`,
                confirmButtonText: 'حسنًا',
            });
            return;
        }

        uploadingInternal = true;
        let saved = 0;
        Swal.fire({
            title: 'جارٍ رفع الصور الداخلية',
            text: `تم حفظ ${saved} من ${files.length}`,
            allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false,
            heightAuto: false, didOpen: () => Swal.showLoading(),
        });
        try {
            while (saved < files.length) {
                const body = new FormData(internalForm);
                body.delete(input.name);
                let bytes = 4096; // Leave room for the form fields and multipart boundaries.
                let count = 0;
                for (const file of files.slice(saved, saved + maxFiles)) {
                    if (count && bytes + file.size + 1024 > maxBytes) break;
                    body.append(input.name, file);
                    bytes += file.size + 1024;
                    count++;
                }
                body.set('internal_file_count', String(count));
                const response = await fetch(internalForm.action, {
                    method: 'POST', headers: { Accept: 'application/json' }, body,
                });
                const result = await response.json().catch(() => ({}));
                if (!response.ok || result.uploaded !== count) {
                    const message = response.status === 413 ? 'حجم الرفع أكبر من الحد المسموح.'
                        : result.errors?.designer_internal_files?.[0] || 'تعذّر حفظ الملفات. حاول مرة أخرى.';
                    throw new Error(message);
                }
                saved += count;
                Swal.update({ text: `تم حفظ ${saved} من ${files.length}` });
            }
            await Swal.fire({
                icon: 'success', title: 'تمت إضافة الملفات', text: `تم حفظ ${saved} من ${files.length}`,
                timer: 1100, showConfirmButton: false, heightAuto: false,
            });
        } catch (error) {
            await Swal.fire({
                icon: 'error', title: `تم حفظ ${saved} من ${files.length}`,
                text: error instanceof TypeError ? 'تعذّر الاتصال بالخادم. راجع الملفات المرفوعة قبل إعادة المحاولة.' : error.message,
                confirmButtonText: 'حسنًا', heightAuto: false,
            });
        } finally {
            uploadingInternal = false;
            if (saved) {
                window.saveOrderViewState?.();
                window.location.reload();
            }
        }
    });

    /* ──────────────────────────────────────────────
        1. STATUS CHANGE  →  Badge update
     ────────────────────────────────────────────── */
    var statusSelect = document.querySelector('.js-order-status-select');
    if (statusSelect) {

        // حفظ الحالة الأولية حتى نتمكن من العودة إليها عند حدوث خطأ
        statusSelect.dataset.currentStatus = statusSelect.value;

        statusSelect.addEventListener('change', function () {
            var selectElement = this;
            var orderId = selectElement.dataset.orderId;
            var newStatus = selectElement.value;

            fetch(cfg.updateStatusUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ id: orderId, status: newStatus }),
            })
                .then(function (res) {
                    // التقاط حالة 422 قبل عمل JSON parse لتجنب مشاكل الـ Promise
                    if (res.status === 422) {
                        return res.json().then(function (errData) {
                            throw { status: 422, data: errData };
                        });
                    }
                    if (!res.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return res.json();
                })
                .then(function (data) {
                    if (data.success) {
                        if (data.status === 'Completed') {
                            if (typeof window.saveOrderViewState === 'function') {
                                window.saveOrderViewState();
                            }
                            window.location.reload();
                            return;
                        }

                        // تحديث الحالة الحالية المحفوظة
                        selectElement.dataset.currentStatus = newStatus;

                        // Update badge
                        var badge = document.querySelector('.js-order-status-badge-header');
                        if (badge) {
                            var classesToRemove = [];
                            badge.classList.forEach(function (c) {
                                if (c.startsWith('status-') || c.startsWith('bg-')) {
                                    classesToRemove.push(c);
                                }
                            });
                            classesToRemove.forEach(function (c) { badge.classList.remove(c); });

                            var newClasses = data.class.split(' ');
                            newClasses.forEach(function (c) {
                                if (c.trim()) badge.classList.add(c.trim());
                            });

                            var textEl = badge.querySelector('.badge-status-text');
                            if (textEl) {
                                textEl.textContent = data.label;
                            }
                        }
                    } else {
                        // فشل من نوع آخر
                        selectElement.value = selectElement.dataset.currentStatus;
                        alert(data.message || 'حدث خطأ أثناء تحديث الحالة.');
                    }
                })
                .catch(function (error) {
                    // إرجاع القائمة المنسدلة للحالة السابقة
                    selectElement.value = selectElement.dataset.currentStatus;

                    // إذا كان الخطأ هو 422 (نواقص التجليد)
                    if (error.status === 422 && typeof Swal !== 'undefined') {
                        let msg = error.data.message || "توجد ملفات ناقصة في الطلب.";

                        // تحويل علامة (-) إلى نقطة (•) مع إضافة مسافات سطرية
                        let formattedMessage = msg.replace(/-/g, '•').replace(/\n/g, '<br>');

                        Swal.fire({
                            title: '<span style="color: #e74a3b; font-family: Cairo; font-weight: bold;">تنبيه: ملفات غير مكتملة</span>',
                            html: `
                            <div style="text-align: right; direction: rtl; font-family: 'Cairo', sans-serif; line-height: 1.7;">
                                <div style="background: #fff5f5; border-right: 5px solid #e74a3b; padding: 15px; border-radius: 10px; color: #be2617; text-align: right; font-size: 0.95rem; font-weight: 500;">
                                    ${formattedMessage}
                                </div>
                                <p style="margin-top: 15px; font-size: 0.95rem; color: #6c757d;">
                                    يرجى التوجه إلى تبويب <b>"تجليد الدفتر"</b> والنقر على خيار التعديل لرفع الملفات المطلوبة، ثم المحاولة مرة أخرى.
                                </p>
                            </div>
                            `,
                            icon: 'warning',
                            confirmButtonText: 'حسناً',
                            confirmButtonColor: '#4e73df',
                        });
                    } else {
                        // إظهار رسالة خطأ احترافية بدلاً من alert العادي
                        Swal.fire({
                            title: '<span style="font-family: Cairo;">خطأ في الاتصال</span>',
                            text: 'حدث خطأ أثناء التواصل مع الخادم. يرجى المحاولة مرة أخرى.',
                            icon: 'error',
                            confirmButtonText: 'موافق',
                            confirmButtonColor: '#e74a3b'
                        });
                    }
                });
        });
    }

    /* ──────────────────────────────────────────────
       2. DESIGNER CHANGE (Admin dropdown)
    ────────────────────────────────────────────── */
    var designerSelect = document.querySelector('.js-designer-select');
    if (designerSelect) {
        designerSelect.addEventListener('change', function () {
            var orderId = this.dataset.orderId;
            var designerId = this.value;

            fetch(cfg.updateDesignerUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ order_id: orderId, designer_id: designerId || null }),
            })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    if (data.success) {
                        // Update designer name in pill
                        var nameEl = document.querySelector('.js-designer-name');
                        if (nameEl) {
                            var selectedOption = designerSelect.options[designerSelect.selectedIndex];
                            nameEl.textContent = designerId ? selectedOption.text : 'غير معيّن';
                        }
                    } else {
                        alert(data.message || 'حدث خطأ أثناء تحديث المصمم.');
                    }
                })
                .catch(function () {
                    alert('حدث خطأ في الاتصال.');
                });
        });
    }

    /* ──────────────────────────────────────────────
       3. ASSIGN ME BUTTON (Designer self-assign)
    ────────────────────────────────────────────── */
    var assignBtn = document.querySelector('.js-assign-me-btn');
    if (assignBtn) {
        assignBtn.addEventListener('click', function () {
            var orderId = this.dataset.orderId;
            var designerId = this.dataset.designerId;

            fetch(cfg.updateDesignerUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ order_id: orderId, designer_id: designerId }),
            })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    if (data.success) {
                        if (typeof window.saveOrderViewState === 'function') {
                            window.saveOrderViewState();
                        }
                        location.reload();
                    } else {
                        alert(data.message || 'حدث خطأ أثناء تعيين المصمم.');
                    }
                })
                .catch(function () {
                    alert('حدث خطأ في الاتصال.');
                });
        });
    }

    /* ──────────────────────────────────────────────
       4. DYNAMIC MAJOR DROPDOWNS in Graduate Modal
    ────────────────────────────────────────────── */
    function populateMajors(parentSelect, majorSelect, currentMajorId) {
        majorSelect.innerHTML = '<option value="">اختر التخصص</option>';
        var selected = parentSelect.options[parentSelect.selectedIndex];
        if (!selected || !selected.value) return;

        try {
            var majors = JSON.parse(selected.getAttribute('data-majors') || '[]');
            majors.forEach(function (m) {
                var opt = document.createElement('option');
                opt.value = m.id;
                opt.textContent = m.name;
                if (currentMajorId && parseInt(m.id) === parseInt(currentMajorId)) {
                    opt.selected = true;
                }
                majorSelect.appendChild(opt);
            });
        } catch (e) {
            // ignore JSON parse errors
        }
    }

    var uniSelect = document.getElementById('modalUniversitySelect');
    var uniMajorSelect = document.getElementById('modalUniversityMajorSelect');
    var dipSelect = document.getElementById('modalDiplomaSelect');
    var dipMajorSelect = document.getElementById('modalDiplomaMajorSelect');

    if (uniSelect && uniMajorSelect) {
        // Populate on load if university is already selected
        populateMajors(uniSelect, uniMajorSelect, cfg.currentUniversityMajorId);

        uniSelect.addEventListener('change', function () {
            populateMajors(uniSelect, uniMajorSelect, null);
            // Clear diploma if university is selected
            if (this.value && dipSelect) {
                dipSelect.value = '';
                if (dipMajorSelect) dipMajorSelect.innerHTML = '<option value="">اختر التخصص</option>';
            }
        });
    }

    if (dipSelect && dipMajorSelect) {
        // Populate on load if diploma is already selected
        populateMajors(dipSelect, dipMajorSelect, cfg.currentDiplomaMajorId);

        dipSelect.addEventListener('change', function () {
            populateMajors(dipSelect, dipMajorSelect, null);
            // Clear university if diploma is selected
            if (this.value && uniSelect) {
                uniSelect.value = '';
                if (uniMajorSelect) uniMajorSelect.innerHTML = '<option value="">اختر التخصص</option>';
            }
        });
    }

    /* ──────────────────────────────────────────────
       5. IMAGE DOWNLOAD HANDLING
    ────────────────────────────────────────────── */

    /**
     * Helper to download an image from a URL programmatically.
     * Downloads the ORIGINAL stored bytes as-is (no canvas / no re-encoding / no resizing),
     * so the file keeps its full resolution, quality, DPI and size.
     */
    const MIME_EXTENSIONS = {
        'image/jpeg': 'jpg',
        'image/png': 'png',
        'image/webp': 'webp',
        'image/gif': 'gif',
        'image/svg+xml': 'svg',
        'image/bmp': 'bmp',
        'image/tiff': 'tif',
        'image/heic': 'heic',
        'application/pdf': 'pdf',
    };

    function triggerDirectDownload(url, filename) {
        const a = document.createElement('a');
        a.href = url;
        if (filename) a.download = filename;
        a.target = '_blank';
        a.rel = 'noopener';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
    }

    async function downloadImageURL(url, defaultFilename) {
        if (!url) return;

        // Prefer the real filename from the URL (keeps the original extension)
        let filename = null;
        try {
            const lastPart = decodeURIComponent(new URL(url, window.location.href).pathname.split('/').pop() || '');
            if (lastPart && lastPart.indexOf('.') !== -1) filename = lastPart;
        } catch (e) { /* ignore */ }

        try {
            // cache: 'no-store' guarantees we get the original file from the server, not a cached/altered copy
            const response = await fetch(url, { cache: 'no-store', credentials: 'same-origin' });
            if (!response.ok) throw new Error('HTTP ' + response.status);

            const blob = await response.blob();
            const mime = (blob.type || '').split(';')[0].trim().toLowerCase();

            // Never save an HTML/JSON error page as an "image"
            if (mime && !mime.startsWith('image/') && mime !== 'application/pdf' && mime !== 'application/octet-stream') {
                throw new Error('Unexpected content type: ' + mime);
            }

            if (!filename) {
                const base = (defaultFilename || 'image').replace(/\.[a-z0-9]+$/i, '');
                filename = base + '.' + (MIME_EXTENSIONS[mime] || 'jpg');
            }

            const blobUrl = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = blobUrl;
            a.download = filename;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            setTimeout(() => window.URL.revokeObjectURL(blobUrl), 1500);
        } catch (err) {
            console.error('Error downloading image, falling back to direct original link', err);
            // Fallback: open the original file URL directly (still the untouched original)
            triggerDirectDownload(url, filename || defaultFilename);
        }
    }

    async function downloadMultipleImages(urls, prefix) {
        if (!urls || urls.length === 0) return;
        for (let i = 0; i < urls.length; i++) {
            await downloadImageURL(urls[i], prefix + '_' + (i + 1));
            // Small delay to prevent browser blocking all of them at once
            await new Promise(r => setTimeout(r, 300));
        }
    }

    // Helper to get active carousel image
    function getActiveCarouselImageUrl(carouselId) {
        const carousel = document.getElementById(carouselId);
        if (!carousel) return null;
        const activeItem = carousel.querySelector('.carousel-item.active img');
        return activeItem ? activeItem.src : null;
    }

    // Helper to get all carousel images
    function getAllCarouselImageUrls(carouselId) {
        const carousel = document.getElementById(carouselId);
        if (!carousel) return [];
        const imgs = carousel.querySelectorAll('.carousel-item img');
        return Array.from(imgs).map(img => img.src);
    }

    // Helper to get single static image from a block
    function getStaticImageUrl(blockId) {
        const block = document.getElementById(blockId);
        if (!block) return null;
        const img = block.querySelector('img');
        return img ? img.src : null;
    }

    // 1. Internal Images
    const btnDownCurrInternal = document.getElementById('downloadCurrentInternalImage');
    const btnDownAllInternal = document.getElementById('downloadAllInternalImages');
    if (btnDownCurrInternal) {
        btnDownCurrInternal.addEventListener('click', function (e) {
            e.preventDefault();
            const url = getActiveCarouselImageUrl('internalImagesCarousel');
            if (url) downloadImageURL(url, 'internal_image.jpg');
        });
    }
    if (btnDownAllInternal) {
        btnDownAllInternal.addEventListener('click', function (e) {
            e.preventDefault();
            const urls = getAllCarouselImageUrls('internalImagesCarousel');
            downloadMultipleImages(urls, 'internal_image');
        });
    }

    // 2. Transparent Image
    const btnDownCurrTransparent = document.getElementById('downloadCurrentTransparentImage');
    if (btnDownCurrTransparent) {
        btnDownCurrTransparent.addEventListener('click', function (e) {
            e.preventDefault();
            const url = getStaticImageUrl('transparentImageBlock');
            if (url) downloadImageURL(url, 'transparent_image.jpg');
        });
    }

    // 3. Decoration Image
    const btnDownCurrDecoration = document.getElementById('downloadCurrentDecorationImage');
    if (btnDownCurrDecoration) {
        btnDownCurrDecoration.addEventListener('click', function (e) {
            e.preventDefault();
            const url = getStaticImageUrl('decorationImageBlock');
            if (url) downloadImageURL(url, 'decoration_image.jpg');
        });
    }

    // 4. Another Design Images
    const btnDownCurrAnother = document.getElementById('downloadCurrentAnotherImage');
    const btnDownAllAnother = document.getElementById('downloadAllAnotherImages');
    if (btnDownCurrAnother) {
        btnDownCurrAnother.addEventListener('click', function (e) {
            e.preventDefault();
            const url = getActiveCarouselImageUrl('anotherDesignCarousel');
            if (url) downloadImageURL(url, 'another_design.jpg');
        });
    }
    if (btnDownAllAnother) {
        btnDownAllAnother.addEventListener('click', function (e) {
            e.preventDefault();
            const urls = getAllCarouselImageUrls('anotherDesignCarousel');
            downloadMultipleImages(urls, 'another_design');
        });
    }

    // 5. Front Image
    const btnDownCurrFront = document.getElementById('downloadCurrentFrontImage');
    if (btnDownCurrFront) {
        btnDownCurrFront.addEventListener('click', function (e) {
            e.preventDefault();
            const url = getStaticImageUrl('frontImageBlock');
            if (url) downloadImageURL(url, 'front_image.jpg');
        });
    }

    // 6. Final Back Images
    const btnDownCurrBack = document.getElementById('downloadCurrentFinalBackImage');
    const btnDownAllBack = document.getElementById('downloadAllFinalBackImages');
    if (btnDownCurrBack) {
        btnDownCurrBack.addEventListener('click', function (e) {
            e.preventDefault();
            const url = getActiveCarouselImageUrl('finalBackImagesCarousel');
            if (url) downloadImageURL(url, 'back_image.jpg');
        });
    }
    if (btnDownAllBack) {
        btnDownAllBack.addEventListener('click', function (e) {
            e.preventDefault();
            const urls = getAllCarouselImageUrls('finalBackImagesCarousel');
            downloadMultipleImages(urls, 'back_image');
        });
    }

});
