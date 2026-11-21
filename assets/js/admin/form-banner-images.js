const container = document.getElementById('banner-images-container');
const addImageButton = document.getElementById('js-add-banner-image');

function initGallery() {
    if (!container || !addImageButton || !container.dataset.prototype) {
        return;
    }

    function nextIndex() {
        let max = -1;

        container.querySelectorAll('input[name], select[name]').forEach((element) => {
            const match = element.name.match(/\[images]\[(\d+)]/);
            if (match) {
                max = Math.max(max, Number(match[1]));
            }
        });

        return max + 1;
    }

    let index = nextIndex();

    function createRow(html) {
        const tbody = document.createElement('tbody');
        tbody.innerHTML = html;

        return tbody.querySelector('tr[data-image-item]');
    }

    function markForRemoval(row) {
        const checkbox = row.querySelector('input[type="checkbox"]');
        const fileInput = row.querySelector('input[type="file"]');
        const removeButton = row.querySelector('.js-image-remove');

        if (checkbox) {
            checkbox.checked = true;
        }

        if (fileInput) {
            fileInput.disabled = true;
        }

        if (removeButton) {
            removeButton.disabled = true;
            removeButton.title = 'Будет удалена после сохранения';
        }

        row.classList.add('opacity-50');
    }

    function setPreview(row, url) {
        const preview = row.querySelector('.js-image-preview');
        const placeholder = row.querySelector('.js-image-placeholder');

        if (preview) {
            if (preview.dataset.objectUrl) {
                URL.revokeObjectURL(preview.dataset.objectUrl);
            }

            preview.src = url;
            preview.dataset.objectUrl = url;

            return;
        }

        if (placeholder) {
            const img = document.createElement('img');
            img.className = 'js-image-preview rounded';
            img.src = url;
            img.alt = '';
            img.dataset.objectUrl = url;

            placeholder.replaceWith(img);
        }
    }

    function attachPreview(fileInput) {
        if (!fileInput) {
            return;
        }

        fileInput.addEventListener('change', () => {
            const row = fileInput.closest('[data-image-item]');
            const file = fileInput.files && fileInput.files[0];

            if (!row || !file) {
                return;
            }

            setPreview(row, URL.createObjectURL(file));
        });
    }

    function bindRow(row) {
        row.querySelector('.js-image-remove')?.addEventListener('click', () => markForRemoval(row));
        attachPreview(row.querySelector('input[type="file"]'));
    }

    container.querySelectorAll('tr[data-image-item]').forEach(bindRow);

    addImageButton.addEventListener('click', () => {
        const row = createRow(container.dataset.prototype.replaceAll('__name__', String(index)));

        if (!row) {
            return;
        }

        container.appendChild(row);
        index += 1;

        bindRow(row);
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initGallery);
} else {
    initGallery();
}
