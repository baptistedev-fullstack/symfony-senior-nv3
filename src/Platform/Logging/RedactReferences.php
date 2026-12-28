<?php

namespace App\Platform\Logging;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * La référence d'une commande donne accès à la commande : elle ne va dans aucun journal. L'identifiant du panier non
 * plus : l'envoyer de nouveau mène à la commande. Symfony écrit pourtant l'adresse demandée, et PostgreSQL recopie dans
 * ses erreurs la ligne refusée.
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
        // Le routeur décode l'adresse : « C%2D… » ouvre la commande comme « C-… ». On masque donc le texte décodé, et
        // tout ce qui suit « commande/ », quelle qu'en soit l'écriture.
        // Seuls les paniers ont un UUID v4 : l'identifiant interne d'une commande, un v7, reste lisible.
        $masked = (string) preg_replace(
            ['/C-[0-9A-Z]{16}/i', '#(commande/)[^/\s"\'?\#]+#i', '/[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}/i'],
            ['C-…', '$1…', '(panier)'],
            rawurldecode($text),
            -1,
            $count,
        );

        return 0 === $count ? $text : $masked;
    }
}
