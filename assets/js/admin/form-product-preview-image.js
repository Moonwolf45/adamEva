import jQuery from "jquery";

// Создаем локальный синоним $ из документации
const $ = jQuery;

function initPreviewImage() {
    $(document).ready(function() {
        const input = document.getElementById('product_main_image');
        const img = document.getElementById('product_preview_main_image');

        if (!input || !img) {
            return;
        }

        input.addEventListener('change', (evt) => {
            let f = evt.target.files && evt.target.files[0];
            if (!f) {
                img.src = img.dataset.previewCurrent;

                return;
            }

            if (!f.type.match('image.*')) {
                alert("Данный файл не изображение!!!");

                return;
            }

            const reader = new FileReader();
            reader.onload = (e) => {
                img.src = e.target.result;
            };
            reader.readAsDataURL(f);
        })
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initPreviewImage);
} else {
    initPreviewImage();
}
