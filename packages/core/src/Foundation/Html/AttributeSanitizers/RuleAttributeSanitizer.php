<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Html\AttributeSanitizers;

use NyonCode\WireCore\Foundation\Html\AttributeRule;
use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
use NyonCode\WireCore\Foundation\Html\SymfonyHtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Holds the attributes a policy allowed with an {@see AttributeRule} to that
 * rule — `data-document-id` to its pattern, a custom `data-href` to the link
 * schemes. A value no rule accepts is dropped; the element stays.
 *
 * Symfony offers it every pair of a supported element and a supported
 * attribute, so a pair the policy has no rule for is passed through unchanged:
 * whether that attribute is allowed at all was already decided.
 *
 * @internal Built by {@see SymfonyHtmlSanitizer}.
 */
final class RuleAttributeSanitizer implements AttributeSanitizerInterface
{
    public function __construct(private readonly HtmlPolicy $policy) {}

    /** @return list<string> */
    public function getSupportedElements(): array
    {
        return array_keys($this->policy->getAttributeRules());
    }

    /** @return list<string> */
    public function getSupportedAttributes(): array
    {
        $attributes = [];

        foreach ($this->policy->getAttributeRules() as $rules) {
            array_push($attributes, ...array_keys($rules));
        }

        return array_values(array_unique($attributes));
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        return $this->policy->sanitizeAttributeValue($element, $attribute, $value);
    }
}
