<x-preview.layout title="Photos">
    <style>
        .photo-card { display: flex; gap: 24px; align-items: flex-start; padding: 16px 0; border-top: 1px solid #CFC9BD; }
        .photo-card.hidden-photo figure { opacity: 0.45; }
        .photo-card figure { position: relative; width: 480px; flex: none; }
        .photo-card img { display: block; width: 100%; }
        .photo-card svg { position: absolute; inset: 0; width: 100%; height: 100%; }
        .bad { color: #B02A1E; font-weight: 600; }
        .good { color: #2F6B3A; font-weight: 600; }
    </style>

    <h1>Photos</h1>
    <p class="muted">
        Every photo the frame chooses from, with the faces the detector found (green when the crop keeps them) and the crop at the photo area of 1200 by 690 pixels; the band covers the shaded part.
        <code>php artisan detect-faces</code> searches photos without faces; the nightly sync does it for new photos.
    </p>

    @if($samples)
        <p class="note">No album photo is synced, so the frame chooses from the sample photos.</p>
    @endif

    @foreach($photos as ['photo' => $photo, 'crop' => $crop])
        @php($bandTop = $crop->y + $crop->height * (690 - 106) / 690)
        @php($stroke = max($photo->width, $photo->height) / 250)
        <section id="photo-{{ $photo->photo?->id }}" @class(['photo-card', 'hidden-photo' => $photo->hidden()])>
            <figure>
                <img src="{{ $photo->urlPath() }}" alt="" loading="lazy">
                <svg viewBox="0 0 {{ $photo->width }} {{ $photo->height }}" preserveAspectRatio="none">
                    <rect x="{{ $crop->x }}" y="{{ $bandTop }}" width="{{ $crop->width }}" height="{{ $crop->y + $crop->height - $bandTop }}" fill="rgba(242, 194, 0, 0.35)" />
                    <rect x="{{ $crop->x }}" y="{{ $crop->y }}" width="{{ $crop->width }}" height="{{ $crop->height }}" fill="none" stroke="#F2C200" stroke-width="{{ $stroke }}" />
                    @foreach($photo->faces ?? [] as $index => $face)
                        <rect x="{{ $face->x * $photo->width }}" y="{{ $face->y * $photo->height }}" width="{{ $face->width * $photo->width }}" height="{{ $face->height * $photo->height }}" fill="none" stroke="{{ in_array($index, $crop->kept, true) ? '#18C25A' : '#9A958C' }}" stroke-width="{{ $stroke }}" />
                    @endforeach
                </svg>
            </figure>
            <div>
                <h3>Photo {{ $loop->iteration }}{{ $photo->isSample() ? " · {$photo->name}" : '' }}</h3>
                @if($photo->hidden())
                    <p class="bad">Never shown</p>
                @elseif($crop->skipped)
                    <p class="bad">Skipped: the faces do not fit above the band, or the photo is too small</p>
                @else
                    <p class="good">Usable</p>
                @endif
                <p>{{ $photo->faces === null ? 'Faces not searched yet' : count($photo->faces).' faces' }}</p>
                @if(! $photo->isSample())
                    <form method="post" action="{{ route($photo->hidden() ? 'preview.hiddenPhotos.destroy' : 'preview.hiddenPhotos.store', $photo->photo) }}" class="inline">
                        @csrf
                        @if($photo->hidden())
                            @method('delete')
                        @endif
                        <button type="submit">{{ $photo->hidden() ? 'Show again' : 'Never show this photo' }}</button>
                    </form>
                @endif
            </div>
        </section>
    @endforeach
</x-preview.layout>
