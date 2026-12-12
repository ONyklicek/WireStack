<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Html\AttributeSanitizers;

use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
use NyonCode\WireCore\Foundation\Html\SymfonyHtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Keeps the `style` declarations a policy names and drops the rest.
 *
 * A style attribute is never passed through whole: CSS is a language of its own
 * (`position: fixed` over the page, `background: url(…)`), and the editors only
 * ever write a handful of properties. Each declaration is checked on its own,
 * so `text-align: center; position: fixed` keeps the alignment.
 *
 * @internal Built by {@see SymfonyHtmlSanitizer}.
 */
final class StyleAttributeSanitizer implements AttributeSanitizerInterface
{
    public function __construct(private readonly HtmlPolicy $policy) {}

    public function getSupportedElements(): ?array
    {
        return null;
    }

    /** @return list<string> */
    public function getSupportedAttributes(): array
    {
        return ['style'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $kept = [];

        foreach (explode(';', $value) as $declaration) {
            if (! str_contains($declaration, ':')) {
                continue;
            }

            [$property, $propertyValue] = explode(':', $declaration, 2);
            $property = strtolower(trim($property));
            $propertyValue = trim($propertyValue);

            if ($this->policy->allowsStyle($property, $propertyValue)) {
                $kept[] = $property.': '.$propertyValue;
            }
        }

        return $kept === [] ? null : implode('; ', $kept);
    }
}
