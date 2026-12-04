@inject('configFile', 'App\DataDisk\ConfigFileStatus')
@if(! $configFile->isValid())
    <div class="note config-error" role="alert">
        <b>config.yaml has {{ count($configFile->errors) === 1 ? 'an error' : 'errors' }}.</b>
        @if($configFile->source === \App\DataDisk\Enums\ConfigFileSource::LastValidCopy)
            The server keeps using the last valid version, from {{ $configFile->lastValidAt->setTimezone(config('frame.schedule.timezone'))->format('j M Y H:i') }}, until you fix the file.
        @else
            There is no earlier valid version, so the built in defaults apply until you fix the file.
        @endif
        <ul>
            @foreach($configFile->errors as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
        <span class="muted">File: <code>{{ $configFile->path }}</code></span>
    </div>
@endif
