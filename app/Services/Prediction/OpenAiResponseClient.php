<?php

namespace App\Services\Prediction;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenAiResponseClient
{
    public function create(array $parameters): object
    {
        $key = config('openai.api_key');
        $base = rtrim(config('openai.base_uri') ?: 'https://api.openai.com/v1', '/');
        if (! filled($key) || ! str_starts_with($base, 'https://')) {
            throw new RuntimeException('Geen geldige handmatige AI-configuratie.');
        }
        $response = Http::withToken($key)->withoutRedirecting()->timeout((int) config('openai.request_timeout', 30))
            ->withHeaders(array_filter(['OpenAI-Organization' => config('openai.organization'), 'OpenAI-Project' => config('openai.project')]))
            ->post($base.'/responses', $parameters);
        if (! $response->successful() || $response->json('status') !== 'completed') {
            throw new RuntimeException('Handmatige AI-aanvraag mislukt.');
        }

        return (object) ['outputText' => collect($response->json('output'))->where('type', 'message')
            ->pluck('content')->flatten(1)->where('type', 'output_text')->pluck('text')->implode('')];
    }
}
