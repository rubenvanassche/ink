<style>
    .real-size { display: flex; flex-wrap: wrap; gap: 8px 16px; align-items: center; margin: 0 0 18px; max-width: 1200px; }
    .real-size .modes { display: inline-flex; }
    .real-size .modes button { border: 1px solid #B5AFA3; background: #F4F2ED; cursor: pointer; font-weight: 600; }
    .real-size .modes button:first-child { border-radius: 6px 0 0 6px; }
    .real-size .modes button:last-child { border-radius: 0 6px 6px 0; border-left: none; }
    .real-size .modes button[aria-pressed="true"] { background: #1F1D1A; color: #FFFFFF; border-color: #1F1D1A; }
    .real-size .calibration-status { font-size: 13px; }
    .real-size .calibration-status.uncalibrated { color: #B42318; font-weight: 600; }
    .real-size .note { flex-basis: 100%; margin: 0; font-size: 13px; }
    .real-size details { flex-basis: 100%; }
    .real-size summary { cursor: pointer; font-size: 13px; font-weight: 600; }
    .real-size .card-controls { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin: 8px 0; }
    .real-size .card-controls input[type="range"] { width: 320px; }
    .real-size .card { background: #8A857C; border-radius: 3.7%/5.9%; display: flex; align-items: center; justify-content: center; color: #FFFFFF; font-size: 13px; }
    .viewer > label { position: sticky; top: 8px; z-index: 1; }
    .viewer .stage > canvas { position: absolute; top: 0; left: 0; display: none; }
    [data-real-size-hidden] { display: none !important; }
</style>

<div class="real-size" id="real-size">
    <span class="modes" role="group" aria-label="Picture size">
        <button type="button" data-size-mode="pixels" aria-pressed="true">1:1 pixels</button>
        <button type="button" data-size-mode="real" aria-pressed="false">Real size</button>
    </span>
    <span class="calibration-status"></span>

    <p class="note real-size-note" hidden>
        Real size shows the panel pictures at the physical size they have on the 13.3 inch panel (150.4 pixels per inch).
        The size is only right when this screen is calibrated and the browser zoom is 100 percent (Command 0).
        Panel pixels do not line up with screen pixels, so the dots look a little softer than on the panel. Colours stay an estimate.
    </p>
    <p class="note real-size-zoom-warning" style="background: #FDE2E1; border-color: #E0908C;" hidden>The browser zoom does not look like 100 percent. Set it to 100 percent (Command 0), otherwise real size is wrong.</p>

    <details>
        <summary>Calibrate with a bank card</summary>
        <p class="muted" style="font-size: 13px; margin: 6px 0;">
            Hold a bank card (85.6 mm wide) against the screen and change the grey card until it is exactly as wide.
            The value is stored in this browser for this screen size and overrides the automatic value.
        </p>
        <div class="card-controls">
            <button type="button" data-card-step="-0.5">−</button>
            <input type="range" min="200" max="800" step="0.5" aria-label="Card width in CSS pixels">
            <button type="button" data-card-step="0.5">+</button>
            <span class="card-readout muted" style="font-size: 13px;"></span>
            <button type="button" data-card-reset>Forget calibration</button>
        </div>
        <div class="card">85.6 mm</div>
    </details>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const settings = {
        panelPixelsPerInch: Math.hypot(1200, 1600) / 13.3,
        cardWidthMm: 85.6,
        cardHeightMm: 53.98,
        defaultCssPixelsPerInch: 127,
        builtInDisplay: { name: 'MacBook Pro 14 inch', widthMm: 302.4, heightMm: 196.4 },
        storageMode: 'familieframe.sizeMode',
        storageCalibration: 'familieframe.calibration',
    };

    const root = document.getElementById('real-size');
    const status = root.querySelector('.calibration-status');
    const slider = root.querySelector('input[type="range"]');
    const readout = root.querySelector('.card-readout');
    const card = root.querySelector('.card');
    const zoomWarning = root.querySelector('.real-size-zoom-warning');

    const screenKey = () => `${screen.width}x${screen.height}`;

    const storedCalibrations = () => {
        try {
            return JSON.parse(localStorage.getItem(settings.storageCalibration)) || {};
        } catch {
            return {};
        }
    };

    const isBuiltInDisplay = () => {
        const display = settings.builtInDisplay;

        return Math.abs(screen.width / screen.height - display.widthMm / display.heightMm) < 0.01;
    };

    const calibration = () => {
        const manual = storedCalibrations()[screenKey()];

        if (manual) {
            return { cssPixelsPerMm: manual, label: 'Calibrated with a bank card', calibrated: true };
        }

        if (isBuiltInDisplay()) {
            return {
                cssPixelsPerMm: screen.width / settings.builtInDisplay.widthMm,
                label: `Calibrated for ${settings.builtInDisplay.name} at ${screen.width} x ${screen.height}`,
                calibrated: true,
            };
        }

        return {
            cssPixelsPerMm: settings.defaultCssPixelsPerInch / 25.4,
            label: `Not calibrated: using ${settings.defaultCssPixelsPerInch} pixels per inch`,
            calibrated: false,
        };
    };

    const zoomLooksWrong = () => {
        if (! window.outerWidth || ! window.innerWidth) {
            return false;
        }

        return Math.abs(window.outerWidth / window.innerWidth - 1) > 0.03;
    };

    const mode = () => localStorage.getItem(settings.storageMode) === 'real' ? 'real' : 'pixels';

    const cssPixelsPerPanelPixel = () => calibration().cssPixelsPerMm * 25.4 / settings.panelPixelsPerInch;

    const toLinear = new Float32Array(256);

    for (let i = 0; i < 256; i++) {
        const c = i / 255;
        toLinear[i] = c <= 0.04045 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
    }

    const linearSteps = 16384;
    const toSrgb = new Uint8ClampedArray(linearSteps + 1);

    for (let i = 0; i <= linearSteps; i++) {
        const l = i / linearSteps;
        toSrgb[i] = Math.round(255 * (l <= 0.0031308 ? l * 12.92 : 1.055 * Math.pow(l, 1 / 2.4) - 0.055));
    }

    const axisWeights = (sourceLength, outputLength) => {
        const ratio = sourceLength / outputLength;
        const maxTaps = Math.ceil(ratio) + 1;
        const first = new Int32Array(outputLength);
        const count = new Int32Array(outputLength);
        const weights = new Float32Array(outputLength * maxTaps);

        for (let i = 0; i < outputLength; i++) {
            const start = i * ratio;
            const end = Math.min((i + 1) * ratio, sourceLength);
            const firstSource = Math.floor(start);
            let total = 0;
            let taps = 0;

            for (let s = firstSource; s < end && taps < maxTaps; s++) {
                const weight = Math.min(end, s + 1) - Math.max(start, s);

                if (weight <= 1e-7) {
                    continue;
                }

                if (taps === 0) {
                    first[i] = s;
                }

                weights[i * maxTaps + taps] = weight;
                total += weight;
                taps++;
            }

            for (let t = 0; t < taps; t++) {
                weights[i * maxTaps + t] /= total;
            }

            count[i] = taps;
        }

        return { first, count, weights, maxTaps };
    };

    const resample = async (source, crop, outputWidth, outputHeight, isStale) => {
        const [x0, y0, width, height] = crop;
        const pixels = source.data;
        const columns = axisWeights(width, outputWidth);
        const rows = axisWeights(height, outputHeight);
        const output = new ImageData(outputWidth, outputHeight);
        const out = output.data;
        const rowCache = new Map();

        const horizontalRow = (y) => {
            let row = rowCache.get(y);

            if (row) {
                return row;
            }

            row = new Float32Array(outputWidth * 3);
            const base = ((y0 + y) * source.width + x0) * 4;

            for (let i = 0; i < outputWidth; i++) {
                let r = 0, g = 0, b = 0;
                const taps = columns.count[i];
                const weightBase = i * columns.maxTaps;
                let p = base + columns.first[i] * 4;

                for (let t = 0; t < taps; t++, p += 4) {
                    const w = columns.weights[weightBase + t];
                    r += toLinear[pixels[p]] * w;
                    g += toLinear[pixels[p + 1]] * w;
                    b += toLinear[pixels[p + 2]] * w;
                }

                row[i * 3] = r;
                row[i * 3 + 1] = g;
                row[i * 3 + 2] = b;
            }

            rowCache.set(y, row);

            return row;
        };

        let computeMs = 0;

        for (let j = 0; j < outputHeight; j++) {
            const started = performance.now();
            const taps = rows.count[j];
            const firstRow = rows.first[j];

            for (const key of rowCache.keys()) {
                if (key < firstRow) {
                    rowCache.delete(key);
                }
            }

            const sources = [];

            for (let t = 0; t < taps; t++) {
                sources.push([horizontalRow(firstRow + t), rows.weights[j * rows.maxTaps + t]]);
            }

            let o = j * outputWidth * 4;

            for (let i = 0; i < outputWidth * 3; i += 3, o += 4) {
                let r = 0, g = 0, b = 0;

                for (const [row, w] of sources) {
                    r += row[i] * w;
                    g += row[i + 1] * w;
                    b += row[i + 2] * w;
                }

                out[o] = toSrgb[(r * linearSteps + 0.5) | 0];
                out[o + 1] = toSrgb[(g * linearSteps + 0.5) | 0];
                out[o + 2] = toSrgb[(b * linearSteps + 0.5) | 0];
                out[o + 3] = 255;
            }

            computeMs += performance.now() - started;

            if (j % 256 === 255) {
                await new Promise((resolve) => setTimeout(resolve));

                if (isStale()) {
                    return null;
                }
            }
        }

        return { output, computeMs };
    };

    const loadImage = (url) => new Promise((resolve, reject) => {
        const image = new Image();
        image.onload = () => resolve(image);
        image.onerror = reject;
        image.src = url;
    });

    const sourcePixels = async (element, cache) => {
        const url = element.tagName === 'IMG' ? element.currentSrc || element.src : element.dataset.panelSrc;

        if (! cache.has(url)) {
            cache.set(url, (async () => {
                const image = element.tagName === 'IMG' && element.complete && element.naturalWidth
                    ? element
                    : await loadImage(url);
                const canvas = document.createElement('canvas');
                canvas.width = image.naturalWidth;
                canvas.height = image.naturalHeight;
                const context = canvas.getContext('2d', { colorSpace: 'srgb', willReadFrequently: true });
                context.drawImage(image, 0, 0);
                const data = context.getImageData(0, 0, canvas.width, canvas.height, { colorSpace: 'srgb' });
                canvas.width = 0;
                canvas.height = 0;

                return data;
            })());
        }

        return cache.get(url);
    };

    const cropOf = (element, source) => element.dataset.panelCrop
        ? element.dataset.panelCrop.split(/[\s,]+/).map(Number)
        : [0, 0, source.width, source.height];

    const canvases = new Map();
    let generation = 0;

    window.realSizeTimings = [];

    const showPixels = () => {
        document.querySelectorAll('[data-real-size-hidden]').forEach((element) => element.removeAttribute('data-real-size-hidden'));
        canvases.forEach(({ canvas }) => canvas.remove());
        canvases.clear();

        document.querySelectorAll('[data-panel-scale]').forEach((element) => {
            const [width, height] = element.dataset.panelScale.split(/\s+/).map(Number);
            element.style.width = `${width}px`;
            element.style.height = `${height}px`;
        });
    };

    const showRealSize = async () => {
        const current = ++generation;
        const isStale = () => current !== generation;
        const scale = cssPixelsPerPanelPixel();
        const ratio = window.devicePixelRatio || 1;
        const cache = new Map();

        document.querySelectorAll('[data-panel-scale]').forEach((element) => {
            const [width, height] = element.dataset.panelScale.split(/\s+/).map(Number);
            element.style.width = `${width * scale}px`;
            element.style.height = `${height * scale}px`;
        });

        const elements = [...document.querySelectorAll('[data-panel-pixels]')]
            .sort((a, b) => (b.offsetParent !== null) - (a.offsetParent !== null));

        for (const element of elements) {
            if (isStale()) {
                return;
            }

            try {
                const source = await sourcePixels(element, cache);
                const crop = cropOf(element, source);
                const outputWidth = Math.round(crop[2] * scale * ratio);
                const outputHeight = Math.round(crop[3] * scale * ratio);
                const key = `${outputWidth}x${outputHeight}`;
                const existing = canvases.get(element);

                if (existing && existing.key === key) {
                    continue;
                }

                const started = performance.now();
                const result = await resample(source, crop, outputWidth, outputHeight, isStale);

                if (! result || isStale()) {
                    return;
                }

                const canvas = existing?.canvas ?? document.createElement('canvas');
                canvas.className = element.className;
                canvas.style.cssText = element.style.cssText;
                canvas.style.background = 'none';
                canvas.style.imageRendering = 'auto';
                canvas.style.width = `${outputWidth / ratio}px`;
                canvas.style.height = `${outputHeight / ratio}px`;
                Object.entries(element.dataset)
                    .filter(([name]) => ! name.startsWith('panel') && ! name.startsWith('realSize'))
                    .forEach(([name, value]) => { canvas.dataset[name] = value; });
                canvas.dataset.realSizeCanvas = '';
                canvas.width = outputWidth;
                canvas.height = outputHeight;
                canvas.getContext('2d', { colorSpace: 'srgb' }).putImageData(result.output, 0, 0);

                if (! existing) {
                    element.after(canvas);
                }

                element.setAttribute('data-real-size-hidden', '');
                canvases.set(element, { canvas, key });
                window.realSizeTimings.push({ size: key, computeMs: Math.round(result.computeMs), totalMs: Math.round(performance.now() - started) });
            } catch (error) {
                console.warn('Real size: could not resample', element, error);
            }
        }
    };

    const render = () => {
        const real = mode() === 'real';
        const current = calibration();

        root.querySelectorAll('[data-size-mode]').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.sizeMode === mode())));
        root.querySelector('.real-size-note').hidden = ! real;
        zoomWarning.hidden = ! (real && zoomLooksWrong());
        status.textContent = `${current.label} (${(current.cssPixelsPerMm * 25.4).toFixed(1)} CSS pixels per inch).`;
        status.classList.toggle('uncalibrated', ! current.calibrated);
        status.hidden = ! real;
        slider.value = current.cssPixelsPerMm * settings.cardWidthMm;
        card.style.width = `${current.cssPixelsPerMm * settings.cardWidthMm}px`;
        card.style.height = `${current.cssPixelsPerMm * settings.cardHeightMm}px`;
        readout.textContent = `${(current.cssPixelsPerMm * settings.cardWidthMm).toFixed(1)} CSS pixels wide`;
        document.documentElement.dataset.sizeMode = mode();

        if (! real) {
            generation++;
            showPixels();

            return;
        }

        showRealSize();
    };

    const storeCardWidth = (width) => {
        const calibrations = storedCalibrations();
        calibrations[screenKey()] = width / settings.cardWidthMm;
        localStorage.setItem(settings.storageCalibration, JSON.stringify(calibrations));
    };

    let renderTimer;
    const renderSoon = () => {
        clearTimeout(renderTimer);
        renderTimer = setTimeout(render, 250);
    };

    root.querySelectorAll('[data-size-mode]').forEach((button) => button.addEventListener('click', () => {
        localStorage.setItem(settings.storageMode, button.dataset.sizeMode);
        render();
    }));

    slider.addEventListener('input', () => {
        storeCardWidth(Number(slider.value));
        card.style.width = `${slider.value}px`;
        renderSoon();
    });

    root.querySelectorAll('[data-card-step]').forEach((button) => button.addEventListener('click', () => {
        storeCardWidth(calibration().cssPixelsPerMm * settings.cardWidthMm + Number(button.dataset.cardStep));
        render();
    }));

    root.querySelector('[data-card-reset]').addEventListener('click', () => {
        const calibrations = storedCalibrations();
        delete calibrations[screenKey()];
        localStorage.setItem(settings.storageCalibration, JSON.stringify(calibrations));
        render();
    });

    window.addEventListener('resize', renderSoon);
    window.addEventListener('storage', render);

    const watchPixelRatio = () => {
        matchMedia(`(resolution: ${window.devicePixelRatio}dppx)`).addEventListener('change', () => {
            render();
            watchPixelRatio();
        }, { once: true });
    };

    watchPixelRatio();
    render();
});
</script>
