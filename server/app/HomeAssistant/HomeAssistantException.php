<?php

namespace App\HomeAssistant;

use Illuminate\Http\Client\HttpClientException;

/*
 * A Home Assistant answer this application cannot use. It extends the exception of Laravel's
 * HTTP client, so a caller catches every failure of a request in one place.
 */
class HomeAssistantException extends HttpClientException {}
