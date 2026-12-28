<?php

namespace App\Tests\Isolation;

use PHPUnit\Framework\TestCase;

/**
 * La forme du domaine, lue par réflexion : rien ne doit se modifier ou se construire en contournant les règles.
 */
final class AggregateShapeTest extends TestCase
{
    private const AGGREGATES = ['App\Catalog\Domain\Product', 'App\Cart\Domain\Cart', 'App\Cart\Domain\PromoCode', 'App\Cart\Domain\ThreeForTwo'];

    public function testDomainClassesCannotBeForged(): void
    {
        $classes = $this->domainClasses();
        // Sans eux, le test réussirait sans rien avoir lu.
        self::assertSame([], array_values(array_diff(self::AGGREGATES, array_keys($classes))));

        $faults = [];
        foreach ($classes as $name => $class) {
            if ($class->isEnum()) {
                continue;
            }
            if (!$class->isFinal()) {
                $faults[] = "$name : n'est pas final";
            }
            foreach ($class->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
                if ($property->getDeclaringClass()->getName() === $name && !$property->isReadOnly() && !$property->isPrivateSet()) {
                    $faults[] = "$name::\${$property->getName()} : modifiable de l'extérieur";
                }
            }
            foreach ($class->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                if (1 === preg_match('/^set[A-Z]/', $method->getName()) && !$class->isSubclassOf(\Throwable::class)) {
                    $faults[] = "$name::{$method->getName()}() : un « set » contourne les règles";
                }
            }
            if ((\in_array($name, self::AGGREGATES, true) || $this->hasNamedFactory($class)) && !$class->getConstructor()?->isPrivate()) {
                $faults[] = "$name : constructeur à rendre privé";
            }
        }

        self::assertSame([], $faults);
    }

    /** @param \ReflectionClass<object> $class */
    private function hasNamedFactory(\ReflectionClass $class): bool
    {
        foreach ($class->getMethods(\ReflectionMethod::IS_STATIC) as $method) {
            $type = $method->getReturnType();
            if ($method->isPublic() && $type instanceof \ReflectionNamedType && \in_array($type->getName(), ['self', 'static', $class->getName()], true)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, \ReflectionClass<object>> */
    private function domainClasses(): array
    {
        $source = \dirname(__DIR__, 2).'/src';
        $classes = [];
        foreach ((array) glob($source.'/*/Domain') as $folder) {
            $files = new \RegexIterator(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator((string) $folder)), '/\.php$/');
            foreach ($files as $file) {
                \assert($file instanceof \SplFileInfo);
                if (1 === preg_match('/ \d+\.php$/', $file->getFilename())) {
                    continue;
                }
                /** @var class-string $name */
                $name = 'App'.str_replace('/', '\\', substr($file->getPathname(), \strlen($source), -4));
                $classes[$name] = new \ReflectionClass($name);
            }
        }

        return $classes;
    }
}
