<?php

namespace App\Platform\Logging;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * La référence d'une commande donne accès à la commande : elle ne va dans aucun journal. Symfony y écrit pourtant
 * l'adresse demandée, et PostgreSQL recopie dans ses erreurs la valeur refusée.
 */
#[AsMonologProcessor]
final readonly class RedactReferences
{
    public function __invoke(LogRecord $record): LogRecord
    {
        $context = [];
        foreach ($record->context as $key => $value) {
            if ($value instanceof HttpExceptionInterface) {
                // Monolog reconnaît les 404 et 405 à la classe de l'exception : un double sans données la garde.
                // La cause et la pile vont à côté.
                $context[$key] = new HttpException($value->getStatusCode(), self::redact($value->getMessage()));
                $key .= '_detail';
            }
            $context[$key] = self::clean($value);
        }

        return $record->with(message: self::redact($record->message), context: $context);
    }

    private static function clean(mixed $value): mixed
    {
        return match (true) {
            \is_string($value) => self::redact($value),
            \is_array($value) => array_map(self::clean(...), $value),
            $value instanceof \Throwable => [
                'class' => $value::class,
                'message' => self::redact($value->getMessage()),
                'file' => $value->getFile().':'.$value->getLine(),
                // Sans les arguments : la référence peut en être un.
                'trace' => array_map(
                    static fn (array $frame): array => array_intersect_key($frame, ['file' => 0, 'line' => 0, 'class' => 0, 'function' => 0]),
                    $value->getTrace(),
                ),
                'previous' => self::clean($value->getPrevious()),
            ],
            default => $value,
        };
    }

    private static function redact(string $text): string
    {
        return (string) preg_replace('/C-[0-9A-Z]{16}/i', 'C-…', $text);
    }
}
