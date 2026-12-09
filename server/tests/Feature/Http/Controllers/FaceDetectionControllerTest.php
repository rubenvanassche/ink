<?php

it('serves the face detection page with every file from this app', function () {
    $this->get(route('faceDetection.show'))
        ->assertOk()
        ->assertSee("from '/face-detection/files/vision_bundle.mjs'", false)
        ->assertSee('blaze_face_full_range.tflite', false)
        ->assertSee('window.detectFaces', false)
        ->assertDontSee('https://', false);
});
