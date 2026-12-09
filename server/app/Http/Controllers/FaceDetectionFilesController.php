<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/*
 * The script, the WebAssembly runtime and the model of the MediaPipe face detector, for the
 * face detection page that Chrome opens. They come from the npm package (installed when the
 * image is built) and from `resources/face-detection/`, so Chrome never loads anything from
 * outside the home network. Only these files are served.
 */
class FaceDetectionFilesController extends Controller
{
    public function show(string $file): BinaryFileResponse
    {
        $package = base_path('node_modules/@mediapipe/tasks-vision');

        $files = [
            'vision_bundle.mjs' => ["{$package}/vision_bundle.mjs", 'text/javascript'],
            'wasm/vision_wasm_internal.js' => ["{$package}/wasm/vision_wasm_internal.js", 'text/javascript'],
            'wasm/vision_wasm_internal.wasm' => ["{$package}/wasm/vision_wasm_internal.wasm", 'application/wasm'],
            'blaze_face_full_range.tflite' => [resource_path('face-detection/blaze_face_full_range.tflite'), 'application/octet-stream'],
        ];

        if (! isset($files[$file])) {
            abort(404);
        }

        [$path, $type] = $files[$file];

        if (! is_file($path)) {
            abort(404);
        }

        return response()->file($path, [
            'Content-Type' => $type,
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
