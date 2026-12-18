@inject('configFile', 'App\DataDisk\ConfigFile')
@if(! $configFile->isValid())
    <div class="note config-error" role="alert">
        <b>config.yaml has {{ count($configFile->errors) === 1 ? 'an error' : 'errors' }}.</b>
        @if($configFile->lastValidAt === null)
            There is no earlier valid version, so the built in defaults apply until you fix the file.
        @else
            The server keeps using the last valid version, from {{ $configFile->lastValidAt->setTimezone(config('frame.schedule.timezone'))->format('j M Y H:i') }}, until you fix the file.
        @endif
        <ul>
            @foreach($configFile->errors as $error)
                <li>{{ \App\Photos\AlbumLink::mask($error) }}</li>
            @endforeach
        </ul>
        <span class="muted">File: <code>{{ $configFile->path }}</code></span>
    </div>
@endif
@if($configFile->warnings !== [] && ! request()->routeIs('preview.configFile.show'))
    <p class="note" role="status">
        <b>config.yaml has {{ count($configFile->warnings) === 1 ? 'a key' : count($configFile->warnings).' keys' }} the server ignores.</b>
        See the <a href="{{ route('preview.configFile.show') }}">Config page</a>.
    </p>
@endif
