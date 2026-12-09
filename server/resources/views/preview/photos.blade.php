<x-preview.layout title="Photos">
    <style>
        .photo-card { display: flex; gap: 24px; align-items: flex-start; flex-wrap: wrap; padding: 16px 0 24px; border-top: 1px solid #CFC9BD; }
        .photo-card.hidden-photo .original, .photo-card.hidden-photo .result { opacity: 0.45; }
        .original { position: relative; width: 360px; flex: none; }
        .original img { display: block; width: 100%; }
        .original svg { position: absolute; inset: 0; width: 100%; height: 100%; overflow: visible; }
        .facts { width: 300px; flex: none; }
        .facts dl { display: grid; grid-template-columns: auto 1fr; gap: 2px 12px; margin: 8px 0 12px; font-size: 14px; }
        .facts dt { color: #6B665E; }
        .facts dd { margin: 0; }
        .bad { color: #B02A1E; font-weight: 600; }
        .good { color: #2F6B3A; font-weight: 600; }
        .legend span { display: inline-block; margin-right: 14px; }
        .legend i { display: inline-block; width: 14px; height: 10px; border: 2px solid; margin-right: 4px; vertical-align: -1px; }
        table.summary { border-collapse: collapse; margin: 8px 0; }
        table.summary td, table.summary th { text-align: left; padding: 3px 14px 3px 0; vertical-align: top; }
    </style>

    <h1>Photos</h1>
    <p class="muted">
        Every photo the frame chooses from, with the faces the detector found, the crop at the photo area of 1200 by 690 pixels and the crop as it goes to the frame (shown at 1:1).
        A device frame draws a random usable photo, and every usable photo shows once before any shows again.
        <code>php artisan detect-faces</code> searches photos without faces; the nightly sync does it for new photos.
    </p>
    <p class="legend muted">
        <span><i style="border-color: #F2C200"></i>crop</span>
        <span><i style="border-color: #F2C200; background: rgba(242, 194, 0, 0.35)"></i>under the band</span>
        <span><i style="border-color: #18C25A"></i>face in the crop</span>
        <span><i style="border-color: #E03A2E"></i>face left out</span>
        <span><i style="border-color: #9A958C; border-style: dashed"></i>face too small to count</span>
    </p>

    <p class="muted">
        Photo tuning of the dithered crops:
        @foreach($tunings as $choice => $label)
            @if($choice === $tuning)
                <strong>{{ $label }}</strong>
            @else
                <a href="{{ route('preview.photos.index', ['photo_tuning' => $choice]) }}">{{ $label }}</a>
            @endif
            @if(! $loop->last) · @endif
        @endforeach
    </p>

    @if($samples)
        <p class="note">No album photo is synced, so the frame chooses from the sample photos.</p>
    @endif

    @php
        $usable = collect($reviews)->filter->usable();
        $skipped = collect($reviews)->filter(fn ($review) => $review->crop->skipped());
        $hidden = collect($reviews)->filter->hidden();
        $unsearched = collect($reviews)->filter(fn ($review) => $review->faces === null);
    @endphp

    <table class="summary">
        <tr><th>Photos</th><td>{{ count($reviews) }}, of which {{ $usable->count() }} usable</td></tr>
        <tr><th>Skipped</th><td>
            @forelse($skipped as $index => $review)
                <a href="#photo-{{ substr(md5($review->photo->key), 0, 12) }}">Photo {{ $index + 1 }}</a>: {{ $review->crop->skipReason->label() }}<br>
            @empty
                None
            @endforelse
        </td></tr>
        <tr><th>Never shown</th><td>
            @forelse($hidden as $index => $review)
                <a href="#photo-{{ substr(md5($review->photo->key), 0, 12) }}">Photo {{ $index + 1 }}</a> (since {{ $review->hiddenAt->setTimezone($timezone)->format('j M Y H:i') }})<br>
            @empty
                None
            @endforelse
        </td></tr>
        <tr><th>Not searched yet</th><td>{{ $unsearched->count() === 0 ? 'None' : $unsearched->count().' photos, cropped without faces until they are searched' }}</td></tr>
    </table>

    @foreach($reviews as $index => $review)
        @php
            $photo = $review->photo;
            $crop = $review->crop;
            $faces = $review->faces ?? [];
            $bandTop = $crop->y + $crop->height * (690 - 106) / 690;
        @endphp
        <section id="photo-{{ substr(md5($photo->key), 0, 12) }}" @class(['photo-card', 'hidden-photo' => $review->hidden()])>
            <div class="facts">
                <h3>Photo {{ $index + 1 }}{{ $photo->isSample() ? " · {$photo->name}" : '' }}</h3>
                @if($review->hidden())
                    <p class="bad">Never shown (since {{ $review->hiddenAt->setTimezone($timezone)->format('j M Y H:i') }})</p>
                @elseif($crop->skipped())
                    <p class="bad">Skipped: {{ $crop->skipReason->label() }}</p>
                @else
                    <p class="good">Usable</p>
                @endif
                <dl>
                    <dt>Size</dt>
                    <dd>{{ $photo->width }} × {{ $photo->height }}</dd>
                    @if($photo->takenAt !== null)
                        <dt>Taken</dt>
                        <dd>{{ \Carbon\CarbonImmutable::parse($photo->takenAt)->setTimezone($timezone)->format('j M Y') }}</dd>
                    @endif
                    <dt>Faces</dt>
                    <dd>
                        @if($review->faces === null && $review->stored?->error !== null)
                            <span class="bad">The search failed: {{ $review->stored->error }}</span>
                        @elseif($review->faces === null)
                            Not searched yet, cropped without faces
                        @elseif($faces === [])
                            None found
                        @else
                            {{ implode(', ', array_filter([
                                count($crop->kept).' in the crop',
                                $crop->dropped === [] ? null : count($crop->dropped).' left out',
                                $crop->ignored === [] ? null : count($crop->ignored).' too small',
                            ])) }}
                        @endif
                    </dd>
                    @if($review->stored !== null)
                        <dt>Searched</dt>
                        <dd>{{ $review->stored->detected_at->setTimezone($timezone)->format('j M Y H:i') }}, {{ $review->stored->duration_ms }} ms</dd>
                    @endif
                    <dt>Crop</dt>
                    <dd>{{ $crop->width }} × {{ $crop->height }} at {{ $crop->x }}, {{ $crop->y }}{{ $crop->withFaces ? '' : ', without faces' }}</dd>
                    <dt>Last shown</dt>
                    <dd>{{ $review->lastShownAt === null ? 'Never' : $review->lastShownAt->setTimezone($timezone)->format('D j M Y H:i') }}</dd>
                </dl>
                <form method="post" action="{{ route($review->hidden() ? 'preview.hiddenPhotos.destroy' : 'preview.hiddenPhotos.store') }}" class="inline">
                    @csrf
                    @if($review->hidden())
                        @method('delete')
                    @endif
                    <input type="hidden" name="key" value="{{ $photo->key }}">
                    <button type="submit">{{ $review->hidden() ? 'Show again' : 'Never show this photo' }}</button>
                </form>
            </div>

            <figure class="original">
                <img src="{{ $photo->urlPath() }}" alt="" loading="lazy">
                <svg viewBox="0 0 {{ $photo->width }} {{ $photo->height }}" preserveAspectRatio="none">
                    <rect x="{{ $crop->x }}" y="{{ $bandTop }}" width="{{ $crop->width }}" height="{{ $crop->y + $crop->height - $bandTop }}" fill="rgba(242, 194, 0, 0.35)" />
                    <rect x="{{ $crop->x }}" y="{{ $crop->y }}" width="{{ $crop->width }}" height="{{ $crop->height }}" fill="none" stroke="#F2C200" stroke-width="{{ max($photo->width, $photo->height) / 200 }}" />
                    @foreach($faces as $faceIndex => $face)
                        <rect
                            x="{{ $face->x * $photo->width }}"
                            y="{{ $face->y * $photo->height }}"
                            width="{{ $face->width * $photo->width }}"
                            height="{{ $face->height * $photo->height }}"
                            fill="none"
                            stroke="{{ in_array($faceIndex, $crop->kept, true) ? '#18C25A' : (in_array($faceIndex, $crop->dropped, true) ? '#E03A2E' : '#9A958C') }}"
                            stroke-width="{{ max($photo->width, $photo->height) / 250 }}"
                            @if(in_array($faceIndex, $crop->ignored, true)) stroke-dasharray="{{ max($photo->width, $photo->height) / 120 }}" @endif
                        >
                            <title>{{ number_format($face->score, 2) }}</title>
                        </rect>
                    @endforeach
                </svg>
                <figcaption>The photo with its faces and crop</figcaption>
            </figure>

            <figure class="result">
                <img class="pixels" src="{{ $crops[$index]->url('ink-adapted.png') }}" width="1200" height="690" alt="" loading="lazy">
                <figcaption>The crop as it goes to the frame (ink, adapted to white); the band covers the bottom 106 pixels</figcaption>
            </figure>
        </section>
    @endforeach
</x-preview.layout>
