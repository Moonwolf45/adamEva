import jQuery from "jquery";

// Создаем локальный синоним $ из документации
const $ = jQuery;

function yandexGoogleJivoSite() {
    $(document).ready(function() {
        <!-- BEGIN JIVOSITE CODE {literal} -->
        (function(){
            const widget_id = 'WGNMXxNyHS';
            const d = document;
            const w = window;

            function l(){
                const s = document.createElement('script');
                s.type = 'text/javascript';
                s.async = true;
                s.src = '//code.jivosite.com/script/widget/' + widget_id;
                const ss = document.getElementsByTagName('script')[0];
                ss.parentNode.insertBefore(s, ss);
            }
            if (d.readyState === 'complete'){
                l();
            } else {
                if (w.attachEvent) {
                    w.attachEvent('onload', l);
                } else {
                    w.addEventListener('load', l, false);
                }
            }
        })();
        <!-- {/literal} END JIVOSITE CODE -->

        <!-- Yandex.Metrika counter -->
        (function (d, w, c) {
            (w[c] = w[c] || []).push(function() {
                try {
                    w.yaCounter43404094 = new Ya.Metrika({
                        id:43404094,
                        clickmap:true,
                        trackLinks:true,
                        accurateTrackBounce:true,
                        webvisor:true
                    });
                } catch(e) { }
            });

            const n = d.getElementsByTagName("script")[0],
                s = d.createElement("script"),
                f = function () {
                    n.parentNode.insertBefore(s, n);
                };
            s.type = "text/javascript";
            s.async = true;
            s.src = "https://mc.yandex.ru/metrika/watch.js";

            if (w.opera === "[object Opera]") {
                d.addEventListener("DOMContentLoaded", f, false);
            } else {
                f();
            }
        })(document, window, "yandex_metrika_callbacks");
        <!-- /Yandex.Metrika counter -->

        <!-- Google Analytics -->

        (function(i,s,o,g,r,a,m){
            i['GoogleAnalyticsObject']=r;i[r]=i[r] || function(){
                (i[r].q=i[r].q||[]).push(arguments)
            }
            i[r].l = 1 * new Date();
            a = s.createElement(o)
            m = s.getElementsByTagName(o)[0];
            a.async = 1;
            a.src = g;
            m.parentNode.insertBefore(a, m)
        })(window, document, 'script', 'https://www.google-analytics.com/analytics.js', 'ga');

        ga('create', 'UA-100610922-1', 'auto');
        ga('send', 'pageview');
        <!-- /Google Analytics -->
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', yandexGoogleJivoSite);
} else {
    yandexGoogleJivoSite();
}
