<?php
/**
 * BaseLLM — common LLM interface.
 *
 * Every provider (Claude, OpenAI, local rule-based) implements complete().
 * The rest of the app is written against this interface, so switching models
 * is a one-line config change (config/model_config.yaml -> active_provider).
 */
abstract class BaseLLM
{
    protected array $cfg;

    public function __construct(array $cfg)
    {
        $this->cfg = $cfg;
    }

    /**
     * Send a system + user prompt, return the model's raw text response.
     * Implementations should throw \RuntimeException on hard failure.
     */
    abstract public function complete(string $system, string $user, array $opts = []): string;

    /** Human-readable model id for logging/UI. */
    public function modelName(): string
    {
        return $this->cfg['model'] ?? 'unknown';
    }

    /** Whether this client talks to a network API (false for local). */
    public function isRemote(): bool
    {
        return true;
    }

    /** Whether this client can read images (multimodal). */
    public function supportsVision(): bool
    {
        return false;
    }

    /**
     * Multimodal completion: a system + user prompt plus one or more images.
     * $images: [ ['mime' => 'image/png', 'data' => '<base64>'], ... ].
     * Default: providers without vision fall back to the text-only complete().
     */
    public function completeWithImages(string $system, string $user, array $images, array $opts = []): string
    {
        return $this->complete($system, $user, $opts);
    }

    /** Small helper: HTTP POST JSON with cURL, returns [status, body]. */
    protected function httpPostJson(string $url, array $headers, array $payload, int $timeout): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_SLASHES),
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);
        $body = curl_exec($ch);
        if ($body === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new \RuntimeException("HTTP request failed: {$err}");
        }
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$status, $body];
    }
}
