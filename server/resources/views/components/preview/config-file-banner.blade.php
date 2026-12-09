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
                <li>{{ $error }}</li>
            @endforeach
        </ul>
        <span class="muted">File: <code>{{ $configFile->path }}</code></span>
    </div>
@endif
@if($configFile->warnings !== [])
    <div class="note" role="status">
        <b>config.yaml has keys the server ignores.</b> You can delete them.
        <ul>
            @foreach($configFile->warnings as $warning)
                <li>{{ $warning }}</li>
            @endforeach
        </ul>
    </div>
@endif
