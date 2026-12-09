<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Face detection</title>
</head>
<body>
{{--
    The page Chrome opens to find faces (App\Photos\Faces\ChromeFaceDetector). Everything it
    loads comes from this app: the MediaPipe script and runtime from the npm package, the model
    from resources/face-detection. The photos only travel from this app to the Chrome container.

    The full range BlazeFace model sees a face of about 4% of the photo at best. It runs on the
    whole photo and on overlapping square tiles of 60% and 35% of the short side, so the faces
    of people further away are found too. The hits of all runs are joined: boxes that overlap
    are one face, with the mean box weighted by score and the best score.
--}}
<script type="module">
    import { FaceDetector, FilesetResolver } from '{{ route('faceDetectionFiles.show', ['file' => 'vision_bundle.mjs'], false) }}';

    const files = '{{ rtrim(route('faceDetectionFiles.show', ['file' => '-'], false), '-') }}';

    const detector = await FaceDetector.createFromOptions(await FilesetResolver.forVisionTasks(`${files}wasm`), {
        baseOptions: {
            modelAssetPath: `${files}blaze_face_full_range.tflite`,
            delegate: 'CPU',
        },
        runningMode: 'IMAGE',
        minDetectionConfidence: 0.3,
        minSuppressionThreshold: 0.3,
    });

    const draw = (source, x, y, width, height, toWidth, toHeight) => {
        const canvas = document.createElement('canvas');

        canvas.width = toWidth;
        canvas.height = toHeight;
        canvas.getContext('2d').drawImage(source, x, y, width, height, 0, 0, toWidth, toHeight);

        return canvas;
    };

    const find = (canvas, left, top, width, height) => detector.detect(canvas).detections.map((detection) => ({
        x: (left + detection.boundingBox.originX) / width,
        y: (top + detection.boundingBox.originY) / height,
        width: detection.boundingBox.width / width,
        height: detection.boundingBox.height / height,
        score: detection.categories[0]?.score ?? 0,
    }));

    const starts = (length, side) => {
        const list = [];

        for (let at = 0; at + side < length; at += Math.round(side / 2)) {
            list.push(at);
        }

        list.push(Math.max(0, length - side));

        return [...new Set(list)];
    };

    const overlap = (a, b) => {
        const width = Math.min(a.x + a.width, b.x + b.width) - Math.max(a.x, b.x);
        const height = Math.min(a.y + a.height, b.y + b.height) - Math.max(a.y, b.y);

        if (width <= 0 || height <= 0) {
            return 0;
        }

        const shared = width * height;
        const union = a.width * a.height + b.width * b.height - shared;

        return Math.max(shared / union, shared / Math.min(a.width * a.height, b.width * b.height) - 0.3);
    };

    const join = (hits) => {
        const clusters = [];

        for (const hit of [...hits].sort((a, b) => b.score - a.score)) {
            const cluster = clusters.find((cluster) => overlap(cluster[0], hit) > 0.3);

            cluster ? cluster.push(hit) : clusters.push([hit]);
        }

        return clusters.map((cluster) => {
            const weight = cluster.reduce((sum, hit) => sum + hit.score, 0);
            const mean = (key) => cluster.reduce((sum, hit) => sum + hit[key] * hit.score, 0) / weight;

            return { x: mean('x'), y: mean('y'), width: mean('width'), height: mean('height'), score: cluster[0].score };
        });
    };

    window.detectFaces = async (url) => {
        const started = performance.now();

        const image = new Image();

        image.src = url;

        await image.decode();

        const factor = Math.min(1, 2048 / Math.max(image.naturalWidth, image.naturalHeight));
        const width = Math.round(image.naturalWidth * factor);
        const height = Math.round(image.naturalHeight * factor);
        const whole = draw(image, 0, 0, image.naturalWidth, image.naturalHeight, width, height);

        const hits = find(whole, 0, 0, width, height);

        for (const share of [0.6, 0.35]) {
            const side = Math.round(Math.min(width, height) * share);

            for (const top of starts(height, side)) {
                for (const left of starts(width, side)) {
                    hits.push(...find(draw(whole, left, top, side, side, side, side), left, top, width, height));
                }
            }
        }

        return {
            width: image.naturalWidth,
            height: image.naturalHeight,
            faces: join(hits).filter((face) => face.score >= 0.5),
            ms: Math.round(performance.now() - started),
        };
    };

    document.documentElement.dataset.ready = 'true';
</script>
</body>
</html>
