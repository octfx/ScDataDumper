<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper;

use DOMElement;
use DOMNode;
use Octfx\ScDataDumper\Helper\Element;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RegexIterator;

/**
 * @deprecated Eager hydration is deprecated
 */
class ElementDefinitionFactory
{
    private static ?ElementDefinitionFactory $instance = null;

    private array $definitions;

    public function __construct()
    {
        $allFiles = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/Definitions'));
        $phpFiles = new RegexIterator($allFiles, '/\.php$/');
        foreach ($phpFiles as $phpFile) {
            $className = str_replace(
                [
                    __DIR__,
                    '.php',
                    DIRECTORY_SEPARATOR,
                ],
                [
                    '',
                    '',
                    '\\',
                ],
                $phpFile->getRealPath()
            );

            $className = 'Octfx\\ScDataDumper'.$className;

            $elementName = str_replace('.php', '', $phpFile->getFilename());

            $this->definitions[$elementName] = $className;
            $this->definitions[strtolower($elementName)] = $className;
        }
    }

    public function getElementDefinition(DOMNode $element): ?Element
    {
        $path = $element->parentNode instanceof DOMElement ? null : $element->getNodePath();

        if ($path) {
            $parts = explode('/', ltrim($path, '/'));

            $elementName = array_shift($parts);
            $elementName = explode('.', $elementName);
            $elementName = array_shift($elementName);

            if ($elementName) {
                array_unshift($parts, $elementName);
            } else {
                $parts = explode('/', ltrim($path, '/'));
            }

            $path = implode('/', $parts);
            $res = array_filter($this->definitions, static fn ($classPath) => str_ends_with($classPath, $path));

            if (! empty($res)) {
                $vals = array_values($res)[0];

                return new $vals($element);
            }
        }

        return $this->getNamedDefinition($element);
    }

    public function getNamedDefinition(DOMNode $element): ?Element
    {
        $class = $this->definitions[$element->nodeName] ?? null;

        return $class === null ? null : new $class($element);
    }

    public static function getDefinition(DOMNode $element): ?Element
    {
        return self::getInstance()->getElementDefinition($element);
    }

    public static function getInstance(): self
    {
        return self::$instance ??= new self;
    }
}
