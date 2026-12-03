<x-preview.layout title="Faces">
    <h1>Faces</h1>
    <p class="muted">
        Each photo is cropped and dithered at 1200 by 690 pixels, the photo size of a typical frame, and shown at 1:1.
        Flip between the cropped original and the ink versions in place.
        Photo credits are in <code>server/resources/scenarios/photos/people/CREDITS.md</code>.
    </p>

    @foreach($photos as $photo => $rendered)
        <h2>{{ $photo }}</h2>
        <x-preview.viewer
            :id="'photo-'.$loop->index"
            :width="1200"
            :height="690"
            selected="Ink (adapted)"
            :images="[
                'Original, cropped' => route('scenarioPhotos.show', ['path' => $photo]),
                'Ink (adapted)' => $rendered->url('ink-adapted.png'),
                'Ink (measured)' => $rendered->url('ink.png'),
            ]"
        />
    @endforeach
</x-preview.layout>
