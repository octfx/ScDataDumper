<?php

namespace Octfx\ScDataDumper\Helper;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Octfx\ScDataDumper\Services\ServiceFactory;

trait XmlAccess
{
    protected ?DOMXPath $domXPath = null;

    public function get(string $xPath, $default = null, bool $raw = false): mixed
    {
        if ($this->domXPath === null) {
            $this->initXPath();
        }

        [$query, $attribute] = $this->splitXPathAttribute($xPath);

        $document = $this->getDomDocument();
        $contextNode = $this instanceof Element
            ? $this->getNode()
            : ($document->documentElement ?? $document);

        if ($query === '') {
            $query = '.';
        }

        $nodes = $this->domXPath->query($query, $contextNode);

        if ($nodes !== false && $nodes->length > 0) {
            $node = $nodes->item(0);

            if ($attribute) {
                $attribute = $node?->attributes?->getNamedItem($attribute)?->nodeValue;

                if ($attribute === null) {
                    return $default;
                }

                if (is_numeric($attribute)) {
                    return (float) $attribute;
                }

                if (! $raw && str_starts_with($attribute, '@')) {
                    try {
                        if (ServiceFactory::isInitialized()) {
                            return ServiceFactory::getLocalizationService()->translateValue($attribute)
                                ?? $default;
                        }
                    } catch (\Throwable) {
                    }

                    return $attribute;
                }

                return $attribute;
            }

            return $node ? new Element($node) : $default;
        }

        return $default;
    }

    /**
     * Retrieve all matching elements or attribute values using an XPath-like query.
     *
     * The query is evaluated with the current element as the context node (if this trait is used
     * in Element) or the document element otherwise. Relative and absolute path behavior matches
     * {@see get()}.
     *
     * Attribute lookups use the same @ syntax as {@see get()}. When querying attributes, values
     * are returned for every matched node that defines the attribute; missing attributes are
     * skipped. Numeric attribute values are cast to float.
     *
     * @param  bool  $raw  When true, skip auto-translation of @-prefixed attribute values.
     * @return list<Element|float|string>
     */
    public function getAll(string $xPath, bool $raw = false): array
    {
        if ($this->domXPath === null) {
            $this->initXPath();
        }

        [$query, $attribute] = $this->splitXPathAttribute($xPath);

        $document = $this->getDomDocument();
        $contextNode = $this instanceof Element
            ? $this->getNode()
            : ($document->documentElement ?? $document);

        if ($query === '') {
            $query = '.';
        }

        $nodes = $this->domXPath->query($query, $contextNode);

        if ($nodes === false || $nodes->length === 0) {
            return [];
        }

        $results = [];

        foreach ($nodes as $node) {
            if ($attribute !== null) {
                $value = $node?->attributes?->getNamedItem($attribute)?->nodeValue;

                if ($value === null) {
                    continue;
                }

                if (is_numeric($value)) {
                    $results[] = (float) $value;
                } elseif (! $raw && str_starts_with($value, '@')) {
                    try {
                        if (ServiceFactory::isInitialized()) {
                            $results[] = ServiceFactory::getLocalizationService()->translateValue($value)
                                ?? $value;

                            continue;
                        }
                    } catch (\Throwable) {
                    }
                    $results[] = $value;
                } else {
                    $results[] = $value;
                }

                continue;
            }

            if ($node instanceof DOMElement) {
                $results[] = new Element($node);
            }
        }

        return $results;
    }

    /**
     * Splits the xPath into query and attribute parts while ignoring @ signs inside predicates.
     *
     * @return array{0:string,1:string|null}
     */
    private function splitXPathAttribute(string $xPath): array
    {
        $depth = 0;
        $attributePos = -1;

        for ($i = 0, $length = strlen($xPath); $i < $length; $i++) {
            $char = $xPath[$i];

            if ($char === '[') {
                $depth++;
            } elseif ($char === ']') {
                $depth = max(0, $depth - 1);
            } elseif ($char === '@' && $depth === 0) {
                $attributePos = $i;
            }
        }

        if ($attributePos === -1) {
            return [$xPath, null];
        }

        $query = rtrim(substr($xPath, 0, $attributePos), '/');
        $attribute = substr($xPath, $attributePos + 1) ?: null;

        return [$query, $attribute];
    }

    abstract protected function getDomDocument(): DOMDocument;

    public function initXPath(): void
    {
        if ($this->domXPath === null) {
            $this->domXPath = new DOMXPath($this->getDomDocument());
        }
    }
}
