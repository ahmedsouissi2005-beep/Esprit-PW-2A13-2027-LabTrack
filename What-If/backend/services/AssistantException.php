<?php
/**
 * What-If/backend/services/AssistantException.php
 * Demande à l'assistant refusée avant tout appel à Gemini (ConversationService).
 * Codes : empty, too_long, consent, not_found, user_rate, user_daily ;
 * dictée : audio_format, audio_empty, audio_too_long, voice_rate, voice_daily.
 */
final class AssistantException extends RuntimeException
{
    public function __construct(public readonly string $codeName, public readonly int $retryAfter = 0)
    {
        parent::__construct('assistant: ' . $codeName);
    }
}
