<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * An error of the API (T7), answered as {"error": {"code", "message"}}: the
 * code is for the program and never changes, the message (in French, as the
 * documentation) for the person reading it.
 */
final class ApiProblem extends HttpException
{
    /** Code => HTTP status, message. All of them are in resources/openapi/v1.json. */
    public const ALL = [
        'missing_key' => [401, 'Clé absente : envoyez-la dans l’en-tête « Authorization: Bearer VOTRE_CLE ».'],
        'invalid_key' => [401, 'Clé inconnue à cette adresse.'],
        'revoked_key' => [401, 'Cette clé a été retirée par l’entreprise.'],
        'expired_key' => [401, 'Cette clé a expiré : demandez-en une nouvelle à l’entreprise.'],
        'company_suspended' => [403, 'Le compte de cette entreprise est suspendu.'],
        'missing_permission' => [403, 'Cette clé ne donne pas accès à ces données.'],
        'not_found' => [404, 'Adresse ou élément introuvable.'],
        'read_only' => [405, 'L’API est en lecture seule : seules les requêtes GET sont acceptées.'],
        'invalid_parameters' => [422, 'Un paramètre n’est pas valable.'],
        'too_many_calls' => [429, 'Trop d’appels : attendez le nombre de secondes indiqué par l’en-tête « Retry-After ».'],
        'server_error' => [500, 'Une erreur est survenue de notre côté. Réessayez ; si elle continue, contactez le support.'],
        'unavailable' => [503, 'Service momentanément indisponible : réessayez dans quelques minutes.'],
    ];

    /** @param  array<string, string|int>  $headers */
    public function __construct(public readonly string $problem, array $headers = [])
    {
        [$status, $message] = self::ALL[$problem];

        parent::__construct($status, $message, headers: $headers);
    }

    /** Any error met on the way, in the API's own words. */
    public static function answer(Throwable $e): JsonResponse
    {
        $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;
        $code = match (true) {
            $e instanceof self => $e->problem,
            $e instanceof ValidationException => 'invalid_parameters',
            $status === 404 => 'not_found',
            $status === 405 => 'read_only',
            $status === 429 => 'too_many_calls',
            $status === 503 => 'unavailable',
            // Any other refusal is about what was sent (a malformed address, a body too large).
            $status < 500 => 'invalid_parameters',
            default => 'server_error',
        };

        return self::json([
            'error' => [
                'code' => $code,
                'message' => self::ALL[$code][1],
                ...($e instanceof ValidationException ? ['fields' => $e->errors()] : []),
            ],
        ], self::ALL[$code][0], $e instanceof HttpExceptionInterface ? $e->getHeaders() : []);
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, string|int>  $headers
     */
    public static function json(array $body, int $status = 200, array $headers = []): JsonResponse
    {
        return new JsonResponse($body, $status, $headers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }
}
