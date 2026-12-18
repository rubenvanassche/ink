<?php

it('serves the face detection page with every file from this app', function () {
    $this->get(route('faceDetection.show'))
        ->assertOk()
        ->assertSee("from '/mediapipe/tasks-vision/vision_bundle.mjs'", false)
        ->assertSee('window.detectFaces', false)
        ->assertDontSee('https://', false);

    expect(public_path('mediapipe/tasks-vision/vision_bundle.mjs'))->toBeFile()
        ->and(public_path('mediapipe/tasks-vision/wasm/vision_wasm_internal.wasm'))->toBeFile()
        ->and(public_path('mediapipe/blaze_face_full_range.tflite'))->toBeFile();
});
