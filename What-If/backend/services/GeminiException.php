<?php
/**
 * What-If/backend/services/GeminiException.php
 * Erreur renvoyée par Google Gemini (GeminiClient), traduite en code stable que l'interface explique.
 * Codes : not_configured, invalid_key, rate_limited, quota, unavailable, timeout, network, blocked,
 * bad_response, model_not_found, invalid_request, region.
 */
final class GeminiException extends RuntimeException
{
    public function __construct(
        public readonly string $codeName,
        public readonly int $retryAfter = 0,
        public readonly int $httpStatus = 0,
        string $detail = ''
    ) {
        parent::__construct('gemini: ' . $codeName . ($detail !== '' ? ' (' . $detail . ')' : ''));
    }
}
