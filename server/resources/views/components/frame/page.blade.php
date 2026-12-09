@props(['settings', 'bodyClass' => null])
<!doctype html>
<html lang="nl" @foreach($settings->htmlAttributes() as $attribute => $value) {{ $attribute }}="{{ $value }}" @endforeach>
<head>
    <meta charset="utf-8">
    <link rel="preload" href="/fonts/Fraunces.ttf" as="font" type="font/ttf" crossorigin>
    <link rel="preload" href="/fonts/NunitoSans.ttf" as="font" type="font/ttf" crossorigin>
    <style>{!! file_get_contents(resource_path('css/frame.css')) !!}</style>
</head>
<body @class([$bodyClass])>
<x-frame.mixes />
{{ $slot }}
<script>
    (function () {
        function fit() {
            document.querySelectorAll('[data-fit]').forEach(function (element) {
                element.style.fontSize = '';
                element.classList.remove('is-cut');

                var size = parseFloat(getComputedStyle(element).fontSize);

                while (element.scrollWidth > element.clientWidth && size > 18) {
                    size -= 1;
                    element.style.fontSize = size + 'px';
                }

                if (element.scrollWidth > element.clientWidth) {
                    element.classList.add('is-cut');
                }
            });

            document.querySelectorAll('[data-fit-names]').forEach(fitNames);
        }

        /*
         * Names on lines (Boodschappen), one line each. A name that is too wide shrinks one
         * pixel at a time, down to 18 pixels like the fit rule above, and every name of the
         * widget takes the smallest size that was needed. A name too wide at 18 pixels is cut
         * by its ellipsis in frame.css.
         */
        function fitNames(element) {
            var names = Array.prototype.slice.call(element.children);
            var size = parseFloat(getComputedStyle(element).fontSize);

            names.forEach(function (name) {
                name.style.fontSize = '';
            });

            names.forEach(function (name) {
                name.style.fontSize = size + 'px';

                while (name.scrollWidth > name.clientWidth && size > 18) {
                    size -= 1;
                    name.style.fontSize = size + 'px';
                }
            });

            names.forEach(function (name) {
                name.style.fontSize = size + 'px';
            });
        }

        /*
         * A mix pattern lives in the user space of the SVG that uses it, so a scaled or shifted
         * SVG would scale or shift its tile. Each user gets its own copy of the pattern whose
         * transform undoes that, so every tile sits on whole pixels anchored to the page origin.
         */
        function anchorMixes() {
            var copies = {};

            document.querySelectorAll('svg *').forEach(function (element) {
                if (element.closest('pattern')) {
                    return;
                }

                ['fill', 'stroke'].forEach(function (property) {
                    var match = getComputedStyle(element)[property].match(/url\("?[^#"]*#(mix-[\w-]+?)(-at-\d+)?"?\)/);

                    if (! match || typeof element.getScreenCTM !== 'function') {
                        return;
                    }

                    var ctm = element.getScreenCTM();
                    var toPage = new DOMMatrix([ctm.a, ctm.b, ctm.c, ctm.d, ctm.e + window.scrollX, ctm.f + window.scrollY]).inverse();
                    var transform = 'matrix(' + [toPage.a, toPage.b, toPage.c, toPage.d, toPage.e, toPage.f].join(' ') + ')';
                    var key = match[1] + transform;

                    if (! copies[key]) {
                        var copy = document.getElementById(match[1]).cloneNode(true);

                        copy.id = match[1] + '-at-' + Object.keys(copies).length;
                        copy.setAttribute('patternTransform', transform);
                        document.getElementById(match[1]).parentNode.appendChild(copy);
                        copies[key] = copy.id;
                    }

                    element.style[property] = 'url(#' + copies[key] + ')';
                });
            });
        }

        fit();

        document.fonts.ready.then(function () {
            fit();
            anchorMixes();
            document.documentElement.dataset.ready = 'true';
        });
    })();
</script>
</body>
</html>
