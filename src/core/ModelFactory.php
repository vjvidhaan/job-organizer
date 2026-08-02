<?php
/**
 * ModelFactory — model selection factory.
 *
 * Returns the BaseLLM implementation for the active provider. Falls back to the
 * local rule-based client when the chosen cloud provider has no API key, so the
 * app never hard-fails just because a key is missing.
 */
require_once APP_ROOT . '/src/core/BaseLLM.php';
require_once APP_ROOT . '/src/core/ClaudeClient.php';
require_once APP_ROOT . '/src/core/GptClient.php';
require_once APP_ROOT . '/src/core/LocalLLM.php';

class ModelFactory
{
    public static function create(?string $provider = null): BaseLLM
    {
        $provider = $provider ?: Config::activeProvider();

        // graceful fallback: cloud provider chosen but no key -> local
        if ($provider !== 'local' && !Config::apiKey($provider)) {
            Logger::warning("No API key for '{$provider}', falling back to local rule-based model.");
            $provider = 'local';
        }

        $cfg = Config::providerConfig($provider);

        switch ($provider) {
            case 'claude': return new ClaudeClient($cfg);
            case 'openai': return new GptClient($cfg);
            case 'local':
            default:       return new LocalLLM($cfg ?: ['model' => 'rule-based-v1']);
        }
    }

    /** The provider actually in effect (after key fallback). */
    public static function effectiveProvider(): string
    {
        $p = Config::activeProvider();
        if ($p !== 'local' && !Config::apiKey($p)) return 'local';
        return $p;
    }
}
