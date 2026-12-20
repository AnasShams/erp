<?php

namespace App\Services\Zatca;

use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** One HTTP call to ZATCA's e-invoicing API. Keeps credentials out of errors and logs. */
class Gateway
{
    private const URLS = [
        'sandbox' => 'https://gw-fatoora.zatca.gov.sa/e-invoicing/developer-portal',
        'simulation' => 'https://gw-fatoora.zatca.gov.sa/e-invoicing/simulation',
        'production' => 'https://gw-fatoora.zatca.gov.sa/e-invoicing/core',
    ];

    public function __construct(private string $environment) {}

    /** @return array<int,string> ZATCA's validation messages as one line each */
    public static function messages(array $validationResults): array
    {
        $out = [];
        foreach (['errorMessages' => 'Error', 'warningMessages' => 'Warning', 'infoMessages' => 'Info'] as $k => $label) {
            foreach ($validationResults[$k] ?? [] as $m) {
                $out[] = "{$label} [".($m['code'] ?? '?').'] '.($m['message'] ?? '');
            }
        }

        return $out;
    }

    /** Short text for an answer that is not a plain success. @param array{status:int, body:array} $r */
    public static function reason(array $r): string
    {
        $b = $r['body'];
        $text = $b['message'] ?? $b['dispositionMessage'] ?? $b['error'] ?? (isset($b['errors']) ? json_encode($b['errors']) : null);

        return 'HTTP '.$r['status'].($text ? ': '.\Illuminate\Support\Str::limit((string) $text, 300) : '');
    }

    /** @param array{string,string}|null $auth certificate token and secret (HTTP Basic) @return array{status:int, body:array} */
    public function call(string $method, string $path, array $body, array $headers = [], ?array $auth = null): array
    {
        $req = Http::acceptJson()->withHeaders(['Accept-Version' => 'V2', 'Accept-Language' => 'en'] + $headers)->timeout(30);
        if ($auth) {
            $req = $req->withBasicAuth($auth[0], $auth[1]);
        }

        try {
            $r = $req->send($method, self::URLS[$this->environment].$path, ['json' => $body]);
        } catch (ConnectionException) {
            throw new DomainException('ZATCA could not be reached. Check the internet connection and try again.');
        }

        return ['status' => $r->status(), 'body' => $r->json() ?? []];
    }
}
