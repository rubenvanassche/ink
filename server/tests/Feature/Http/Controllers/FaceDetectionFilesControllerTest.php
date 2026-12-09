<?php

it('serves the MediaPipe script, its runtime and the model', function (string $file, string $type) {
    $this->get(route('faceDetectionFiles.show', ['file' => $file]))
        ->assertOk()
        ->assertHeader('content-type', $type);
})->with([
    ['vision_bundle.mjs', 'text/javascript; charset=utf-8'],
    ['wasm/vision_wasm_internal.js', 'text/javascript; charset=utf-8'],
    ['wasm/vision_wasm_internal.wasm', 'application/wasm'],
    ['blaze_face_full_range.tflite', 'application/octet-stream'],
]);

it('serves nothing else', function (string $file) {
    $this->get("/face-detection/files/{$file}")->assertNotFound();
})->with([
    'package.json',
    '../package.json',
    'wasm/../../../../.env',
]);
