<?php

namespace App\Contacts;

use DOMElement;

/*
 * One `response` of a WebDAV multistatus answer: its href and the properties it found
 * (those in a `propstat` with status 200), by local name.
 */
class DavResponse
{
    /** @param array<string, DOMElement> $properties */
    public function __construct(
        public string $href,
        public array $properties,
    ) {}

    public function text(string $property): ?string
    {
        $element = $this->properties[$property] ?? null;

        return $element === null ? null : trim($element->textContent);
    }

    /** The first href inside a property, such as current-user-principal. */
    public function href(string $property): ?string
    {
        $element = $this->properties[$property] ?? null;

        $href = $element?->getElementsByTagNameNS('DAV:', 'href')->item(0);

        return $href === null ? null : trim($href->textContent);
    }

    /** Whether a property holds an element with this local name, such as addressbook in resourcetype. */
    public function contains(string $property, string $child): bool
    {
        $element = $this->properties[$property] ?? null;

        if ($element === null) {
            return false;
        }

        foreach ($element->childNodes as $node) {
            if ($node instanceof DOMElement && $node->localName === $child) {
                return true;
            }
        }

        return false;
    }
}
