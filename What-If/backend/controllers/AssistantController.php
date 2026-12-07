<?php
/**
 * What-If/backend/controllers/AssistantController.php
 * Assistant What-If : page de conversation (menu « Et si… ») et API JSON appelée par
 * What-If/assets/js/etsi-assistant.js. Toute la logique des conversations et de Gemini est dans
 * ConversationService : ce contrôleur vérifie l'accès, lit la demande et met en forme la réponse.
 *
 * Sécurité : connexion obligatoire ; API en POST avec le jeton CSRF dans l'en-tête X-CSRF-Token ;
 * chaque conversation relue avec « appartient au compte connecté » ; clé API jamais envoyée au navigateur ;
 * textes renvoyés bruts (la page les affiche comme du texte, jamais comme du HTML) ; dictée : WAV vérifié puis oublié.
 */
require_once LABTRACK_PATH . '/config/database.php';
require_once WHATIF_PATH . '/backend/services/ConversationService.php';

class AssistantController extends WhatIfController
{
    /** Textes utilisés par le JavaScript de la page (data-i18n) */
    private const JS_TEXTS = [
        'etsi_ai_name', 'etsi_ai_new', 'etsi_ai_thinking', 'etsi_ai_thinking_long', 'etsi_ai_thinking_longer',
        'etsi_ai_retry', 'etsi_ai_retry_in', 'etsi_ai_copy', 'etsi_ai_copied', 'etsi_ai_delete_confirm',
        'etsi_ai_urgent', 'etsi_ai_suggestions', 'etsi_ai_count', 'etsi_ai_unsent', 'etsi_ai_err_offline',
        'etsi_ai_err_unavailable', 'etsi_ai_withdraw_confirm',
        // Dictée vocale
        'etsi_ai_mic_start', 'etsi_ai_mic_stop', 'etsi_ai_mic_cancel', 'etsi_ai_listening', 'etsi_ai_silence', 'etsi_ai_transcribing',
        'etsi_ai_transcribed', 'etsi_ai_voice_lang_unknown', 'etsi_ai_voice_max_reached', 'etsi_ai_err_mic_denied',
        'etsi_ai_err_mic_unavailable', 'etsi_ai_err_mic_unsupported', 'etsi_ai_err_mic_busy', 'etsi_ai_err_audio_empty',
        'etsi_ai_err_audio_format', 'etsi_ai_err_transcribe',
    ];

    /** Erreurs temporaires : le bouton « Réessayer » est proposé */
    private const RETRYABLE = ['user_rate', 'voice_rate', 'rate_limited', 'unavailable', 'timeout', 'network', 'bad_response', 'model_not_found'];

    /** Taille maximale du corps JSON : une dictée de 60 s en base64 (environ 2,9 Mo) */
    private const BODY_MAX = 3200000;

    private PDO $db;
    private array $t;
    private string $lang;
    private ConversationService $service;

    /** @param ConversationService|null $service service des conversations (remplaçable dans les tests) */
    public function __construct(?ConversationService $service = null)
    {
        $this->db = Database::getConnexion();
        $this->t = AuthController::loadTranslations();
        $this->lang = AuthController::getLang();
        $this->service = $service ?? new ConversationService($this->db, GeminiClient::forServer());
    }

    /** Page de l'assistant ; ?id= : conversation ouverte au chargement (après un changement de langue) */
    public function page(): void
    {
        AuthController::requireAuth();
        $this->renderFront('etsi_assistant', [
            'pageTitle'   => $this->t['etsi_ai_title'] . ' - LabTrack',
            'currentPage' => 'etsi',
            'i18n'        => array_intersect_key($this->t, array_flip(self::JS_TEXTS)),
            'configured'  => $this->service->isConfigured(),
            'consent'     => $this->service->hasConsent($this->me()),
            'openId'      => max(0, (int) ($_GET['id'] ?? 0)),
            'messageMax'  => ConversationService::MESSAGE_MAX,
            'voiceMax'    => ConversationService::VOICE_SECONDS_MAX,
        ]);
    }

    /** API JSON (POST, en-tête X-CSRF-Token). Actions : state, open, send, transcribe, delete, consent, withdraw */
    public function api(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        if (!AuthController::isAuthenticated()) {
            $this->json(401, ['ok' => false, 'code' => 'login', 'error' => $this->t['etsi_ai_err_login']]);
        }
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($token) || empty($_SESSION['csrf_token'])
                || !hash_equals($_SESSION['csrf_token'], $token)) {
            $this->json(403, ['ok' => false, 'code' => 'csrf', 'error' => $this->t['err_csrf']]);
        }
        $input = json_decode((string) file_get_contents('php://input', false, null, 0, self::BODY_MAX + 1), true);
        $userId = $this->me();
        session_write_close();   // la session est libérée pendant l'appel à Gemini : les autres pages restent utilisables
        [$status, $body] = $this->handle($userId, is_array($input) ? $input : []);
        $this->json($status, $body);
    }

    /**
     * Traite une action pour un compte (public pour les tests).
     * @return array{0: int, 1: array} [code HTTP, réponse JSON]
     */
    public function handle(int $userId, array $input): array
    {
        $action = is_string($input['action'] ?? null) ? $input['action'] : 'state';
        $id = filter_var($input['id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) ?: 0;
        try {
            switch ($action) {
                case 'state':
                    return [200, $this->state($userId, $id)];
                case 'open':
                    $conversation = $this->service->find($userId, $id) ?? throw new AssistantException('not_found');
                    return [200, ['ok' => true, 'conversation' => $this->conversationData($conversation)]];
                case 'send':
                    @set_time_limit(150);
                    $text = is_string($input['message'] ?? null) ? $input['message'] : '';
                    $result = $this->service->send($userId, $id, $text, $this->lang);
                    return [200, [
                        'ok'            => true,
                        'conversation'  => $result['conversation']->toSummary(),
                        'messages'      => [$result['user']->toArray(), $result['assistant']->toArray()],
                        'conversations' => $this->summaries($userId),
                    ]];
                case 'transcribe':
                    // Dictée : WAV en base64 ; le texte reconnu revient dans la zone de saisie, jamais envoyé d'office
                    @set_time_limit(60);
                    $audio = is_string($input['audio'] ?? null) ? $input['audio'] : '';
                    $wav = $audio === '' ? '' : base64_decode($audio, true);
                    if ($wav === false) {
                        throw new AssistantException('audio_format');
                    }
                    $result = $this->service->transcribe($userId, $wav);
                    return [200, ['ok' => true, 'text' => $result['text'], 'langue' => $result['langue']]];
                case 'delete':
                    if (!$this->service->delete($userId, $id)) {
                        throw new AssistantException('not_found');
                    }
                    return [200, ['ok' => true, 'conversations' => $this->summaries($userId)]];
                case 'consent':
                    $this->service->giveConsent($userId);
                    return [200, ['ok' => true, 'consent' => true]];
                case 'withdraw':
                    $this->service->withdrawConsent($userId);
                    return [200, ['ok' => true, 'consent' => false]];
                default:
                    return [400, ['ok' => false, 'code' => 'action', 'error' => $this->t['etsi_ai_err_action']]];
            }
        } catch (AssistantException $e) {
            return $this->error($e->codeName, $e->retryAfter);
        } catch (GeminiException $e) {
            return $this->error($e->codeName, $e->retryAfter);
        }
    }

    private function state(int $userId, int $id): array
    {
        $open = $id > 0 ? $this->service->find($userId, $id) : null;
        return [
            'ok'            => true,
            'configured'    => $this->service->isConfigured(),
            'consent'       => $this->service->hasConsent($userId),
            'conversations' => $this->summaries($userId),
            'conversation'  => $open ? $this->conversationData($open) : null,
        ];
    }

    private function summaries(int $userId): array
    {
        return array_map(fn(ConversationModel $c) => $c->toSummary(), $this->service->conversations($userId));
    }

    private function conversationData(ConversationModel $c): array
    {
        return $c->toSummary() + ['messages' => array_map(fn(MessageModel $m) => $m->toArray(), $this->service->messages($c))];
    }

    /** Erreur expliquée dans la langue de l'interface, avec le délai avant un nouvel essai s'il est connu */
    private function error(string $code, int $retryAfter): array
    {
        $status = match ($code) {
            'empty', 'too_long', 'blocked', 'audio_format', 'audio_empty' => 422,
            'audio_too_long'                              => 413,
            'consent'                                     => 409,
            'not_found'                                   => 404,
            'user_rate', 'user_daily', 'voice_rate', 'voice_daily', 'rate_limited', 'quota' => 429,
            'not_configured', 'invalid_key', 'region'     => 503,
            'timeout'                                     => 504,
            default                                       => 502,
        };
        $message = $this->t['etsi_ai_err_' . $code] ?? $this->t['etsi_ai_err_unavailable'];
        if (str_contains($message, '%s')) {
            $message = sprintf($message, $this->duration(max(1, $retryAfter)));
        }
        return [$status, ['ok' => false, 'code' => $code, 'error' => $message, 'retry_after' => $retryAfter,
                          'retryable' => in_array($code, self::RETRYABLE, true)]];
    }

    /** Durée lisible : « 45 s », « 3 min », « 2 h » */
    private function duration(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds . ' s';
        }
        return $seconds < 3600 ? (int) ceil($seconds / 60) . ' min' : (int) ceil($seconds / 3600) . ' h';
    }

    private function json(int $status, array $body): never
    {
        http_response_code($status);
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    private function me(): int
    {
        return (int) ($_SESSION['user_id'] ?? 0);
    }
}
