import jQuery from "jquery";
import select2 from "select2";

// Создаем локальный синоним $ из документации
const $ = jQuery;

// Принудительно передаем jQuery в Select2
select2($);

function initSelect2() {
    $(document).ready(function() {
        $('.select2-testimonial-customer-filter').select2({
            theme: "bootstrap-5",
            placeholder: 'Выберите покупателя...',
            allowClear: true
        });
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initSelect2);
} else {
    initSelect2();
}
