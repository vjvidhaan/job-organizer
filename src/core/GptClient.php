<?php
/**
 * GptClient — OpenAI Chat Completions client (optional alternative provider).
 * Included so the ModelFactory can switch providers with a config change.
 */
class GptClient extends BaseLLM
{
    public function complete(string $system, string $user, array $opts = []): string
    {
        $key = Config::apiKey('openai');
        if (!$key) {
            throw new \RuntimeException('OPENAI_API_KEY is not set.');
        }

        $url = $this->cfg['api_base'] ?? 'https://api.openai.com/v1/chat/completions';
        $payload = [
            'model'       => $opts['model'] ?? $this->cfg['model'],
            'temperature' => (float)($opts['temperature'] ?? $this->cfg['temperature'] ?? 0.0),
            'max_tokens'  => (int)($opts['max_tokens'] ?? $this->cfg['max_tokens'] ?? 1500),
            'messages'    => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user',   'content' => $user],
            ],
        ];
        $headers = [
            'content-type: application/json',
            'authorization: Bearer ' . $key,
        ];

        [$status, $body] = $this->httpPostJson($url, $headers, $payload, (int)($this->cfg['timeout_seconds'] ?? 45));
        $data = json_decode($body, true);

        if ($status < 200 || $status >= 300) {
            $msg = $data['error']['message'] ?? substr($body, 0, 300);
            throw new \RuntimeException("OpenAI API error {$status}: {$msg}");
        }
        $text = $data['choices'][0]['message']['content'] ?? '';
        if ($text === '') throw new \RuntimeException('OpenAI returned empty content.');
        return $text;
    }

    public function modelName(): string { return $this->cfg['model'] ?? 'gpt'; }
}
