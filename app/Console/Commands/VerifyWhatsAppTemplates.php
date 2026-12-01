<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

class VerifyWhatsAppTemplates extends Command
{
    protected $signature = 'whatsapp:verify-templates';
    protected $description = 'Read-only verification of configured template identities and components against Meta';

    public function handle(): int
    {
        $account = (string) config('services.whatsapp.business_account_id');
        $token = (string) config('services.whatsapp.access_token');
        $version = (string) config('services.whatsapp.api_version');
        if (! ctype_digit($account) || blank($token) || ! preg_match('/^v\d+\.\d+$/', $version)) {
            $this->error('Missing or invalid WhatsApp account, token or API version.');
            return self::FAILURE;
        }

        $rows = [];
        $allValid = true;
        foreach (config('whatsapp_templates', []) as $purpose => $expected) {
            try {
                $response = Http::withToken($token)->acceptJson()->timeout(30)
                    ->get("https://graph.facebook.com/{$version}/{$account}/message_templates", [
                        'name' => $expected['name'],
                        'fields' => 'name,language,status,components',
                        'limit' => 100,
                    ]);
                if (! $response->successful()) {
                    $rows[] = [$purpose, $expected['name'], $expected['language'], 'API error '.$response->status()];
                    $allValid = false;
                    continue;
                }
                $matches = collect($response->json('data', []))->filter(fn ($item) =>
                    ($item['name'] ?? null) === $expected['name']
                    && ($item['language'] ?? null) === $expected['language']);
                $match = $matches->count() === 1 ? $matches->first() : null;
                $result = $match ? $this->checkComponents($match, $expected) : 'Not found or ambiguous';
                $rows[] = [$purpose, $expected['name'], $expected['language'], $result];
                $allValid = $allValid && $result === 'Compatible';
            } catch (Throwable) {
                // Do not print exception text, URLs, tokens or provider response bodies.
                $rows[] = [$purpose, $expected['name'], $expected['language'], 'Connection or response error'];
                $allValid = false;
            }
        }

        $this->table(['Purpose', 'Meta name', 'Language', 'Result'], $rows);
        $this->line('Read-only check; no messages sent and no event selections modified.');
        return $allValid && count($rows) > 0 ? self::SUCCESS : self::FAILURE;
    }

    public function checkComponents(array $template, array $expected): string
    {
        if (($template['status'] ?? null) !== 'APPROVED') {
            return 'Not approved';
        }
        $components = collect($template['components'] ?? []);
        $header = $components->firstWhere('type', 'HEADER');
        $body = $components->firstWhere('type', 'BODY');
        $buttons = $components->firstWhere('type', 'BUTTONS')['buttons'] ?? [];
        if (($header['format'] ?? null) !== $expected['header'] || ! is_string($body['text'] ?? null)) {
            return 'Header or body mismatch';
        }
        preg_match_all('/\{\{\s*(\d+)\s*\}\}/', $body['text'], $matches);
        $indices = array_values(array_unique(array_map('intval', $matches[1])));
        sort($indices);
        if ($indices !== range(1, count($expected['body_fields']))
            || substr_count($body['text'], '{{') !== count($matches[0])) {
            return 'Body variable mismatch';
        }
        if (array_column($buttons, 'type') !== $expected['buttons']) {
            return 'Button mismatch';
        }
        if (isset($expected['url']) && ($buttons[2]['url'] ?? null) !== $expected['url']) {
            return 'Dynamic URL mismatch';
        }
        return 'Compatible';
    }
}
