import jQuery from "jquery";
import * as Popper from '@popperjs/core';
import * as Bootstrap from 'bootstrap';

const $ = jQuery;

function initFront() {
    $(document).ready(function() {
        $(".l_k").click(function() {
            $("#column-left").slideToggle(700);
        });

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
