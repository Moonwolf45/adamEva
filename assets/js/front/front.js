import jQuery from "jquery";

const $ = jQuery;

function initFront() {
    $(document).ready(function() {
        $(".l_k").click(function() {
            $("#column-left").slideToggle(700);
        });

        $('#vk_groups').get(0).style.width = $('.my_vkontakte').get(0).style.width;

        VK.Widgets.Group("vk_groups", {mode: 3, width: '200'}, 133970690);

        $('.arrow-up').click(function() {
            $('html, body').animate({ scrollTop: 0 },1000);
            return false;
        })

        window.onscroll = function() {
            if($(window).scrollTop()>250){
                $('.arrow-up').fadeIn('slow');
            } else{
                $('.arrow-up').fadeOut('slow');
            }
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initFront);
} else {
    initFront();
}
